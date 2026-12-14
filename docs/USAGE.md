# Usage

## Table of contents

- [Concepts](#concepts)
- [Writing a provider](#writing-a-provider)
  - [Standard Symfony host](#standard-symfony-host)
  - [DDD / hexagonal host](#ddd--hexagonal-host)
  - [Registration](#registration)
  - [Provider rules](#provider-rules)
- [Issuing and managing links](#issuing-and-managing-links)
  - [Client keys for your own controllers](#client-keys-for-your-own-controllers)
- [The join pages](#the-join-pages)
  - [Host banner](#host-banner)
  - [With AuthKit](#with-authkit)
- [Console reference](#console-reference)
  - [Exit codes](#exit-codes)
  - [list](#list)
  - [purge](#purge)
  - [actor:forget](#actorforget)
- [Contract test kit](#contract-test-kit)
- [Access mapping](#access-mapping)
  - [Roles](#roles)
  - [Your own checker](#your-own-checker)
  - [The access_check event](#the-access_check-event)
- [Audit and events](#audit-and-events)
- [Errors](#errors)
- [Calling the operations from your own API](#calling-the-operations-from-your-own-api)

## Concepts

- **Resource**: anything people can join (a board, a plan, a group), identified to the bundle by an opaque
  `ResourceRef` (`type` + `id`). The bundle never loads your entities.
- **Provider**: one service per resource type that answers four questions for the bundle: what may anyone holding a
  link see (`preview()`), may this issuer hand out this role (`validateGrant()`), is this user already a member
  (`isMember()`), and add the membership (`grant()`); plus where the joiner lands afterwards (`landingPath()`).
- **Actor**: an opaque reference to a user (`ActorRef`, by default the Symfony user identifier) used for issuers,
  revokers and joiners.
- **Link**: a bearer capability with a hashed token, a role, an expiry (always), an optional use cap and a label. A link
  is `active`, `expired`, `revoked` or `exhausted` (all uses taken).
- **Operations**: `Nowo\JoinLinkKitBundle\Application\JoinLinkOperations` (public service): `issue`, `rotate`, `revoke`,
  `list`, `browse`, `locate`, `preview`, `accept`, `purgeResource`, `purgeClosed`, `forgetActor`, `exportActor`.

## Writing a provider

### Standard Symfony host

Extend `AbstractJoinResourceProvider` (it holds the type, a role allow-list for `validateGrant()`, default
`['participant']`, and `/` as landing path) and call your own services:

```php
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinGrantResult;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreview;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Provider\AbstractJoinResourceProvider;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Attribute\AsJoinResourceProvider;

#[AsJoinResourceProvider('board')]
final class BoardJoinProvider extends AbstractJoinResourceProvider
{
    public function __construct(private readonly BoardRepository $boards, private readonly EntityManagerInterface $em)
    {
        parent::__construct('board', ['participant', 'editor']);   // roles a link may grant
    }

    public function preview(ResourceRef $resource): ?JoinPreview
    {
        $board = $this->boards->find($resource->id->value);

        // null = gone or closed for joining: the visitor sees the neutral "link does not work" page (JOIN_001)
        return $board === null || $board->isClosed()
            ? null
            : new JoinPreview($board->title(), $board->startsAt(), 'Europe/Madrid', subtitle: 'A shared board');
    }

    public function isMember(ResourceRef $resource, ActorRef $joiner): bool
    {
        return $this->boards->hasMember($resource->id->value, $joiner->value);   // read-only
    }

    public function grant(ResourceRef $resource, ActorRef $joiner, GrantRole $role, JoinLinkSnapshot $link): JoinGrantResult
    {
        if ($this->boards->hasMember($resource->id->value, $joiner->value)) {
            return JoinGrantResult::AlreadyMember;                                  // idempotent
        }
        if ($this->boards->isFull($resource->id->value)) {
            throw new JoinRefusedException(JoinRefusedException::CAPACITY);         // rolls the whole unit back
        }
        $this->boards->addMember($resource->id->value, $joiner->value, $role->value);
        $this->em->flush();                  // inside the bundle's write unit; never commit here

        return JoinGrantResult::Granted;
    }

    public function landingPath(ResourceRef $resource): string
    {
        return '/boards/' . $resource->id->value;   // a same-origin path, else the bundle falls back to "/"
    }
}
```

`JoinPreview` (`title` up to 120 characters, optional `startsAt`, IANA `timezone`, `subtitle` up to 160, same-origin
`imagePath`, up to 8 `extra` scalars with keys `[a-z][a-z0-9_]{0,31}` and values up to 160 characters, and
`startsAtDateOnly`) has no slot for
members, counts, e-mails or ids on purpose. Everything in it is shown to anyone holding the link and is rendered
escaped. Do not put personal data in it (an organiser's full name, a home address) unless that is a documented choice of
your application ([PRIVACY.md](PRIVACY.md#what-the-preview-shows)). Extra keys are translated with `|trans` in your
default domain.

A resource that happens on a day rather than at a time (an all-day event, a deadline) passes
`startsAtDateOnly: true`: the page shows the localized day alone instead of `00:00`. The day is the `Y-m-d` of
`startsAt` as you built it; it is never converted into `timezone` (a UTC midnight stays the same day in
`America/New_York`):

```php
new JoinPreview($plan->title(), new \DateTimeImmutable($plan->day()), 'Europe/Madrid', startsAtDateOnly: true);
```

### DDD / hexagonal host

Implement `Nowo\JoinLinkKitBundle\Domain\Port\JoinResourceProviderInterface` in your infrastructure layer (no base
class) and call your command handler synchronously from `grant()`:

```php
#[AsJoinResourceProvider('plan')]
final readonly class PlanJoinProvider implements JoinResourceProviderInterface
{
    public function __construct(private PlanReadModel $plans, private JoinPlanHandler $joinPlan) {}

    public function type(): ResourceType { return new ResourceType('plan'); }
    public function preview(ResourceRef $resource): ?JoinPreview { /* from the read model; null when finalised */ }
    public function validateGrant(ResourceRef $resource, ActorRef $issuer, GrantRole $role): void { /* refuse escalation */ }
    public function isMember(ResourceRef $resource, ActorRef $joiner): bool { /* read model */ }
    public function grant(ResourceRef $resource, ActorRef $joiner, GrantRole $role, JoinLinkSnapshot $link): JoinGrantResult
    {
        return $this->joinPlan->handle(new JoinPlan($resource->id->value, $joiner->value))
            ? JoinGrantResult::Granted
            : JoinGrantResult::AlreadyMember;
    }
    public function landingPath(ResourceRef $resource): string { return '/plans/' . $resource->id->value; }
}
```

Give the bundle the connection your membership tables use (`doctrine.entity_manager`), so the handler's write and the
use commit together; for a membership on another connection use `transaction.grant_mode: after_commit`
([CONCURRENCY.md](CONCURRENCY.md#host-options)). Own your access rules with a `JoinLinkAccessCheckerInterface` and
your user mapping with a `JoinActorResolverInterface` ([Access mapping](#access-mapping)).

### Registration

With autoconfiguration, `#[AsJoinResourceProvider('board')]` registers the service. Without it, tag the service
explicitly:

```yaml
services:
    App\Join\PlanJoinProvider:
        tags:
            - { name: nowo_join_link_kit.resource_provider, type: plan }
```

A type must match `[a-z][a-z0-9_]{0,31}` and be registered once; a tag without a valid `type`, or a type registered
twice, fails the container build. The registry ignores a provider whose `type()` differs from its registered type.
Per-type limits are optional ([CONFIGURATION.md](CONFIGURATION.md#resource-types)).

### Provider rules

- **Stateless** (FrankenPHP worker mode): nothing of a call stays in a property.
- `preview()` returns null when the resource is gone or closed for joining; the link then answers as unknown.
- `validateGrant()` refuses roles the issuer may not hand out (no escalation by link). The base class allows a list.
- `isMember()` is read-only and cheap; a member consumes no use.
- `grant()` is **idempotent per resource and joiner**, does not commit, does not open its own transaction on the bundle's
  connection, and dispatches side effects (mail, bus messages) after the commit through your outbox or an event
  listener on `JoinLinkAcceptedEvent`. Return `AlreadyMember` when the user is already in.
- Throw `JoinRefusedException` (reason `[a-z][a-z0-9_.]{0,63}`; constants `NOT_ELIGIBLE`, `RESOURCE_CLOSED`, `CAPACITY`,
  `BLOCKED`, `ROLE_REFUSED`) to refuse: nothing is consumed and the page shows the translation
  `join_link_kit.refused.<reason>` (add your own reasons to your catalogue).
- `landingPath()` returns a same-origin path (`/boards/42`); anything else becomes `/`.

## Issuing and managing links

0.1.0 has no manage UI (0.2.0 adds it): you call the operations from your own controller or command. Every manage call
re-checks access, so a denied user gets `AccessDeniedException` (`ACCESS_001` hidden or `ACCESS_002`, see
`security.hide_forbidden_resources`).

```php
use Nowo\JoinLinkKitBundle\Application\JoinLinkOperations;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Model\LinkLabel;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;

#[Route('/boards/{id}/join-link', methods: ['POST'])]
public function issue(string $id, Request $request, JoinLinkOperations $operations): Response
{
    // CSRF-protect this action like any other state-changing POST of your application.
    $issued = $operations->issue($this->getUser(), new IssueRequest(
        ResourceRef::of('board', $id),
        expiresIn: new DateInterval('P3D'),      // default: the type's default_expires_in (P7D)
        maxUses: 10,                             // null = no cap
        label: new LinkLabel('Saturday ride'),   // display only
    ));

    // The token is in this result and nowhere else: show or copy it now.
    return $this->render('board/join_link.html.twig', ['url' => $issued->url, 'hint' => $issued->link->hint]);
}
```

| Operation | Notes |
| --- | --- |
| `issue($user, IssueRequest)` | Returns `IssuedJoinLink` (`link` snapshot, `token`, `url`). Checks manage access, the `issue` rate limit, `preview() !== null`, `validateGrant()`, the lifetime and use bounds and the open-link cap (`JOIN_007`). `url` is null when the pages are off and no `links.url_generator` is set |
| `rotate($user, JoinLinkId, ?ResourceRef, ?DateInterval)` | "Copy the link again": a new token for the same resource, role, label and use cap (uses reset, new expiry, the old lifetime clamped to the type's bounds unless given); the old link is revoked (`rotated`) in the same unit. Pass the route's `ResourceRef` so a link of another resource is a `404` |
| `revoke($user, JoinLinkId, ?ResourceRef)` | Immediate and idempotent |
| `list($user, ResourceRef, ?JoinLinkStatus, ?JoinLinkId $after)` | A `LinkPage` (`items`, `next` cursor), newest first, `limits.list_page_size` per page. Snapshots carry the label and hint, never the token |
| `browse(ResourceRef, ...)` | The same without an access check (operators, host code that already decided) |
| `locate(PresentedToken, ?ClientKey)` | Token to link id without writing (what `GET /j/{token}` uses) |
| `preview(PresentedToken, ?$viewer, ?ClientKey)` | `JoinPreviewView` (preview, link id, expiry, signed in, already member, landing path); never writes |
| `accept(?$user, PresentedToken, ?ClientKey)` | `JoinResult` (`outcome`, `linkId`, `resource`, `landingPath`) with outcome `Joined`, `AlreadyMember` or `AlreadyAccepted` |
| `purgeResource(ResourceRef)` | Deletes every link of a resource with its acceptances and lock row; call it when the resource is deleted. Returns the count |
| `purgeClosed(?int $maxBatches)` | Deletes links closed more than `retention.closed_days` ago |
| `forgetActor(ActorRef)`, `exportActor(ActorRef)` | GDPR ([PRIVACY.md](PRIVACY.md#erasure-and-export)) |

Build a token for `preview` / `accept` from a string with `PresentedToken::fromToken($string)`: a malformed string
never reaches the database and counts as a miss. Pass a `ClientKey` (SHA-256 of a salted client IP) to apply the
per-client limits; the join pages build it for you.

### Client keys for your own controllers

Autowire `Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\JoinClientKeyFactoryInterface` to get the key exactly as the
join pages derive it (SHA-256 of `rate_limit.ip_salt` and the client IP, an IPv4-mapped address as IPv4, IPv6 reduced
to its /64), so your requests share the pages' limiter buckets:

```php
public function __construct(private JoinLinkOperations $joins, private JoinClientKeyFactoryInterface $clientKeys) {}

public function preview(Request $request): JsonResponse
{
    $view = $this->joins->preview(PresentedToken::fromToken((string) $request->getPayload()->get('token')), $this->getUser(), $this->clientKeys->fromRequest($request));
    // ...
}
```

`fromRequest(Request)` uses `Request::getClientIp()` (your trusted proxies apply); `fromIp(?string)` takes an address
you already resolved with your trusted proxies applied, like `Request::getClientIp()` (null or a non-IP: the shared
`unknown` bucket); never pass a raw `X-Forwarded-For` header, which the client controls. The key is opaque: keep it out of your storage and
logs. The class behind the interface (`ClientKeyFactory`) is internal.

## The join pages

On by default (`web.enabled`); the three routes are imported with `resource: . type: nowo_join_link_kit`
([INSTALLATION.md](INSTALLATION.md#routes-and-access-control)).

| Route | Behaviour |
| --- | --- |
| `GET /j/{token}` | Limits and syntax, then moves the link into the session (`nowo_join_link_kit.pending`: the hash and the link id, never the token; one entry, `web.pending_ttl`) and answers `303` to `/j`. An unknown or malformed token gets the neutral `404` page and writes nothing |
| `GET /j` | The preview from the session entry, the host's fields plus the expiry. A visitor sees Sign in and, when registration is open, Create account (both with `_target_path=/j`); a signed-in user sees Join; a member sees Open. Dead links answer `410` with the reason (`expired`, `revoked`, `used_up`); no session entry answers `404` "open your link again" |
| `POST /j/accept` | CSRF first (a missing or foreign token answers `403`, fail closed), then a signed-in user (else `302` to the login route, or `401` without one), `security.access_roles`, then `accept()` with the **session** hash (never a token from the form). Success: the entry is cleared, a flash (`join_link_kit.flash.joined` or `already_member`) and `303` to the provider's landing path |

A GET never changes anything, so link-unfurl bots and prefetchers can neither join nor consume a use. Every response
carries `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow`,
`X-Frame-Options: DENY` and `Content-Security-Policy: frame-ancestors 'none'`. There are no OpenGraph tags, so a chat
app's unfurl never shows the resource title. Answers: `404` unknown link or no session entry, `410` dead link, `403`
refusal (host reason) or bad CSRF, `429` with `Retry-After`, `409` (or `503`) with `X-Conflict-Code` on a lock
conflict. Pages, templates and theming: [TEMPLATES.md](TEMPLATES.md).

### Host banner

Some sign-ins ignore the saved target (social login, QR). The session still holds the pending join, so show a
"continue joining" banner on your landing page:

```twig
{% set joinPath = nowo_join_link_pending_path() %}
{% if joinPath %}
    <a href="{{ joinPath }}">{{ 'Continue joining'|trans }}</a>
{% endif %}
```

`nowo_join_link_pending_path()` returns the join page path while the current session holds a join in progress, else
null. A session that is invalidated at sign-in (`session_fixation_strategy: invalidate`) loses the entry; the page then
asks the visitor to open the link again. Symfony's default `migrate` keeps it.

### With AuthKit

No code dependency. When AuthKit is registered, the login and register routes default to AuthKit's (the route names of
its default profile: `nowo_auth_kit_login` and `nowo_auth_kit_register` unless renamed), whatever the order of the
bundles in `config/bundles.php` (decided when the container compiles). If AuthKit is installed but its routes are not
imported, the buttons are hidden (the accept answers `401`) and a warning is logged instead of an error page; and Create account shows only when the container parameter `nowo_auth_kit.registration_mode`
is `always` (not in `invite_only`, `first_user_only` or `disabled`): **a join link never opens registration**. Set
`web.login_route` / `web.register_route` for another sign-in, or `web.registration_availability` for your own rule
(`JoinRegistrationAvailabilityInterface::canSelfRegister()`). Without any login route the page asks the visitor to sign
in and the accept answers `401`.

## Console reference

Commands are `nowo:join-link-kit:<name>`. Messages are static; no command prints a token.

### Exit codes

| Code | Meaning |
| --- | --- |
| 0 | Success |
| 1 | Unexpected failure or a lock conflict that survived the replays (run it again) |
| 2 | Invalid input: resource type or id, status, link id, actor reference, a missing option |

### list

```bash
bin/console nowo:join-link-kit:list board 42 [--status=active|expired|revoked|exhausted] [--after=<link id>]
```

One page (`limits.list_page_size`, newest first) of the resource's links: id, status, label, hint (last four
characters), role, uses (`3 / 10`) and expiry. It does not check access (an operator tool). The last line prints the
`--after` value of the next page.

### purge

```bash
bin/console nowo:join-link-kit:purge                                            # closed links past retention
bin/console nowo:join-link-kit:purge --resource-type=board --resource-id=42     # every link of one resource
```

Deletes expired or revoked links older than `retention.closed_days` with their acceptances, in batches of 500, or all
links of one resource (both options are required together). Run it from cron or enable the Scheduler bridge
(`scheduler.enabled`).

### actor:forget

```bash
bin/console nowo:join-link-kit:actor:forget alice@example.test            # erase
bin/console nowo:join-link-kit:actor:forget alice@example.test --export   # print what is held, as JSON
```

Erasure first revokes every open link the actor issued (reason `issuer_lost_right`, no revoker; a
`JoinLinkRevokedEvent` per link after the commit), then deletes the actor's acceptances and clears the actor as issuer
and revoker (`issued_by`, `revoked_by`), all in one write unit. It prints the number of rows changed. `--export` prints `{"acceptances": [...], "issued": [...]}` and changes nothing.
The argument is the actor reference, by default the user identifier.

## Contract test kit

`Nowo\JoinLinkKitBundle\Testing\JoinResourceProviderContractTestCase` (shipped in `src/Testing`, needs `phpunit/phpunit`
in your dev dependencies) runs the checks the bundle relies on against your provider. Extend it in a test that has a
database (your kernel test or your own connection), create one resource with a member whose e-mail and name are known, and
implement the hooks:

| Hook | Required | Purpose |
| --- | --- | --- |
| `provider(): JoinResourceProviderInterface` | yes | The provider under test, wired to the test database |
| `resource(): ResourceRef` | yes | A resource that accepts joins and has at least one member |
| `issuer(): ActorRef` | yes | An actor allowed to invite to the resource |
| `newcomer(): ActorRef` | yes | A user who is not yet a member |
| `privateTexts(): array` | yes | Texts that must never reach the preview (members' e-mails, names, internal notes) |
| `grantableRole(): GrantRole` | no | A role a link may grant (default `participant`) |
| `forbiddenRole(): ?GrantRole` | no | A role links must never grant (default `owner`; null skips the check) |

| Test | Checks |
| --- | --- |
| `providerTypeMatchesTheResource` | `type()` equals the resource's type |
| `previewHidesPrivateData` | The preview exists and contains none of `privateTexts()` |
| `landingPathIsSameOrigin` | `landingPath()` survives the same-origin validation |
| `validateGrantRefusesEscalation` | The grantable role passes, the forbidden role is refused |
| `grantIsIdempotent` | `grant()` makes the newcomer a member (`Granted`); a second call changes nothing and answers `AlreadyMember` |

```php
final class BoardProviderContractTest extends JoinResourceProviderContractTestCase
{
    protected function provider(): JoinResourceProviderInterface { return new BoardProvider($this->connection); }
    protected function resource(): ResourceRef { return ResourceRef::of('board', 'b1'); }
    protected function issuer(): ActorRef { return new ActorRef('owner@example.test'); }
    protected function newcomer(): ActorRef { return new ActorRef('newcomer@example.test'); }
    protected function privateTexts(): array { return ['owner@example.test']; }
}
```

The bundle runs the kit against `tests/Fixtures/Host/BoardProvider.php`, a database-backed provider you can copy.

## Access mapping

Deny by default. Every manage call (`issue`, `rotate`, `revoke`, `list`) asks the guard (`JoinLinkGuard`, the
`JoinAccessGateInterface` port) whether the user may manage the resource:

1. **Default decision**: without a user, denied unless `security.allow_unauthenticated`. With a user, the checker's
   `canManage($user, $resource)`.
2. **Event** `nowo_join_link_kit.access_check` (`JoinLinkAccessCheckEvent`): listeners may `grant()` or `deny()` and
   the last call wins.

A denied call throws `AccessDeniedException`: `ACCESS_001` (looks like not found) with `hide_forbidden_resources: true`,
otherwise `ACCESS_002`. The join itself is separate: a signed-in user holding one of `security.access_roles` may join
through the pages.

### Roles

```yaml
nowo_join_link_kit:
    security:
        manage_roles: [ROLE_ADMIN]            # may manage links of every type
    resource_types:
        board:
            manage_roles: [ROLE_BOARD_ADMIN]  # replaces the line above for this type ([] = nobody)
```

The role hierarchy applies. A role does not know who owns which board, so a real host also maps ownership (below).

### Your own checker

```php
final readonly class BoardAccessChecker implements JoinLinkAccessCheckerInterface
{
    public function __construct(private BoardMembers $members) {}

    public function canManage(?object $user, ResourceRef $resource): bool
    {
        return $user instanceof UserInterface && $this->members->isOrganiser($resource->id->value, $user->getUserIdentifier());
    }

    // Re-checked at preview and accept (security.recheck_issuer): false makes the link behave as revoked.
    public function canIssueByRef(ActorRef $issuer, ResourceRef $resource): bool
    {
        return $this->members->isOrganiser($resource->id->value, $issuer->value);
    }
}
```

```yaml
nowo_join_link_kit:
    security:
        access_checker: App\Join\BoardAccessChecker
```

The bundle's default checker answers `true` to `canIssueByRef()` (a role cannot judge a stored actor), so the issuer
re-check only bites when you implement it. A link whose issuer lost the right is revoked with reason
`issuer_lost_right` at the next accept (a preview answers revoked without writing). `actor:forget` revokes the open
links of the forgotten issuer, and a link without an issuer fails closed while `recheck_issuer` is on.

### The access_check event

```php
#[AsEventListener(event: JoinLinkEvents::ACCESS_CHECK)]
final class JoinAccessListener
{
    public function __invoke(JoinLinkAccessCheckEvent $event): void
    {
        if ($event->resource->type->value === 'board' && $this->isOrganiser($event->user, $event->resource)) {
            $event->grant();
        }
    }
}
```

The event carries `user` (null without one), `resource` and the current decision (`isGranted()`).

## Audit and events

Audit records (`JoinLinkAuditRecord`: action, link id, resource, actor, context with role, hint, outcome and code; never
a token, hash or URL) go to `JoinLinkAuditSinkInterface`:

| Action | When |
| --- | --- |
| `issued`, `rotated` | After an issue / rotate commit (context: role, hint, expiry, use cap, label; `previous` link on rotate) |
| `revoked` | After a manual revoke or an `issuer_lost_right` revoke (reason) |
| `accepted` | After an accept (outcome `joined`, `already_member` or `already_accepted`) |
| `refused` | An accept refused by a dead link or the provider (code and reason) |
| `purged` | After a purge (count) |

Previews are not audited (volume); unknown tokens are logged at `info` with an 8-character client prefix. Default sink:
one PSR-3 record on the `join_link_kit` channel at `audit.log_level`; with AuditKit installed,
`join_link_kit.<action>` entries in its action log.

Events (plain classes dispatched by class name after the commit, carrying value objects and ids only):
`JoinLinkIssuedEvent`, `JoinLinkRotatedEvent`, `JoinLinkRevokedEvent`, `JoinLinkAcceptedEvent` (link id, resource,
joiner, outcome, role), `JoinLinkRefusedEvent` and `JoinLinksPurgedEvent`. Listen to `JoinLinkAcceptedEvent` for
follow-up work such as a welcome message.

## Errors

All bundle exceptions extend `Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkKitException` with a stable `errorCode()`
and a translation key `join_link_kit.error.<code>`; messages are static.

| Code | Exception | When | Pages |
| --- | --- | --- | --- |
| `JOIN_001` | `JoinLinkNotFoundException` | Unknown or malformed token, resource gone (`preview()` null), type no longer registered | 404 |
| `JOIN_002` | `JoinLinkExpiredException` | `expires_at` passed | 410 `expired` |
| `JOIN_003` | `JoinLinkRevokedException` | Revoked, for any reason (incl. `issuer_lost_right`) | 410 `revoked` |
| `JOIN_004` | `JoinLinkExhaustedException` | All uses taken and the joiner is not already in | 410 `used_up` |
| `JOIN_005` | `JoinRefusedException` | The provider (or the actor resolver) refused: `not_eligible`, `resource_closed`, `capacity`, `blocked`, `role_refused`, `removed` (the bundle: this link already let the joiner in and they are no longer a member), or your own reason | 403 |
| `JOIN_006` | `InvalidIssueRequestException`, `InvalidValueException` | Lifetime or use cap outside the bounds, unknown type; an invalid identifier or value object | PHP only |
| `JOIN_007` | `TooManyOpenLinksException` | `limits.max_active_per_resource` reached | PHP only |
| `JOIN_008` | `AuthenticationRequiredException` | Accept without a user | 302 to login / 401 |
| `RATE_001` | `JoinRateLimitedException` | A limiter refused (`retryAfter` seconds) | 429 + `Retry-After` |
| `ACCESS_001` | `AccessDeniedException` (hidden) | Manage denied, resource looks absent | PHP only |
| `ACCESS_002` | `AccessDeniedException` | Manage denied | PHP only |
| `CONFLICT_001` / `CONFLICT_002` | `Nowo\TransactionContract\ConcurrencyConflict` | Lock conflict after the replays (`CONFLICT_002`: earlier work committed) | 409 / 503 + `X-Conflict-Code` |

## Calling the operations from your own API

A host with its own API (or its own pages, with `web.enabled: false`) calls `JoinLinkOperations` from its controllers
and maps the exceptions to its error format: `issue` and `revoke` for the owner's endpoints, `preview` and `accept` for
the joiner's. Keep the token out of URLs you log: take it from a request body. Convert your request into a
`PresentedToken::fromToken()` and a `ClientKey` from `JoinClientKeyFactoryInterface`
([client keys](#client-keys-for-your-own-controllers)). The JSON API v1 of the bundle itself
arrives in 0.2.0 ([ROADMAP.md](ROADMAP.md)).
