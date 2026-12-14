# Configuration

## Table of contents

- [Full reference](#full-reference)
- [Resource types](#resource-types)
- [Doctrine](#doctrine)
- [Transaction](#transaction)
- [Limits and retention](#limits-and-retention)
- [Rate limits](#rate-limits)
- [Web pages](#web-pages)
- [Links](#links)
- [Audit](#audit)
- [Scheduler](#scheduler)
- [Security](#security)
- [Timeouts](#timeouts)
- [Rules checked at build time](#rules-checked-at-build-time)
- [Translations](#translations)
- [Runtime settings (.env or database)](#runtime-settings-env-or-database)
- [Not configurable](#not-configurable)

The tree is strict (REQ-SF-006): an unknown key, a value out of range or an invalid combination fails the container
build with a message naming the path. Every key below is optional. The runtime settings a host may serve from `.env` or a
database are listed in [Runtime settings](#runtime-settings-env-or-database); `rate_limit.ip_salt` (default
`%kernel.secret%`) is the only secret. The keys `ui`, `api` and `qr` of the contract arrive with 0.2.0.

## Full reference

```yaml
nowo_join_link_kit:
    resource_types:                     # per registered provider type; a type without an entry gets these defaults
        board:
            default_role: participant   # [a-z][a-z0-9_]{0,31}
            default_expires_in: P7D     # ISO 8601 (days, hours, minutes, seconds), 300 s .. 360 days
            min_expires_in: PT5M        # 60 s .. 360 days
            max_expires_in: P90D        # 300 s .. 360 days
            max_uses_limit: 10000       # 1 .. 1 000 000
            manage_roles: null          # null: security.manage_roles; or a list of ROLE_* names
    actor_resolver: null                # service id of a JoinActorResolverInterface
    doctrine:
        entity_manager: null            # null: the default entity manager
        table_prefix: nowo_             # [a-z][a-z0-9_]{0,15} or ''
        mapping: xml                    # xml | attribute
    transaction:
        max_replays: 3                  # 1 .. 5 attempts of a write unit (1 = no replay)
        grant_mode: in_transaction      # in_transaction | after_commit
        conflict_status: 409            # 409 | 503
    limits:
        max_active_per_resource: 20     # 1 .. 1000
        list_page_size: 50              # 1 .. 200
    rate_limit:
        preview: { enabled: true, policy: sliding_window, limit: 60, interval: '1 minute' }
        miss:    { enabled: true, policy: sliding_window, limit: 20, interval: '15 minutes' }
        accept:  { enabled: true, policy: sliding_window, limit: 20, interval: '1 hour' }
        issue:   { enabled: true, policy: sliding_window, limit: 30, interval: '1 hour' }
        cache_pool: cache.rate_limiter
        ip_salt: '%kernel.secret%'
    retention:
        closed_days: 30                 # 0 .. 3650
    web:
        enabled: true
        path_prefix: /j                 # /j, /join, /a/b (1 to 4 segments of [a-z0-9_-], first char alphanumeric)
        pending_ttl: PT1H               # 60 s .. 24 h
        login_route: null               # null: nowo_auth_kit_login when AuthKit is registered
        register_route: null            # null: nowo_auth_kit_register when AuthKit is registered
        layout: null                    # Twig layout of the pages (null: UiKit's guest layout)
        registration_availability: null # service id of a JoinRegistrationAvailabilityInterface
    links:
        url_generator: null             # service id of a JoinUrlGeneratorInterface
    audit:
        auditkit: true
        sink: null                      # service id of a JoinLinkAuditSinkInterface (wins over auditkit)
        log_level: notice               # debug | info | notice | warning
    scheduler:
        enabled: false
        frequency: '1 day'
    security:
        access_roles: [ROLE_USER]       # roles a signed-in joiner needs on the pages ([] = any signed-in user)
        access_checker: null            # service id of a JoinLinkAccessCheckerInterface, or allow_all (demos)
        allow_unauthenticated: false    # demos only
        manage_roles: []                # nobody may manage links by role until you map it
        recheck_issuer: true
        hide_forbidden_resources: true
        redact_log_tokens: true         # Monolog processor that redacts join tokens in every record
```

## Resource types

`resource_types.<type>` holds the limits of one resource type. The key is the type of a registered provider
(`[a-z][a-z0-9_]{0,31}`); a provider without an entry uses the defaults above, so an entry is only needed to change them.

| Key | Default | Meaning |
| --- | --- | --- |
| `default_role` | `participant` | Role of a link issued without an explicit role. The provider's `validateGrant()` has the last word |
| `default_expires_in` | `P7D` | Lifetime of a link issued without one. Every link expires |
| `min_expires_in` / `max_expires_in` | `PT5M` / `P90D` | Bounds of the requested lifetime; outside them issue answers `JOIN_006` |
| `max_uses_limit` | `10000` | Highest `maxUses` a link may carry (a link without `maxUses` has no cap) |
| `manage_roles` | `null` | Roles that may manage links of this type (replaces `security.manage_roles` for it); `[]` means nobody |

Durations are ISO 8601 with days, hours, minutes and seconds (`P7D`, `PT5M`, `P1DT12H`); weeks, months and years are
refused. `min_expires_in <= default_expires_in <= max_expires_in` is required.

`actor_resolver` replaces the default resolver (the Symfony user identifier) with your own
`JoinActorResolverInterface`; returning null for a user refuses their accept (`not_eligible`).

## Doctrine

`doctrine.entity_manager` names the entity manager whose connection holds the three tables and runs the write units
(null: the default one). Use the connection of your membership tables to get one transaction for the use and the host
grant. `doctrine.table_prefix` is applied to the mapping and to every statement
([INSTALLATION.md](INSTALLATION.md#table-prefix)).
`doctrine.mapping: attribute` maps the entities in `Infrastructure/Doctrine/Entity` instead of the XML files. The
mappings are read-only: the bundle writes through DBAL and never flushes an entity manager.

## Transaction

| Key | Default | Meaning |
| --- | --- | --- |
| `max_replays` | `3` | Attempts of a write unit after a deadlock, lock wait timeout or serialization failure |
| `grant_mode` | `in_transaction` | `in_transaction`: the use and the host `grant()` in one unit (exactly once). `after_commit`: claim first (acceptance `pending_grant`), `grant()` after the commit, then settle or compensate; a replay grants again only a `pending_grant` acceptance; `grant()` must be idempotent (at-least-once) |
| `conflict_status` | `409` | HTTP status of a lock conflict on the pages: `409` or `503` |

Details: [CONCURRENCY.md](CONCURRENCY.md).

## Limits and retention

`limits.max_active_per_resource` (20) caps the open links (not revoked, not expired) of one resource; issue and rotate
count them under a per-resource lock row, so the cap is exact under concurrency. `limits.list_page_size` (50) is the
page of `list()` and of the `list` command. `retention.closed_days` (30) is how long an expired or revoked link and its
acceptances stay before the purge ([PRIVACY.md](PRIVACY.md#retention-and-purge)).

## Rate limits

Four limiters on `symfony/rate-limiter`, state in `rate_limit.cache_pool` (`cache.rate_limiter`):

| Limiter | Key | Default | Counted when |
| --- | --- | --- | --- |
| `preview` | client | 60 / 1 minute | `GET /j/{token}` and `GET /j` |
| `miss` | client | 20 / 15 minutes | An unknown or malformed token |
| `accept` | joiner and client | 20 / 1 hour | `POST /j/accept` and `accept()` |
| `issue` | issuer | 30 / 1 hour | `issue()` and `rotate()` |

Each takes `enabled` (false switches that limiter off), `policy` (`sliding_window`, `fixed_window` or `token_bucket`),
`limit` (1 to 100 000) and `interval` (`<n> second|minute|hour|day`, plural allowed). The client key is the SHA-256 of
`ip_salt`, a separator and the client IP (IPv6 reduced to its /64); it only lives in the cache pool. Behind a proxy,
configure Symfony's trusted proxies so the real client IP is used. A refused call answers `429` with `Retry-After`
(`RATE_001`). Your own controllers get the same key from the autowirable `JoinClientKeyFactoryInterface`
([USAGE.md](USAGE.md#client-keys-for-your-own-controllers)).

## Web pages

| Key | Default | Meaning |
| --- | --- | --- |
| `enabled` | `true` | The public pages; false registers no route and needs none of the page packages |
| `path_prefix` | `/j` | Prefix of the three routes; also the parameter `nowo_join_link_kit.web_path` |
| `pending_ttl` | `PT1H` | How long the session keeps the opened link (`GET /j/{token}` to the Join click) |
| `login_route`, `register_route` | `null` | Route names of the sign-in and sign-up pages. Null: AuthKit's when AuthKit is registered (the route names of its default profile, `nowo_auth_kit_login` / `nowo_auth_kit_register` unless renamed), decided when the container compiles, whatever the order of the bundles in `config/bundles.php`; else the button is hidden (no login route: the accept answers `401`) |
| `layout` | `null` | Twig layout wrapped around the pages ([TEMPLATES.md](TEMPLATES.md)) |
| `registration_availability` | `null` | Service deciding whether Create account is shown. Default: AuthKit's `nowo_auth_kit.registration_mode` (only `always` allows it), else always available |

## Links

`links.url_generator` is a service implementing `JoinUrlGeneratorInterface`, used to build the absolute URL of an
issued token. Default: the `/j/{token}` route when the pages are on; with the pages off and no generator,
`IssuedJoinLink::$url` is null and the host builds its own URL from the token.

## Audit

`audit.auditkit` (true) uses AuditKit's action log (`join_link_kit.<action>`) when its recorder exists; otherwise a
PSR-3 sink writes to the `join_link_kit` channel at `audit.log_level` (`notice`). `audit.sink` names your own
`JoinLinkAuditSinkInterface` and wins. Records carry ids, role, hint and outcome, never a token, hash or URL.

## Scheduler

`scheduler.enabled: true` (needs `symfony/scheduler` and `symfony/messenger`) registers the schedule
`nowo_join_link_kit`, which runs `purgeClosed()` every `scheduler.frequency` (default `1 day`; a
`RecurringMessage::every()` frequency such as `PT6H`). Consume it with
`bin/console messenger:consume scheduler_nowo_join_link_kit`. Without Scheduler, run the console command from cron.

Messenger (REQ-MSG-001): the handler `PurgeJoinLinksHandler` is registered by the bundle (tag
`messenger.message_handler`) only when the schedule is on; the message `PurgeJoinLinks` carries no data. The purge is
idempotent and runs in bounded batches, so a failed run is not retried in place and needs no failure transport: the
exception is rethrown (logged by the worker) and the next tick purges what is left. A lock conflict is replayed inside
the write unit first (`transaction.max_replays`).

## Security

Deny by default (REQ-UI-002). `security.manage_roles` (nobody) and `resource_types.<type>.manage_roles` only say who may
manage links by role; a role knows nothing about who owns which resource, so real hosts map ownership with their own
checker or the `access_check` event ([USAGE.md](USAGE.md#access-mapping)).

| Key | Default | Meaning |
| --- | --- | --- |
| `access_roles` | `[ROLE_USER]` | Roles a signed-in user needs to join through the pages; `[]` allows any signed-in user |
| `access_checker` | `null` | Your `JoinLinkAccessCheckerInterface`, or `allow_all` (needs `allow_unauthenticated: true`) |
| `allow_unauthenticated` | `false` | Demos only: managing without a security user |
| `manage_roles` | `[]` | Roles that may manage links of every type |
| `recheck_issuer` | `true` | Re-check at preview and accept that the issuer may still invite; if not, the link behaves as revoked (`issuer_lost_right`). A link without an issuer (forgotten) fails closed while this is on |
| `hide_forbidden_resources` | `true` | A denied manage call answers as not found (`ACCESS_001`) instead of forbidden (`ACCESS_002`) |
| `redact_log_tokens` | `true` | Registers `RedactJoinTokensProcessor` (tag `monolog.processor`, Monolog 3): join tokens become `jl1_[redacted]` in the message, context and extra of every record. See [SECURITY.md](SECURITY.md#logging) |

## Timeouts

The bundle makes no outbound HTTP call and runs no subprocess. Every request does bounded indexed queries; the heaviest
write holds one row lock for one short transaction (plus the host's `grant()`). Keep `grant()` fast and free of remote
calls. The purge runs in batches of 500, each its own unit, so it never holds a long lock; run it from the console or
Scheduler, where no web timeout applies.

## Rules checked at build time

- Every `resource_types` key matches `[a-z][a-z0-9_]{0,31}`; durations are valid and `min <= default <= max`.
- `doctrine.table_prefix` matches `[a-z][a-z0-9_]{0,15}` or is empty; `doctrine.mapping` is `xml` or `attribute`.
- Integer ranges of the tables above; `rate_limit.*.interval` looks like `15 minutes`; `web.path_prefix` is a path.
- Role lists are lists of `ROLE_*` names.
- `security.access_checker: allow_all` needs `security.allow_unauthenticated: true`.
- With `web.enabled`: `twig/twig`, `symfony/form`, `symfony/security-csrf`, UiKit, FormKit and `symfony/security-bundle`
  must be installed, and form CSRF protection must be on.
- `scheduler.enabled` needs `symfony/scheduler` and `symfony/messenger`.
- Providers (compiler pass): every tag has a valid `type`, types are unique.

## Translations

Pages, flashes and messages use the translation domain `NowoJoinLinkKitBundle` with catalogues in 10 locales: `en`,
`es`, `it`, `fr`, `pt`, `de`, `nl`, `ca`, `eu`, `gl` (keys `join_link_kit.page.*`, `join_link_kit.refused.*`,
`join_link_kit.flash.*`, `join_link_kit.error.*`). A host refusal reason (`JoinRefusedException`) is looked up as
`join_link_kit.refused.<reason>`; add your own reasons to your catalogue. Override a message in your application (your
`translations/` directory wins over the bundle's catalogue):

```yaml
# translations/NowoJoinLinkKitBundle.es.yaml
join_link_kit:
    refused:
        capacity: 'El grupo está completo.'
```

Install `symfony/translation` for translated pages.

## Runtime settings (.env or database)

REQ-RUNTIME-004: the operations ask the port `Nowo\JoinLinkKitBundle\Application\JoinLinkKitSettingsProviderInterface`
(`settings(): JoinLinkSettings`) on every call. The default, `ConfiguredJoinLinkSettingsProvider`, answers this
configuration, so nothing changes for a host that does not opt in. A host that keeps these values in `.env` or in a
database (for example InstanceSettings) aliases the interface to its own service:

```yaml
services:
    Nowo\JoinLinkKitBundle\Application\JoinLinkKitSettingsProviderInterface: '@App\Join\DatabaseJoinLinkSettings'
```

The bundle clamps every value to the bounds of the configuration tree, keeps a resource type's configured lifetimes
when the provider's are not ordered (min <= default <= max), and ignores the env-only settings in the provider's
answer. The same list is in code: `JoinLinkSettings::SETTINGS`.

| Key | Type | Default | Secret | Env-only |
| --- | --- | --- | --- | --- |
| `resource_types.<type>.default_expires_in` | ISO 8601 duration | `P7D` | no | no |
| `resource_types.<type>.min_expires_in` | ISO 8601 duration | `PT5M` | no | no |
| `resource_types.<type>.max_expires_in` | ISO 8601 duration | `P90D` | no | no |
| `resource_types.<type>.max_uses_limit` | int | `10000` | no | no |
| `resource_types.<type>.default_role` | string | `participant` | no | no |
| `limits.max_active_per_resource` | int (1..1000) | `20` | no | no |
| `limits.list_page_size` | int (1..200) | `50` | no | no |
| `retention.closed_days` | int (0..3650) | `30` | no | no |
| `security.recheck_issuer` | bool | `true` | no | yes (security control) |
| `security.redact_log_tokens` | bool | `true` | no | yes (security control, compiled service) |
| `transaction.grant_mode` | `in_transaction` / `after_commit` | `in_transaction` | no | yes (depends on the host's connections) |
| `transaction.max_replays`, `transaction.conflict_status` | int | `3`, `409` | no | yes (bootstrap) |
| `rate_limit.<limiter>.*` | limiter | see [Rate limits](#rate-limits) | no | yes (security control, compiled limiters) |
| `rate_limit.ip_salt` | string | `%kernel.secret%` | yes | yes (system key) |
| `scheduler.enabled`, `scheduler.frequency` | bool, string | `false`, `1 day` | no | yes (bootstrap) |
| `web.enabled` and the other `web.*` keys | bool, strings | see [Web pages](#web-pages) | no | yes (routes and services) |

The bundle makes no outbound call, so no setting is an outbound endpoint (rule 8).

## Not configurable

The deviations from the contract are listed in
[CONTRACT.md](CONTRACT.md#24-010-deviations-from-this-contract).
