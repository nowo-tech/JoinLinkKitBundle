# Join link kit bundle (JoinLinkKitBundle). Contract v1.0

Status 2026-12-13: **v1.0, answered.** The owner accepted every Q-JL question as recommended ([§23](#23-answers-2026-12-13)).
Repository `nowo-tech/JoinLinkKitBundle` (public, MIT); the package `nowo-tech/join-link-kit-bundle` is registered on
Packagist. First consumers: a first consumer app (event plans, DDD host) and open-fairshare (expense groups). What 0.1.0 implements
differently from the text below is listed in [§24](#24-010-deviations-from-this-contract); the code and
[CONFIGURATION.md](CONFIGURATION.md) are the reference for 0.1.0.

## Table of contents

- [Summary (10 lines)](#summary-10-lines)
- [Sources read for this contract](#sources-read-for-this-contract)
- [0. Findings that shaped the contract](#0-findings-that-shaped-the-contract)
- [1. Purpose and non-goals](#1-purpose-and-non-goals)
- [2. Boundary with AuthKit invitations and coexistence](#2-boundary-with-authkit-invitations-and-coexistence)
- [3. Package](#3-package)
- [4. Shape and layout (REQ-ARCH-001 / 002)](#4-shape-and-layout-req-arch-001--002)
- [5. Domain model (`final readonly`, validated in constructors)](#5-domain-model-final-readonly-validated-in-constructors)
  - [5.1 Identifiers (REQ-SEC-006: exact, no trimming, no folding)](#51-identifiers-req-sec-006-exact-no-trimming-no-folding)
  - [5.2 Link and outcomes](#52-link-and-outcomes)
  - [5.3 Exceptions and codes](#53-exceptions-and-codes)
- [6. Token format and hashing](#6-token-format-and-hashing)
- [7. Ports (host SPI)](#7-ports-host-spi)
- [8. Storage (DBAL writes, read-only ORM mapping, `table_prefix`)](#8-storage-dbal-writes-read-only-orm-mapping-table_prefix)
- [9. Operations (Application, `JoinLinkOperations`; every call re-checks access)](#9-operations-application-joinlinkoperations-every-call-re-checks-access)
- [10. Accept semantics and concurrency (REQ-RUNTIME-003)](#10-accept-semantics-and-concurrency-req-runtime-003)
- [11. Web pages and JSON API](#11-web-pages-and-json-api)
  - [11.1 Public join pages (0.1.0; UiKit + FormKit; REQ-UI-003)](#111-public-join-pages-010-uikit--formkit-req-ui-003)
  - [11.2 Manage UI (0.2.0; REQ-UI-002 / 003)](#112-manage-ui-020-req-ui-002--003)
  - [11.3 JSON API v1 (0.2.0; `<prefix>/join-link/v1`, prefix default `/api`, OpenAPI shipped)](#113-json-api-v1-020-prefixjoin-linkv1-prefix-default-api-openapi-shipped)
- [12. Events and audit](#12-events-and-audit)
- [13. Security model](#13-security-model)
  - [13.1 Threats and controls](#131-threats-and-controls)
  - [13.2 Rate limits (defaults, `symfony/rate-limiter`, cache pool `cache.rate_limiter`)](#132-rate-limits-defaults-symfonyrate-limiter-cache-pool-cacherate_limiter)
- [14. Privacy (GDPR)](#14-privacy-gdpr)
- [15. Configuration tree](#15-configuration-tree)
- [16. Worker mode (REQ-RUNTIME-002)](#16-worker-mode-req-runtime-002)
- [17. Standard vs DDD host (REQ-ARCH-001)](#17-standard-vs-ddd-host-req-arch-001)
- [18. Phases](#18-phases)
- [19. Test strategy (PHPUnit, 100 % PHP coverage, real databases)](#19-test-strategy-phpunit-100--php-coverage-real-databases)
- [20. Consumer sketches (informative)](#20-consumer-sketches-informative)
  - [20.1 First consumer app (DDD host)](#201-first-consumer-app-ddd-host)
  - [20.2 Second consumer app (standard Symfony, MySQL)](#202-second-consumer-app-standard-symfony-mysql)
- [21. REQ mapping](#21-req-mapping)
- [22. Answers](#22-answers)
- [23. Answers (2026-12-13)](#23-answers-2026-12-13)
- [24. 0.1.0 deviations from this contract](#24-010-deviations-from-this-contract)

## Summary (10 lines)

1. A **join link** is a bearer capability to become a member of one host resource (a plan, group, board…): the owner
   of the resource issues it with an expiry (always) and an optional maximum number of uses; anyone holding the link
   may see a minimal preview and, once signed in, accept it.
2. Token: 32 random bytes, base64url (43 chars) behind a short prefix (`jl1_`, Q-JL-2); **shown once** (issue result
   only), stored only as **SHA-256**, looked up by a unique index and re-checked with `hash_equals`.
3. Resources and users are **opaque references** (`type` + `id`); the bundle never loads host entities.
4. Host ports per resource type: `preview()` returns the fields the host chooses (never members, e-mails, internals),
   `grant()` adds the membership (host code, inside the bundle's write unit or the host's own transaction).
5. Accept requires an authenticated user, a POST with CSRF (web) or the API's auth; **idempotent**: the same user
   accepting again gets the same outcome and consumes no use; an existing member consumes no use either.
6. Links are **revocable** at once, **rotatable** (new token, same settings, old one revoked), capped per
   resource, and purged after expiry / revocation with their acceptance rows.
7. Rate limits (symfony/rate-limiter) on preview, unknown-token misses, accept and issue; 429 + `Retry-After`.
8. Web flow mirrors AuthKit invitations: `GET /j/{token}` moves the token into the session and redirects to the
   token-less `/j` (no token in history, `Referer`, logs of later requests), so AuthKit's login target guard can send
   the visitor back to `/j` after sign-in or registration.
9. Audit events after commit (`issued`, `rotated`, `revoked`, `accepted`, `refused`, `purged`) + AuditKit bridge.
10. House bars from the first PR: REQ-ARCH-001 / 002, REQ-RUNTIME-002 / 003, REQ-SEC-005 / 006, REQ-UI-002 / 003,
    FormKit, 10 locales, PHPStan max, 100 % coverage, standard + DDD hosts; **0.1.0 = core + PHP operations + public
    join pages**, **0.2.0 = manage UI + JSON API v1** (Q-JL-1), each with an immediate security audit (bearer
    secrets and a grant path).

## Sources read for this contract

| Source | Version read | What was read |
| --- | --- | --- |
| First consumer app | product, architecture and test notes; its API description | Invitation as hash-only token, minimal preview for an invited-not-accepted visitor, purge of a whole plan, revoke-vs-accept race; issue / revoke / preview / accept endpoints with 404 / 409 / 410 / 429 problems |
| open-fairshare | `master` @ `e590577` | `ExpenseGroup::$inviteCode` (`bin2hex(random_bytes(8))`, clear, unique), `GroupController::join()` `GET|POST /join/{code}` joins on GET, no expiry / revoke / preview / limiter |
| AuthKitBundle | local `v2.10.0` | `docs/INVITATIONS.md` (hash-only token, session move, single use, grant handler, purge), `docs/LOGIN-TARGET.md` (guard, voters) |
| ShortLinkBundle | local `v1.0.0` README | Public stateless `/s/{code}` redirect, 7-char base62 codes stored in clear, click log |
| QrCodeBundle | local `v1.15.0` README | `QrCodeService` PNG data URI, URL policy / allowlist |
| AuditKitBundle | local `v2.2.0` | `ActionLogRecorderInterface::record()` / `recordAndFlush()` |
| LoginThrottleBundle | README | Login throttling only (firewall `login_throttling`), not a generic limiter |
| House rules | nowo-tech bundle standards (`BUNDLES_FULL_SPECS_DETAILS.md`, `BUNDLES_FIX_RULES.md`) | REQ-ARCH-001 / 002, REQ-RUNTIME-002 / 003, REQ-SEC-005 / 006, REQ-UI-002 / 003, REQ-I18N-001…003, REQ-TEST-*, REQ-DEMO-014 / 015, public API path rule |

## 0. Findings that shaped the contract

| # | Finding | Effect |
|---|---|---|
| F1 | A join link is a **bearer secret**; a ShortLink code is a 7-char base62 public code (~41 bits) stored in clear, with a click log of IP / referrer | A join link is **not** a short link and never wrapped in one (the short code would become the secret with 41 bits, and the redirect target would store the token in clear in `nowo_short_link`). No ShortLink dependency. The 43-char token is already short enough for chat apps and QR codes |
| F2 | Tokens in URL paths leak: browser history, `Referer`, proxy / access logs, analytics, link-unfurl bots of chat apps (they GET the URL) | Web: session move + 303 to `/j` (AuthKit pattern), `Referrer-Policy: no-referrer`, `no-store`, `noindex`; GET never mutates, so unfurl bots cannot join or consume; JSON API takes the token in the **body** (`POST …/preview`, `POST …/accept`), Q-JL-4. A host API that puts the token in the path has the same leak (§20) |
| F3 | "Shown once" conflicts with "copy the link again later" | Rotation: issue a new token for the same link settings, old token stops at once. Lists show a non-secret **hint** (last 4 chars) and label only. Q-JL-3 |
| F4 | Max uses + concurrent accepts at the last slot; revoke racing accept | Accept locks the link row (`FOR UPDATE`) inside one write unit; revoke is a conditional `UPDATE` on the same row: linearizable, the last slot is taken once, an accept after the revoke commit is refused (§10) |
| F5 | "Host adds the membership in its own transaction" vs "consume a use exactly once" | Claim and grant in **one** transaction: the bundle opens a unit on the configured connection (default = host's default); a host transaction already open turns it into a savepoint, so a DDD host can call the operation from its own command handler. Different connection = documented at-least-once with an idempotent `grant()` (Q-JL-6) |
| F6 | The issuer may lose the right to invite after issuing (demoted co-organiser, left the plan) | At accept the bundle re-checks `canIssue(issuer, resource)` through the access checker by actor ref; false ⇒ the link behaves as revoked (`JOIN_003`) and an event tells the host. Q-JL-7 |
| F7 | AuthKit invitations already cover "e-mail someone a link that creates an account"; `invite_only` registration closes self sign-up | Boundary in §2; JoinLinkKit never creates accounts nor sends e-mail; in `invite_only` hosts a join link does **not** open registration (Q-JL-8) |
| F8 | open-fairshare joins on `GET /join/{code}` (forced join via any `<img src>` while signed in), code in clear, no expiry | Accept is POST + CSRF only; migration sketch §20.2 |
| F9 | Unknown vs expired vs revoked answers: a 256-bit token cannot be enumerated, so distinct answers leak only to holders of a once-valid link | 404 neutral for unknown / resource gone; 410 with reason for expired / revoked / used up (helps "ask the organiser for a new link"). Q-JL-5 |
| F10 | LoginThrottleBundle only throttles firewall logins | Generic limits via `symfony/rate-limiter` factories configured by the bundle; LoginThrottle stays the host's login protection |

## 1. Purpose and non-goals

**Purpose.** Give any Symfony host one safe implementation of "share a link, people join": issue, preview, accept,
revoke, rotate, rate limits, audit, purge. The host keeps its membership model, its roles and its RSVP or any follow-up
state.

**Non-goals (0.x):**

- No account creation, no e-mail sending, no targeted (per-e-mail) invitations: AuthKit invitations do that (§2).
- No RSVP, reconfirmation, waitlist or approval queue (a host keeps RSVP; date / budget reconfirmation stays in the
  app). An "approval required" mode may come later (Q-JL-10).
- No short codes, vanity codes, click analytics or redirects to external URLs (ShortLinkBundle's field).
- No non-expiring links (Q-JL-9).
- Docs describe what the bundle does; they never compare it with or cite other products.

## 2. Boundary with AuthKit invitations and coexistence

| Topic | AuthKit invitation | JoinLinkKit join link |
|---|---|---|
| Addressed to | One e-mail address | Whoever holds the link (bearer) |
| Purpose | Create an account (registration, roles, profile) | Join a host resource with an **existing** account |
| Uses | Single use | 1…N uses (optional cap) until expiry / revocation |
| Delivery | AuthKit e-mails it | Host / user shares it (copy, chat, QR) |
| Grant | `InvitationGrantHandlerInterface` after account creation | `JoinResourceProviderInterface::grant()` for a signed-in user |
| Token | 32 B, SHA-256 hash, session move | Same construction, prefix `jl1_`, session move |

Coexistence (documented in `docs/AUTHKIT.md`, no code dependency on AuthKit):

1. Anonymous visitor opens `/j/{token}` → token moved to the session → `/j` preview with **Sign in** / **Create
   account** buttons; both point to the host's login / register routes with `_target_path=/j` (configurable route
   names, default AuthKit's `nowo_auth_kit_login` / `nowo_auth_kit_register` when AuthKit is installed).
2. AuthKit signs the user in (form, magic link, registration); `LoginTargetGuard` allows `/j` (same-origin GET HTML
   page) and the user lands on the preview again, now with **Join** (explicit POST; never auto-accept). Social / QR
   sign-ins ignore the saved target (AuthKit rule): `/j` is still served from the session, so the bundle shows a
   "continue joining" banner via an optional Twig function on the host's landing page.
3. Session fixation strategy `migrate` (Symfony default) keeps the pending token; `invalidate` loses it and the page
   asks to open the link again (documented).
4. Registration mode `invite_only`: the **Create account** button is hidden (port `JoinRegistrationAvailabilityInterface`,
   AuthKit-aware default) and the page says to ask the organiser; a join link never bypasses `invite_only` (Q-JL-8).
5. A host that wants "e-mail invite to a plan for someone without an account" uses an AuthKit invitation whose payload
   carries the resource ref; its `InvitationGrantHandler` calls the host's own membership command. JoinLinkKit is not
   involved.

## 3. Package

| Item | Proposal |
|---|---|
| Name | `JoinLinkKitBundle`, Composer `nowo-tech/join-link-kit-bundle`, GitHub `nowo-tech/JoinLinkKitBundle` (public, MIT) |
| Namespace / class | `Nowo\JoinLinkKitBundle` / `NowoJoinLinkKitBundle`; config root `nowo_join_link_kit`; Twig `@NowoJoinLinkKitBundle`; translation domain `NowoJoinLinkKitBundle` (10 locales, §24 row 9); tag `nowo_join_link_kit.resource_provider`; attribute `#[AsJoinResourceProvider]`; routes `nowo_join_link_kit_*` |
| PHP / Symfony | `>=8.2 <8.7`; `^7.4 \|\| ^8.0`; demos Symfony 7.4 + 8.1 on FrankenPHP worker; MySQL 8.4 + 9.x, MariaDB 11.4, PostgreSQL 17 in CI |
| Runtime deps | `symfony/{framework-bundle,config,dependency-injection,http-kernel,routing,uid,clock,event-dispatcher,rate-limiter,console}`, `doctrine/dbal ^3.8.2 \|\| ^4.0`, `doctrine/doctrine-bundle`, `doctrine/orm` (read-only mapping of bundle tables), `nowo-tech/transaction-contract ^1.0`, `nowo-tech/transaction-doctrine ^1.7`, `psr/log`, `psr/clock` |
| Suggest | `symfony/security-bundle` (required for web pages / API), `symfony/security-csrf`, `nowo-tech/ui-kit-bundle` + `nowo-tech/form-kit-bundle` (pages), `nowo-tech/audit-kit-bundle`, `nowo-tech/qr-code-bundle` (QR of a fresh link), `nowo-tech/auth-kit-bundle` (sign-in / register buttons), `symfony/scheduler` (purge) |
| Not used | ShortLinkBundle (F1), LoginThrottleBundle (F10); no own TypeScript in 0.x (copy button uses UiKit's clipboard action) |
| First tag | 0.1.0 after S1 and an immediate security audit; 1.0.0 after `bundle-req-audit` 100 % and SEC-004 |

## 4. Shape and layout (REQ-ARCH-001 / 002)

```
  Host ports ── JoinResourceProviderInterface* (tagged, one per resource type) · JoinActorResolverInterface
               JoinLinkAccessCheckerInterface · JoinRegistrationAvailabilityInterface · JoinLinkAuditSinkInterface
  Web (0.1)   /j/{token} → session → /j preview · POST /j/accept · result redirect via provider
  Manage (0.2) UiKit list / issue dialog / rotate / revoke per resource (host mounts) · JSON API <prefix>/join-link/v1
  Console     nowo:join-link-kit:{purge,actor:forget,list}
  Application JoinLinkOperations (issue, rotate, revoke, list, preview, accept, purgeResource) · TokenFactory port
  Domain      VOs, JoinLink snapshot, enums, ports, events, exceptions (plain PHP)
  Infra       DBAL link + acceptance store, write units, collation listener, limiter adapter, Twig, controllers
```

```
src/Domain/            VOs, enums, JoinLinkSnapshot, AcceptOutcome, ports, events, exceptions
src/Application/       JoinLinkOperations, TokenService (generate/hash/verify), PreviewService, AcceptService
src/Infrastructure/Dbal/        DbalJoinLinkStore, DbalAcceptanceStore, write units, reference DDL, collation listener
src/Infrastructure/Doctrine/    read-only entities JoinLink / JoinLinkAcceptance + XML mapping + attribute twins
src/Infrastructure/Symfony/     DI, config tree, controllers (web, API), FormKit forms, voter, guard, limiter adapter, Twig
src/Bridge/{AuditKit,QrCode,AuthKit,Scheduler}/
src/Testing/           JoinResourceProviderContractTestCase (own Deptrac layer)
```

- Deptrac strict (house REQ-ARCH-002 template), `--fail-on-uncovered`; `tests/Architecture`: no
  `persist(` / `flush(` / `clear(` in `src/`, no Symfony / Doctrine / HTTP types in Domain (rule 3, no edge exception:
  controllers convert `Request` into `PresentedToken` / `IssueRequest` VOs).
- Public surface = interfaces + VOs + events + enums; optional `AbstractJoinResourceProvider` for standard hosts.

## 5. Domain model (`final readonly`, validated in constructors)

### 5.1 Identifiers (REQ-SEC-006: exact, no trimming, no folding)

| VO | Rule |
|---|---|
| `ResourceType` | `\A[a-z][a-z0-9_]{0,31}\z` (`/D`); must be a registered provider type (`plan`, `expense_group`) |
| `ResourceId` | 1–128 bytes, valid UTF-8, no control / format chars, no edge whitespace / NBSP; `===` |
| `ResourceRef` | `type` + `id`; `key()` = `type:id` |
| `ActorRef` | 1–190 bytes, rules of `ResourceId` (issuer, revoker, joiner) |
| `JoinLinkId` | UUID v7 (public id in lists, API, events; never derived from the token) |
| `JoinToken` | `jl1_` + 43 base64url chars (`\Ajl1_[A-Za-z0-9_-]{43}\z`, `/D`); `#[\SensitiveParameter]` everywhere; `__toString` / `jsonSerialize` / `__debugInfo` redact |
| `TokenHash` | 32 raw bytes = SHA-256(token string incl. prefix) |
| `TokenHint` | last 4 chars of the token (display only, ~24 of 256 bits) |
| `GrantRole` | host-defined `\A[a-z][a-z0-9_]{0,31}\z`, validated by the provider (`participant`, `viewer`) |
| `LinkLabel` | 0–80 chars, display only, no control chars |

### 5.2 Link and outcomes

`JoinLinkSnapshot` (no token, no hash): `id`, `resource`, `role`, `label`, `hint`, `issuedBy`, `issuedAt`,
`expiresAt`, `maxUses`, `uses`, `revokedAt`, `revokedBy`, `revokeReason` (`manual|rotated|resource_closed|issuer_lost_right|purged`),
`rotatedFrom`, `status()` (`Active | Expired | Revoked | Exhausted`, computed with the injected clock).

`IssuedJoinLink`: snapshot + `JoinToken token` + `string url` (absolute `/j/{token}`): the only object that ever
carries the token, returned once.

`AcceptOutcome` enum: `Joined`, `AlreadyMember`, `AlreadyAccepted` (idempotent replay), plus `JoinResult` VO
(`outcome`, `linkId`, `resource`, `?string redirectPath` from the provider).

### 5.3 Exceptions and codes

| Code | Exception | When | Web / API |
|---|---|---|---|
| `JOIN_001` | `JoinLinkNotFoundException` | Unknown token, malformed token, resource gone (`preview()` null), resource type no longer registered | 404 neutral page / problem |
| `JOIN_002` | `JoinLinkExpiredException` | `expiresAt <= now` | 410 (reason `expired`, Q-JL-5) |
| `JOIN_003` | `JoinLinkRevokedException` | Revoked (any reason, incl. issuer lost right, F6) | 410 (reason `revoked`) |
| `JOIN_004` | `JoinLinkExhaustedException` | `uses >= maxUses` for a new joiner | 410 (reason `used_up`) |
| `JOIN_005` | `JoinRefusedException` | Provider refused the grant (`resource_closed`, `capacity`, `not_eligible`, `blocked`, host key) | 403 / problem with translated host reason key |
| `JOIN_006` | `InvalidIssueRequestException` | Expiry outside bounds, max uses out of range, role refused, label invalid | 422 |
| `JOIN_007` | `TooManyOpenLinksException` | `limits.max_active_per_resource` reached | 422 |
| `JOIN_008` | `AuthenticationRequiredException` | Accept without a user | 302 to login (web) / 401 (API) |
| `RATE_001` | `JoinRateLimitedException` | Limiter refused | 429 + `Retry-After` |
| `ACCESS_001` / `ACCESS_002` | guard | Manage access: resource hidden (404) / forbidden (403) | 404 / 403 |
| `CONFLICT_001` / `CONFLICT_002` | transaction-doctrine | Lock conflict after replays | 409 + `Retry-After` + `X-Conflict-Code` |

Messages are static translation keys; no token, hash, resource id or user ref in exception messages or logs.

## 6. Token format and hashing

- Generation: `random_bytes(32)` → base64url without padding (43 chars) → `jl1_` prefix (version + secret-scanner
  friendly, Q-JL-2). 256 bits: guessing is infeasible at any limiter setting.
- Storage: `token_hash BINARY(32)` = `hash('sha256', $token, true)`, **unique index**; no pepper / HMAC (a hash of a
  256-bit random value cannot be reversed; a pepper would add key management for no gain); the clear token is never
  stored, logged, put in events, audit, sessions (the session holds the hash, §11.1) or Messenger messages.
- Lookup: syntax check first (cheap 404 for anything else, counted as a miss); `SELECT … WHERE token_hash = ?` (exact
  binary column, no collation issue); then `hash_equals($row->hash, $computed)` as the in-PHP re-check (REQ-SEC-006 rule 2).
  The query input is a hash of the attacker's string, so index timing reveals nothing about stored tokens.
- Rotation: new token + hash on a **new** link row with the same resource, role, label, max uses (uses reset) and a
  new expiry; old row revoked with reason `rotated` in the same unit; `rotatedFrom` links them.
- Display: hint = last 4 chars (`…AbCd`) in lists so an owner can tell links apart; never more.
- QR (bridge, optional): `QrCodeService` renders the URL of a **fresh** `IssuedJoinLink` only (issue / rotate result);
  the data URI is not cached or stored; host allowlist = the bundle's own absolute base.

## 7. Ports (host SPI)

```php
namespace Nowo\JoinLinkKitBundle\Domain\Port;

#[AutoconfigureTag('nowo_join_link_kit.resource_provider')]
interface JoinResourceProviderInterface
{
    public function type(): ResourceType;

    /** Null = resource gone / closed for joining ⇒ JOIN_001. Fields are host-chosen, already safe to show anonymously. */
    public function preview(ResourceRef $resource): ?JoinPreview;

    /** Called at issue: refuse roles the issuer may not hand out (no escalation by link). */
    public function validateGrant(ResourceRef $resource, ActorRef $issuer, GrantRole $role): void;   // throws JoinRefusedException

    /** Read-only, before claiming a use: already a member ⇒ AlreadyMember, no use consumed. */
    public function isMember(ResourceRef $resource, ActorRef $joiner): bool;

    /**
     * Adds the membership through the host's own handler, inside the bundle's write unit (or the host's transaction).
     * Must be idempotent per (resource, joiner); no commit; side-effect events after commit (host outbox / listener).
     */
    public function grant(ResourceRef $resource, ActorRef $joiner, GrantRole $role, JoinLinkSnapshot $link): JoinGrantResult;

    /** Same-origin path where the joiner lands after Joined / AlreadyMember (e.g. /plans/{id}); validated as a path. */
    public function landingPath(ResourceRef $resource): string;
}
```

- `JoinPreview` (VO): `string title` (≤ 120), `?\DateTimeImmutable startsAt`, `?string timezone` (IANA),
  `?string subtitle` (≤ 160), `?string imageUrl` (same-origin path only), `array<string, scalar> extra` (≤ 8 keys,
  ≤ 160 chars each, rendered escaped), `bool startsAtDateOnly` (0.1.1, default false: the start is a calendar day,
  shown localized without a time). The type has no slot for members, counts, e-mails or ids by design; the
  contract test kit greps the rendered preview for the seeded e-mail and member names (must be absent).
- `JoinActorResolverInterface`: `fromUser(object $user): ?ActorRef` (default: `getUserIdentifier()`; null = not
  eligible, e.g. unverified or paused account ⇒ `JOIN_005 not_eligible` with a host message key).
- `JoinLinkAccessCheckerInterface` (house pattern, REQ-UI-002): `canManage(?object $user, ResourceRef): bool`
  (issue / list / rotate / revoke), `canIssueByRef(ActorRef $issuer, ResourceRef): bool` (F6 re-check at accept; default
  `true` unless `security.recheck_issuer: true` and a host checker is configured, Q-JL-7). Defaults:
  `ConfigurableJoinLinkAccessChecker` (roles) and `AllowAllJoinLinkAccessChecker` (demos with `allow_unauthenticated`).
  `JoinLinkEvents::ACCESS_CHECK` (`JoinLinkAccessCheckEvent`) lets a listener grant / deny; deny by default when a
  resource type has no mapping and `security.manage_roles` is empty.
- `JoinRegistrationAvailabilityInterface`: `canSelfRegister(): bool` (AuthKit bridge reads `registration_mode`).
- `JoinLinkAuditSinkInterface`: `record(JoinLinkAuditRecord)` (default PSR-3 channel `join_link_kit`).

## 8. Storage (DBAL writes, read-only ORM mapping, `table_prefix`)

| Table | Columns |
|---|---|
| `nowo_join_link` | `id` UUID v7 PK; `resource_type`, `resource_id` (bin NO PAD); `role`; `label` nullable; `token_hash` BINARY(32) **unique**; `token_hint` CHAR(4); `issued_by` (bin, nullable after forget); `issued_at`; `expires_at`; `max_uses` nullable int; `uses` int default 0; `revoked_at`, `revoked_by` (bin), `revoke_reason` nullable; `rotated_from` nullable; `version` int; indexes `(resource_type, resource_id, revoked_at, expires_at)`, `(expires_at)`, `(revoked_at)` |
| `nowo_join_link_acceptance` | `id` UUID v7 PK; `link_id` FK cascade; `joiner_ref` (bin NO PAD); `outcome` (`joined|already_member`); `accepted_at`; `state` (`pending_grant|joined`, §24 row 19); **unique `(link_id, joiner_ref)`**; index `(joiner_ref)` for forget / export |

- Collation listener sets binary NO PAD (`utf8mb4_0900_bin` / `utf8mb4_nopad_bin`) on every ref column; PostgreSQL
  `bytea` / `text` exact. `===` re-check after every lookup by resource or actor (REQ-SEC-006 rules 2 / 6).
- No IP, user agent or token in any table. Limiter state lives in the configured cache pool with hashed keys.
- Purge (`nowo:join-link-kit:purge`, Scheduler bridge, opportunistic bounded purge on issue): links expired or revoked
  more than `retention.closed_days` (default 30) ago, with their acceptances, keyset batches of 500.

## 9. Operations (Application, `JoinLinkOperations`; every call re-checks access)

| Operation | Input | Output / rules |
|---|---|---|
| `issue` | user, resource, role (default per type), `expiresIn` (default `P7D`, bounds `PT5M`…`P90D`), `?maxUses` (1…10 000), `?label` | `IssuedJoinLink` (token once). `canManage`, `preview()` not null, `validateGrant()`, active-link cap, limiter `issue` |
| `rotate` | user, link id | New `IssuedJoinLink`; old revoked `rotated`, same unit |
| `revoke` | user, link id, (resource from route) | Link must belong to that resource (`===`) else 404; idempotent (already revoked ⇒ 204) |
| `list` | user, resource, status filter, keyset cursor | Snapshots (hint, label, uses, status); 50 per page |
| `preview` | `PresentedToken` | `JoinPreviewView` (preview + link status + `canAccept` + whether the viewer is signed in / already member); limiter `preview` + `miss` |
| `accept` | user, `PresentedToken` | `JoinResult` (§10) |
| `purgeResource` | resource (host call, no user) | Revokes `purged` and deletes all links of a resource (a deleted plan, open-fairshare group delete) |
| `forgetActor` / `exportActor` | actor ref | GDPR (§14) |

## 10. Accept semantics and concurrency (REQ-RUNTIME-003)

1. Limiter `accept` (per joiner and per IP hash) → token syntax → hash lookup (no lock) → 404 / 410 checks →
   `isMember()` true ⇒ `AlreadyMember` without consuming a use (still recorded once in acceptances, idempotent).
2. Write unit (transaction-contract runner on `doctrine.connection`; host transaction open ⇒ savepoint):
   a. `SELECT … FROM nowo_join_link WHERE id = ? FOR UPDATE`; re-check revoked / expired / issuer right (F6);
   b. `INSERT` acceptance `(link_id, joiner_ref)`; unique violation ⇒ read the existing row ⇒ `AlreadyAccepted`
      (no use consumed, no grant call, same `JoinResult`);
   c. `uses < max_uses` else rollback ⇒ `JOIN_004`; `UPDATE … SET uses = uses + 1, version = version + 1 WHERE id = ?`;
   d. `grant()` (host writes its membership; `JoinRefusedException` ⇒ whole unit rolled back, nothing consumed);
   e. commit; then `JoinLinkAcceptedEvent`, audit, redirect to `landingPath()`.
3. Revoke: `UPDATE … SET revoked_at = ?, revoked_by = ?, revoke_reason = ? WHERE id = ? AND revoked_at IS NULL`
   (takes the same row lock); an accept committed before it stands, any accept after it gets `JOIN_003`.

| Write path | Unit | Control | Conflict |
|---|---|---|---|
| Issue / rotate | 1 | Active-link cap counted under `SELECT … FOR UPDATE` of the resource's newest link row or a per-resource lock row (Q-JL-11: lock row `nowo_join_link_resource_lock`) | Replay ×3 then `CONFLICT_001` |
| Accept | 1 (incl. host grant) | Row lock on the link; unique `(link_id, joiner_ref)`; host's own unique `(resource, member)` | Replay ×3 (`ResetBetweenAttemptsInterface`) then `CONFLICT_001`; `CONFLICT_002` when the request already committed earlier work (CommitLedger) |
| Revoke | 1 | Conditional `UPDATE` | Idempotent |
| Purge / forget | batches of 500 | Keyset by id | Replay, exit 1 |

- Never clears / resets / flushes the host EM; the host's `grant()` flushes its own EM inside the unit when it uses
  one (standard host) or calls its command handler (DDD). When the host's membership lives on another connection,
  `grant_mode: after_commit` claims first, calls `grant()` after the commit and, on refusal, compensates in a second
  unit (acceptance deleted, use decremented); `grant()` must then be idempotent (at-least-once). Default
  `in_transaction` (Q-JL-6).
- Real-database job (MySQL 8.4 + 9.x, MariaDB 11.4, PostgreSQL 17; DBAL 3 / 4): two connections race the last slot, revoke
  vs accept, double accept by the same user, host grant failure rollback.

## 11. Web pages and JSON API

### 11.1 Public join pages (0.1.0; UiKit + FormKit; REQ-UI-003)

| Route | Behaviour |
|---|---|
| `GET /j/{token}` | Limiter + syntax; stores `{hash, linkId, storedAt}` in the session (`nowo_join_link_kit.pending`, one entry, TTL `web.pending_ttl` 1 h); **303 to `/j`**; invalid ⇒ the same neutral 404 page (no session write) |
| `GET /j` | Preview page from the session entry: title, date (in the resource's timezone), subtitle, issuer-neutral copy; anonymous ⇒ **Sign in** / **Create account** (hidden when not available) with `_target_path=/j`; signed in ⇒ **Join** (FormKit CSRF-only form, token id `nowo_join_link_kit_accept/<linkId>`); already member ⇒ "Open" link to `landingPath()`; 410 states with "ask the organiser for a new link" |
| `POST /j/accept` | CSRF (fail closed 403), user required (else 302 login with target `/j`), uses the **session** hash (never a token from the form); success ⇒ clears the session entry, flash, 303 to `landingPath()` (path-only, validated) |

Headers on all three: `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex,
nofollow`, `frame-ancestors 'none'` / `X-Frame-Options: DENY`. No OpenGraph tags (unfurl bots see a generic card and
never the resource title; Q-JL-4). Paths configurable (`web.path_prefix`, default `/j`), exposed as container
parameter `nowo_join_link_kit.web_path` for `access_control` (public: `PUBLIC_ACCESS` for `GET`, the POST needs a user).

### 11.2 Manage UI (0.2.0; REQ-UI-002 / 003)

Mounted per resource type by config (`ui.mounts.plan.path: '/plans/{resourceId}/join-links'`); the host usually
embeds the Twig component `<twig:NowoJoinLinkKit:LinkPanel resource="…"/>` in its own resource page instead.
Pages: `ListPage` (label, hint, role, uses / max, expires, status; row actions Rotate, Revoke via UiKit confirm), issue
UiKit remote dialog (FormKit: expiry preset, max uses, role, label) → result view showing the URL **once** with copy
button and optional QR. Guard: no user ⇒ 302 / 401; `canManage` false ⇒ 404 (resource hidden) or 403 per
`security.hide_forbidden_resources` (default 404).

### 11.3 JSON API v1 (0.2.0; `<prefix>/join-link/v1`, prefix default `/api`, OpenAPI shipped)

| Method + path | Body | Answer |
|---|---|---|
| `POST /resources/{type}/{id}/links` | `{expiresIn?, expiresAt?, maxUses?, role?, label?}` | 201 `{id, url, token, hint, expiresAt, maxUses, role, label}` (token once) |
| `GET /resources/{type}/{id}/links?status=&cursor=` | — | 200 `{items:[snapshot…], next}` |
| `POST /links/{id}/rotate` | — | 201 like issue |
| `DELETE /links/{id}` | — | 204 (idempotent) |
| `POST /preview` | `{token}` | 200 `{title, startsAt?, timezone?, subtitle?, extra, status:"active"}`; 404 / 410 `{code, reason}`; `security: []` |
| `POST /accept` | `{token}` | 200 `{outcome, resource:{type,id}, landingPath}`; 401 / 403 / 404 / 410 / 409 / 429 |

Problem details (`application/problem+json`) with `code`; `X-Conflict-Code` on conflicts; CSRF for session-cookie
auth (REQ-SEC-005), none for bearer-token auth. Hosts with their own API (e.g. `/api/v1/plans/{planId}/invitations`)
call `JoinLinkOperations` from their controllers and disable the bundle API (`api.enabled: false`).

## 12. Events and audit

Events (`Domain\Event`, after commit, VOs and ids only, never token / hash / URL): `JoinLinkAccessCheckEvent`,
`JoinLinkIssuedEvent`, `JoinLinkRotatedEvent`, `JoinLinkRevokedEvent` (reason), `JoinLinkAcceptedEvent` (link id,
resource, joiner, outcome, role), `JoinLinkRefusedEvent` (link id, resource, joiner, code / reason; e.g. exhausted),
`JoinLinksPurgedEvent` (counts). A host listens to `JoinLinkAcceptedEvent` (or acts inside `grant()`) to create, for example, a
pending RSVP.

Audit (`JoinLinkAuditSinkInterface`; AuditKit bridge when `ActionLogRecorderInterface` exists, `audit.auditkit: true`,
`record()` after the commit): issue, rotate, revoke, accept (all outcomes incl. refused), purge counts. Previews are
not audited (volume); misses only counted in logs at `info` with the IP hash prefix. Context: link id, resource ref,
role, hint, outcome; no token, hash or URL.

## 13. Security model

### 13.1 Threats and controls

| Threat | Control |
|---|---|
| Token guessing / enumeration | 256-bit tokens; `miss` limiter per IP hash; neutral 404 |
| Token leak via URL (history, Referer, logs, analytics) | Session move + 303 to `/j`; `no-referrer`; API takes token in body; docs: exclude `/j/` from access-log query strings and analytics; token never logged by the bundle (redacting VO) |
| Link-unfurl bots / prefetchers consuming or joining | GET never mutates; accept needs a user + POST + CSRF |
| Forced join (CSRF, `<img src>`) | POST only, CSRF bound to link id, fail closed |
| Replay after revoke / race at max uses | Row lock + conditional updates (§10); revoke-vs-accept test |
| Preview data leak (members, e-mails, internals) | `JoinPreview` has no such fields; host chooses; test kit grep; no OpenGraph |
| IDOR on manage (revoke another resource's link) | Link's resource re-checked `===` against the route resource + `canManage` |
| Privilege escalation via role | `validateGrant()` at issue; role re-validated at accept by `grant()` |
| Issuer lost the right | Re-check at accept (F6, Q-JL-7) |
| Open redirect after accept / login | `landingPath()` must be a same-origin path (`\A/[^/\\]`), else fallback; login target via AuthKit guard |
| Session fixation / token planted in a victim's session | Pending entry only shows a preview; joining needs the victim's explicit POST and shows the resource title first; entry TTL 1 h |
| Clickjacking on Join | `frame-ancestors 'none'` |
| Look-alike resource / actor ids | §5.1, §8 collations, `===` re-checks |
| DoS | Limiters, caps per resource, bounded lists, keyset paging |
| Secret in logs / errors | Redacting VO, static messages, `#[\SensitiveParameter]` |

### 13.2 Rate limits (defaults, `symfony/rate-limiter`, cache pool `cache.rate_limiter`)

| Limiter | Key | Default |
|---|---|---|
| `preview` | IP hash | sliding window 60 / 1 min |
| `miss` | IP hash | 20 / 15 min (unknown or malformed tokens) |
| `accept` | joiner ref + IP hash | 20 / 1 h |
| `issue` | issuer ref | 30 / 1 h; plus `limits.max_active_per_resource` 20 |

IP hash = SHA-256(server-side salt ‖ IP truncated /64 for IPv6), never stored outside the cache. Hosts can swap any
limiter by service id or disable one (`null`).

## 14. Privacy (GDPR)

- Personal data held: issuer / revoker / joiner **refs** (pseudonymous ids) and timestamps; no names, e-mails, IPs.
- Retention: acceptances live as long as their link plus `retention.closed_days` (default 30) after expiry / revoke;
  `purgeResource()` deletes everything of a resource (a deleted plan or group).
- `nowo:join-link-kit:actor:forget <ref>`: revokes the open links the ref issued (`issuer_lost_right`), deletes the
  ref's acceptances and nulls `issued_by` / `revoked_by` (§24 row 20);
  `exportActor()` returns the ref's acceptances and issued links (snapshots) for access requests.
- Preview fields are host data shown to anyone holding the link: docs tell hosts to avoid personal data (an
  organiser's full name, a home address) unless that is their deliberate, documented choice (Q-JL-12).
- `docs/PRIVACY.md` lists the above.

## 15. Configuration tree

```yaml
nowo_join_link_kit:
    resource_types:                         # per registered provider type
        plan:
            default_role: participant
            default_expires_in: P7D
            max_expires_in: P90D
            min_expires_in: PT5M
            max_uses_limit: 10000
    actor_resolver: null                    # JoinActorResolverInterface service id
    doctrine: { connection: default, table_prefix: nowo_, mapping: xml }
    transaction: { runner: null, max_replays: 3, conflict_status: 409, grant_mode: in_transaction }  # | after_commit (Q-JL-6)
    limits: { max_active_per_resource: 20, list_page_size: 50 }
    rate_limit:
        preview: { policy: sliding_window, limit: 60, interval: '1 minute' }
        miss:    { policy: sliding_window, limit: 20, interval: '15 minutes' }
        accept:  { policy: sliding_window, limit: 20, interval: '1 hour' }
        issue:   { policy: sliding_window, limit: 30, interval: '1 hour' }
        cache_pool: cache.rate_limiter
        ip_salt: '%kernel.secret%'
    retention: { closed_days: 30 }
    web:
        enabled: true
        path_prefix: /j
        pending_ttl: PT1H
        login_route: null                   # AuthKit's when installed
        register_route: null
    ui: { enabled: false, mounts: {} }      # 0.2
    api: { enabled: false, prefix: /api }   # 0.2; served at <prefix>/join-link/v1
    qr: { enabled: false, profile: null }
    audit: { auditkit: true, log_level: notice }
    security:
        access_roles: [ROLE_USER]           # web pages need a signed-in user to accept
        access_checker: null
        allow_unauthenticated: false        # demos only
        manage_roles: []                    # deny by default: hosts map ownership through the checker / event
        recheck_issuer: true                # Q-JL-7
        hide_forbidden_resources: true
```

Strict tree (REQ-SF-006); `ui.enabled` / `api.enabled` without SecurityBundle fails at compile time; `manage_roles:
[]` with no checker and no listener logs a boot warning (nobody can issue). Runtime settings env/DB: none (no secrets;
`ip_salt` derives from `kernel.secret`).

## 16. Worker mode (REQ-RUNTIME-002)

Services hold configuration only; provider registry is compile-time; no token, user, resource or preview in
properties or statics; limiter instances created per call by the factory; session read per request. Tests: 300
requests in one kernel mixing previews, accepts and revokes for two resources and two users (no cross-request leak,
flat memory); Igor + `phpstan-frankenphp` clean.

## 17. Standard vs DDD host (REQ-ARCH-001)

| Topic | Standard host | DDD host (first consumer app) |
|---|---|---|
| Provider | Extend `AbstractJoinResourceProvider`, call entity services; `grant()` adds the entity and flushes its EM inside the unit | Implement the interface in Infrastructure; `grant()` dispatches the `JoinPlan` command handler synchronously inside the unit |
| Access | `security.manage_roles` or a voter on the resource | Own `JoinLinkAccessCheckerInterface` reading the Planning permission policy |
| Routes | Bundle web pages + optional manage UI / API | Bundle web pages; own API controllers calling `JoinLinkOperations` |
| Storage | Default connection, attribute mapping | Same connection as Planning (one transaction), XML mapping |

Both run the same functional suite (standard fixture: attribute entities; DDD fixture: XML mapping, command bus provider,
custom checker and actor resolver).

## 18. Phases

| Slice | Version | Content | Audit |
|---|---|---|---|
| S0 | `main` | Scaffold, Docker (3 DBs), CI matrix SF 7.4 / 8.0 / 8.1 × DBs × DBAL 3/4, PHPStan max, Igor, Rector, PER-CS, Deptrac, coverage 100 %, Spec Kit baseline, strict config, Flex recipe | — |
| **A** | **0.1.0** | §5–§10, §11.1, §12–§17, console purge / forget, AuditKit + AuthKit + Scheduler bridges, contract test kit, demo (two users, one "board" resource, UiKit) | **Immediate** |
| **B** | **0.2.0** | §11.2 manage UI + Twig LinkPanel, §11.3 JSON API v1 + OpenAPI, QR bridge, Playwright e2e | **Immediate** (API) |
| C | 0.3.0 | Approval-required links (Q-JL-10), per-link landing override, MCP tool `join_link_issue` if asked | Batched |
| 1.0.0 | after the first consumer app ships it | `bundle-req-audit` 100 %, SEC-004 | Immediate |

## 19. Test strategy (PHPUnit, 100 % PHP coverage, real databases)

- **Unit:** VOs (look-alike table: `Bob`, `bób`, `bob `, NBSP, ZWSP, NFC / NFD), token syntax / redaction
  (`var_dump`, `json_encode`, exceptions never show it), hash vectors, status computation at boundaries (clock),
  issue bounds, landing path validation, preview VO caps.
- **Application:** issue / rotate / revoke / list / preview / accept paths and every `JOIN_00x`; idempotent re-accept
  (no second use, no second `grant()`); already-member path; refusal rollback; issuer re-check; purgeResource.
- **Concurrency (two DBAL connections, 3 DBs):** last-slot race ⇒ one `Joined`, one `JOIN_004`; revoke vs accept
  ; double submit same user ⇒ `Joined` + `AlreadyAccepted`; injected deadlock ⇒ replay then `CONFLICT_001`;
  host transaction open ⇒ savepoint; host grant throws ⇒ nothing consumed; connection usable afterwards.
- **Security:** route × profile matrix (anonymous, user, manager, other resource's manager, custom checker, event
  deny) ⇒ 302 / 401 / 403 / 404 / 200; CSRF missing / foreign link id; GET `/j/{token}` writes nothing in the DB;
  headers present; no token in session, logs (`TestLogger`), events, audit, rendered HTML of `/j`; limiter 429 +
  `Retry-After`; IDOR revoke.
- **Contract test kit** (`JoinResourceProviderContractTestCase`): preview has no seeded e-mail / member name;
  `grant()` idempotent; `landingPath()` same-origin; `validateGrant()` refuses a role above the issuer's.
- **AuthKit coexistence (functional, AuthKit in dev deps):** anonymous → `/j` → login → back on `/j` → Join;
  register path; `invite_only` hides Create account.
- **Worker** §16; **architecture** Deptrac + grep rules; **demo e2e** (0.2) Playwright, WebP screenshots, phone width.

## 20. Consumer sketches (informative)

### 20.1 First consumer app (DDD host)

- Provider `plan` in the app's Infrastructure layer: `preview()` = plan name + start date + IANA zone (null when the
  plan is closed or purged); `grant()` = a synchronous `JoinPlan` command (membership + pending RSVP, unique plan +
  account), refuses paused accounts (`not_eligible`) and purged / locked plans; `landingPath()` = `/plans/{id}`.
- The app's own invitation model becomes the bundle's link; the app keeps RSVP and reconfirmation in its own model.
- API: the app's controllers map issue / revoke / preview / accept to `JoinLinkOperations`; its plan purge calls
  `purgeResource()` in the purge unit.
- Revoke vs accept: covered by the bundle's test plus the app's browser test.

### 20.2 Second consumer app (standard Symfony, MySQL)

- Today: `expense_group.invite_code` = 16 hex chars (64 bits) in clear, unique, never expires, not revocable or
  rotatable; `GET|POST /join/{code}` adds the member on **GET** (forced join while signed in), no preview, no limiter.
- With the bundle: provider `expense_group` (`grant()` = `GroupMember` add, idempotent by user), group page embeds the
  LinkPanel (0.2) or a "Create link" button (0.1 operations); old route answers 410 "ask for a new link" for one
  release, then removed; migration drops `invite_code` (codes are not imported: they are clear-text and non-expiring).

## 21. REQ mapping

| REQ | Where |
|---|---|
| ARCH-001 (rules 1–8) | §4, §7 (ports as interfaces + VOs), §8 (DBAL, no EM flush), §12 (events after commit, ids), §17 |
| ARCH-002 Deptrac | §4 |
| RUNTIME-001 | No outbound HTTP; bounded queries |
| RUNTIME-002 | §16 |
| RUNTIME-003 | §10, §19 concurrency |
| SEC-001 / 003 / 004 | docs/SECURITY.md (§13), `.github/SECURITY.md`, immediate audits (§18) |
| SEC-005 CSRF | §11.1, §11.3 |
| SEC-006 exact ids | §5.1, §8, §19 |
| UI-001 / 002 / 003 | §11 (house access keys, UiKit scaffolds, remote dialog, confirm) |
| DEMO-014 / 015, TWIG-003 / 005 | Demo on UiKit, FormKit forms |
| I18N-001 … 003 | 10 locales, domain `NowoJoinLinkKitBundle` |
| ASSETS-001 … 005 | — (no own JS in 0.x) |
| SF-006, SF-003 / 004 | §15 strict tree; routes / commands by attribute |
| ORM-001 / 002 | §8 read-only mapping, `table_prefix` |
| PERF-001 | Keyset lists, one indexed lookup per preview |
| OBS-001 | Log channel `join_link_kit`, no secrets |
| API path rule | §11.3 `<prefix>/join-link/v1`, OpenAPI, prefix parameter; web `/j` pages are HTML, not API |
| Runtime settings env/DB | §15: none |
| CS-*, TEST-*, CI-*, DOCS-*, SPECKIT-*, MAKE-*, PKG-*, GIT-* | S0 house template; 100 % before every tag |

## 22. Answers

Recorded in [section 23](#23-answers-2026-12-13): the owner accepted every recommendation of Q-JL-1 to Q-JL-13 on
2026-12-13. The 0.1.0 deviations from this text are in [section 24](#24-010-deviations-from-this-contract).

## 23. Answers (2026-12-13)

The owner accepted every recommendation of Q-JL-1 to Q-JL-13.

- **Q-JL-1** (release plan): 0.1.0 = core + PHP operations + public join pages (`/j`) + purge + contract test kit + demo,
  with an immediate audit; 0.2.0 = manage UI + JSON API v1 + QR, with an immediate audit; 1.0.0 after the REQ audit at
  100 % and SEC-004.
- **Q-JL-2** (token format): `jl1_` + 43 base64url characters (32 random bytes), SHA-256 stored, unique index,
  `hash_equals` re-check.
- **Q-JL-3** ("shown once"): the token is shown only in the issue / rotate result; lists show label and last-4 hint;
  "copy again" is Rotate (new token, same settings, old one revoked at once).
- **Q-JL-4** (where the token travels): web `GET /j/{token}` moves the hash into the session and answers 303 to the
  token-less `/j`, no OpenGraph; API: token in the JSON body (0.2).
- **Q-JL-5** (dead links): unknown, malformed or resource gone answer a neutral 404; expired, revoked and used up answer
  410 with a reason.
- **Q-JL-6** (transaction of the host grant): default `in_transaction` (claim + acceptance + host `grant()` in one unit,
  savepoint inside a host transaction); optional `after_commit` with compensation.
- **Q-JL-7** (issuer who loses the right): `canIssueByRef()` is re-checked at accept (and preview); a false answer makes
  the link behave as revoked (`issuer_lost_right`); on by default.
- **Q-JL-8** (AuthKit `invite_only`): a join link never opens registration; Create account is hidden and the page says to
  ask the organiser.
- **Q-JL-9** (non-expiring links): every link expires; default 7 days, bounds 5 minutes to 90 days per resource type.
- **Q-JL-10** (approval-required links): not in 0.x; consider for 0.3.0 only if a consumer asks.
- **Q-JL-11** (cap under concurrency): a per-resource lock row (`nowo_join_link_resource_lock`, default cap 20) makes the
  cap exact.
- **Q-JL-12** (preview content): a host-chosen `JoinPreview` value object with title, start date, time zone, subtitle,
  same-origin image path and at most 8 escaped extra scalars; no slot for members, counts, e-mails or ids.
- **Q-JL-13** (repository): create `nowo-tech/JoinLinkKitBundle` (public, MIT) and start S0 + 0.1.0; the owner registers
  `nowo-tech/join-link-kit-bundle` on Packagist before the first tag.

## 24. 0.1.0 deviations from this contract

The code of 0.1.0 differs from the text above in these accepted points:

| # | Deviation | Reason |
|---|---|---|
| 1 | The token hash is stored as `CHAR(64)` lowercase hex (unique-indexed), not `BINARY(32)` (sections 6, 8) | One column type that is portable across MySQL, MariaDB, PostgreSQL and SQLite; still unique-indexed and compared with `hash_equals` |
| 2 | Timestamps are UTC with second precision | Portable across the four platforms; links expire in minutes or more, so sub-second precision buys nothing |
| 3 | No opportunistic purge on issue (section 8); purging is the command or the Scheduler bridge only | Keeps issue latency bounded and a request free of unrelated deletes |
| 4 | `IssuedJoinLink::$url` is nullable: null when the pages are off and no URL generator is configured | A host without bundle pages builds its own URL from the token |
| 5 | AuthKit is read only through the container parameter `nowo_auth_kit.registration_mode` (only `always` allows self-registration); no AuthKit code dependency | Keeps the bridge optional and the dependency graph clean |
| 6 | The issuer re-check runs before the write unit, and the resulting revoke (`issuer_lost_right`) runs in a unit of its own (section 10 puts the re-check in the unit) | The checker is host code and may query anything; keeping it outside the row lock avoids holding the lock during it, and the revoke must survive the refusal that follows |
| 7 | A preview of a link whose issuer lost the right answers revoked without writing | A preview never writes (GET safety); the next accept revokes it |
| 8 | The web route prefix is configurable (`web.path_prefix`, default `/j`) | Hosts with a `/j` of their own; exposed as `nowo_join_link_kit.web_path` |
| 9 | 10 locales (en, es, it, fr, pt, de, nl, ca, eu, gl) instead of 7 | House standard of the other bundles |
| 10 | No `ui`, `api` or `qr` configuration keys in 0.1.0 | They arrive with 0.2.0; the strict tree refuses them until then |
| 11 | The write unit uses Symfony's `doctrine` registry, so a host entity manager closed by a conflict is repaired; the configuration key is `doctrine.entity_manager` (not `doctrine.connection`) | The host's `grant()` may flush its own entity manager inside the unit; the bundle's connection is the manager's connection |
| 12 | A replay by a member this link already admitted answers `AlreadyAccepted` (not `AlreadyMember`) | The recorded acceptance tells the two apart; an existing member without an acceptance still gets `AlreadyMember` and one recorded row |
| 13 | In `after_commit` mode a replay calls `grant()` again only while the acceptance is `pending_grant` (at-least-once); a settled acceptance is never granted again | Repairs the window between the claim commit and the grant without letting a removed member back in; `grant()` must be idempotent |
| 14 | `purgeResource()` deletes the links, their acceptances and the lock row directly; it does not write a `purged` revoke first (section 9) | The resource is gone, so nothing is left to read the revoke; one delete per batch keeps the purge bounded. `RevokeReason::Purged` stays in the enum for 0.2.0 listings |
| 15 | Configuration keys beyond section 15: `actor_resolver`, `links.url_generator`, `web.layout`, `web.registration_availability`, `audit.sink`, `scheduler.*`; no `transaction.runner` | Each port of section 7 can be replaced by a service id; the runner is always transaction-doctrine's |
| 16 | Extra operations `browse()` (list without a user, for the console), `locate()` (token to id for the pages) and `purgeClosed()` (retention); `rotate()` shares the `issue` rate limit | Needed by the console, the pages and the purge; a rotate issues a token |
| 17 | The preview image field is `imagePath` (same-origin path), not `imageUrl` | The name says what is accepted |
| 18 | The join flash message is translated when the controller stores it | Host layouts print flashes as text |
| 19 | An acceptance has a state, `pending_grant` → `joined` (column `state`). The member check, the cap and the insert all run under the link row lock; the acceptance is inserted (`pending_grant`) before `grant()`, and the claim branches on whether the insert added a row (no second use, no second grant). A replay by someone this link admitted (outcome `joined`) who is no longer a member is refused, `JOIN_005` reason `removed`, in both grant modes; someone recorded `already_member` who left since joins afresh (cap, use, row reclaimed) (QJA-L1, QJA-L3, QJA-v-I2) | A removed member could otherwise re-enter through the link that once admitted them, past the cap; the state tells a lost grant (retry) from a settled one (refuse) |
| 20 | `forgetActor()` first revokes, in the same unit, every open link the actor issued (`issuer_lost_right`, no revoker), then erases; the revoked events follow the commit. With `security.recheck_issuer` on, a link without an issuer fails closed (QJA-M1) | A forgotten issuer can no longer be re-checked, so its links must not stay usable by default |
| 21 | Configuration key `security.redact_log_tokens` (default `true`): a Monolog 3 processor (`Bridge\Monolog\RedactJoinTokensProcessor`, tag `monolog.processor`) redacts join tokens in every log record (QJA-L2) | The router, the HTTP kernel and error trackers log the request URI of `GET /j/{token}` before the bundle redirects |
| 22 | The console commands (`console.command` with `command`), the Scheduler schedule (`scheduler.schedule_provider`) and the purge handler (`messenger.message_handler` with `handles`) are registered by explicit tags in `ServiceDefinitions`, and the join routes by the route loader type `nowo_join_link_kit`, not by `#[AsCommand]` / `#[AsMessageHandler]` / `#[Route]` attributes. Owner OK 2026-12-14: JoinLinkKit is an exception to REQ-SF-004 rule 8 (route loader) | Bundle services are not autoconfigured, so each gets its dependencies and its tag explicitly; the schedule and the handler exist only with `scheduler.enabled` and the routes only with `web.enabled`, so a host never gets a handler or a route it did not enable; the route prefix is configurable (row 8) |
| 23 | Owner answers 2026-12-14: `twig/extra-bundle`, `twig/string-extra`, `symfony/form` and `symfony/twig-bundle` stay in `require` (REQ-TWIG-004; the join page needs them); the settings marked env-only in [CONFIGURATION.md](CONFIGURATION.md) stay env-only (security and data-deleting settings fail closed and stay in the environment, house rule) | Recorded decisions |
