# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.1] - 2026-12-17

Fixes from a host application's adoption of 0.1.0. No breaking change; see [UPGRADING](UPGRADING.md#to-011).

### Changed

- The three console commands carry `#[AsCommand]` and `PurgeJoinLinksHandler` carries `#[AsMessageHandler(handles: PurgeJoinLinks::class)]` (the explicit service tags stay, behaviour unchanged).

### Fixed

- **AuthKit sign-in / sign-up on `/j`**: with `web.login_route` / `web.register_route` left null, the join page showed
  "Sign in to join." without buttons although AuthKit was installed. The bundle looked for AuthKit while its own
  extension loaded, where the other bundles' extensions are not visible, so AuthKit was never found whatever the order
  in `config/bundles.php`. The routes are now resolved when the container compiles (`ResourceProviderPass`), from
  AuthKit's extension or its `nowo_auth_kit.registration_mode` parameter, with the route names of AuthKit's default
  profile (`nowo_auth_kit_login` / `nowo_auth_kit_register` unless renamed). Configured routes still win. Tested with
  AuthKit registered before and after the bundle. A sign-in / sign-up route that does not exist (AuthKit installed, its
  routes not imported) hides the button, keeps the `401` page for the accept and logs a warning (channel
  `join_link_kit`) instead of answering `500`.
- **Date-only starts showed `00:00`**: the join page printed every date as `Y-m-d H:i`. Dates now go through the new
  Twig filter `|nowo_join_link_date`, localized in the request locale with ext-intl (`IntlDateFormatter` medium date and
  short time; `Y-m-d` / `Y-m-d H:i` without ext-intl or for a locale ICU refuses), in the preview's `timezone` as
  before.

### Added

- `JoinPreview::$startsAtDateOnly` (last constructor argument, default `false`): the start is a calendar day, its
  `Y-m-d` as given (never shifted into `timezone`), shown without time and zone, `<time datetime="Y-m-d">`.
- `JoinClientKeyFactoryInterface` (`Infrastructure\Symfony\Web`, autowirable): `fromRequest(Request)` and
  `fromIp(?string)` (only an address resolved like `Request::getClientIp()`, never a raw `X-Forwarded-For`) return the
  pages' rate-limit `ClientKey`, so a host's own controllers share the pages' limiter
  buckets. `ClientKeyFactory` implements it and stays internal; the join page controller depends on the interface.
- [RECIPE.md](RECIPE.md): what the recipe installs, the manual steps while it is not on `symfony/recipes-contrib`
  (Flex's auto-generated recipe only registers the bundle and drops `declare(strict_types=1);` from `bundles.php`), and
  the submission steps. `FlexRecipeTest` keeps the recipe valid against the configuration tree and the route loader.

### Changed

- Development image: PHP `intl` with full ICU data, so the localized dates are tested.

## [0.1.0] - 2026-12-14

First release: expiring, revocable join links with hashed shown-once tokens, use limits, minimal preview, atomic accept through a host grant port, public /j pages, purge, GDPR forget/export and a contract test kit. See [UPGRADING](https://github.com/nowo-tech/JoinLinkKitBundle/blob/v0.1.0/docs/UPGRADING.md#to-010).

First release (0.1.0): core, PHP operations and the public join pages. The manage UI, the JSON API v1 and QR codes are
planned for 0.2.0 ([ROADMAP.md](ROADMAP.md)). Design and owner answers: [CONTRACT.md](CONTRACT.md).

### Added

- **Links and tokens**: `jl1_` + 43 base64url characters (32 random bytes), shown once in the issue / rotate result,
  stored only as a lowercase hex SHA-256 (`CHAR(64)`, unique index, `hash_equals` re-check); a label and the last four
  characters (hint) identify a link in lists. Every link expires (default `P7D`, bounds `PT5M` to `P90D` per resource
  type), may carry a use cap, can be revoked at once and rotated ("copy again" is a rotate). At most 20 open links per
  resource, enforced exactly by a per-resource lock row.
- **Providers**: `JoinResourceProviderInterface` (`type`, `preview`, `validateGrant`, `isMember`, `grant`,
  `landingPath`), the optional `AbstractJoinResourceProvider` for standard hosts and `#[AsJoinResourceProvider]`
  registration (or the tag `nowo_join_link_kit.resource_provider`). `JoinPreview` has no slot for members, counts,
  e-mails or ids.
- **Operations**: `JoinLinkOperations::{issue, rotate, revoke, list, browse, locate, preview, accept, purgeResource,
  purgeClosed, forgetActor, exportActor}` with access re-checked on every manage call.
- **Accept**: idempotent (a replay by someone already admitted answers `AlreadyAccepted`, an existing member consumes no
  use), row lock on the link, unique `(link_id, joiner_ref)`, the acceptance inserted `pending_grant` before the host
  `grant()` and settled `joined` after it, the grant inside the same write unit (`transaction.grant_mode:
  in_transaction`, default) or after the commit with compensation (`after_commit`, at-least-once: a replay grants again
  only a `pending_grant` acceptance). Someone this link admitted who is no longer a member is refused (`JOIN_005`,
  reason `removed`) in both modes; someone who was already a member when they accepted and left since joins afresh
  (cap checked, one use). The issuer's right is re-checked at preview and accept (`security.recheck_issuer`);
  a link whose issuer lost it, or that has no issuer, behaves as revoked (`issuer_lost_right`).
- **Public join pages** (UiKit + FormKit, `web.enabled`): `GET /j/{token}` moves the link into the session and answers
  `303` to `GET /j`; `GET /j` shows the host's preview with Sign in / Create account / Join / Open; `POST /j/accept`
  needs a signed-in user and a CSRF token and uses the session link only. Dead links answer `404` (unknown) or `410`
  with the reason (`expired`, `revoked`, `used_up`). Configurable prefix (`web.path_prefix`), layout, login and register
  routes; Twig function `nowo_join_link_pending_path()` for a "continue joining" banner; template
  `@NowoJoinLinkKitBundle/join.html.twig` overridable per host; FormKit profile `join_link_kit`.
- **Concurrency** (REQ-RUNTIME-003): write units on `nowo-tech/transaction-doctrine` (replays up to
  `transaction.max_replays`, default 3, `CONFLICT_001` / `CONFLICT_002` with `CommitLedger`), `409` by default
  (`transaction.conflict_status` 409 or 503), `Retry-After` only when nothing committed, `X-Conflict-Code` header.
- **Rate limits** on preview (60 per minute), unknown tokens (20 per 15 minutes), accept (20 per hour) and issue (30 per
  hour) on `symfony/rate-limiter` (pool `cache.rate_limiter`); keys are SHA-256 of a salted client IP (IPv6 per /64);
  `429` with `Retry-After` (`RATE_001`).
- **Access**: deny by default (`security.manage_roles` empty), `JoinLinkAccessCheckerInterface` (`canManage`,
  `canIssueByRef`), role-based and allow-all (demo) checkers, the `nowo_join_link_kit.access_check` event
  (`JoinLinkAccessCheckEvent`), `security.access_roles` for joiners, `hide_forbidden_resources` (`ACCESS_001` /
  `ACCESS_002`).
- **Events and audit** after the commit: `JoinLinkIssuedEvent`, `JoinLinkRotatedEvent`, `JoinLinkRevokedEvent`,
  `JoinLinkAcceptedEvent`, `JoinLinkRefusedEvent`, `JoinLinksPurgedEvent`; PSR-3 audit sink (channel `join_link_kit`) and
  the AuditKit bridge. No token, hash or URL in any of them.
- **Bridges**: AuditKit (audit sink), AuthKit (sign-in and register routes default to AuthKit's; Create account only
  when the container parameter `nowo_auth_kit.registration_mode` is `always`, so a join link never opens registration),
  Scheduler (`scheduler.enabled`: daily purge schedule `nowo_join_link_kit`).
- **Console**: `nowo:join-link-kit:list`, `nowo:join-link-kit:purge` (closed links past `retention.closed_days`, default
  30, or one resource) and `nowo:join-link-kit:actor:forget` (revokes the actor's open links, then erases;
  `--export` prints what is held).
- **Storage**: tables `nowo_join_link`, `nowo_join_link_acceptance` and `nowo_join_link_resource_lock` (prefix
  configurable), mapped read-only (XML or attributes) and written through DBAL; binary NO PAD collations on MySQL /
  MariaDB; UTC timestamps with second precision. SQLite, MySQL 8.4 and 9.7, MariaDB 11.4 and PostgreSQL 17 in CI.
- **Contract test kit**: `Nowo\JoinLinkKitBundle\Testing\JoinResourceProviderContractTestCase`.
- **Runtime settings** (REQ-RUNTIME-004): `JoinLinkKitSettingsProviderInterface` serves link lifetimes, use limits, the
  open-link cap, the list page size and the retention from `.env` or a database (default: the configuration); values
  are clamped and env-only settings are never taken from the provider. Declared in `JoinLinkSettings::SETTINGS`.
- **Twig Extra** (REQ-TWIG-004): `twig/extra-bundle` and `twig/string-extra` are required; `make check-twig-extra`
  runs in `release-check`.
- **Strict configuration tree** (`nowo_join_link_kit`), Flex recipe, 10 locales (en, es, it, fr, pt, de, nl, ca, eu, gl,
  domain `NowoJoinLinkKitBundle`), FrankenPHP worker mode without kernel reset (worker test: 300 mixed requests, two
  clients, memory bound 2 MiB), Deptrac layers, PHPStan level max, Igor, 100 % coverage.
- PHP `>=8.2 <8.7`; Symfony `^7.4 || ^8.0`. CI adds a forward-compatibility workflow with a PHP 8.6 cell and a
  Symfony 8.2 cell (release candidates, allowed to fail until 8.2.0 is stable).

### Security

- Only the SHA-256 of a token is stored; the token is never logged, evented, audited, kept in the session or put in a
  message; `JoinToken` redacts itself.
- The token leaves the URL at once (session move and `303` to `/j`); responses carry `Cache-Control: private, no-store`,
  `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow`, `X-Frame-Options: DENY` and
  `Content-Security-Policy: frame-ancestors 'none'`; no OpenGraph tags.
- GET never changes anything; joining is a POST with a CSRF token bound to the link, and the container refuses to
  compile with the pages on and form CSRF off.
- Managing links is denied by default; a join link never bypasses AuthKit's `invite_only` registration.
- Join tokens are redacted from every Monolog record (`RedactJoinTokensProcessor`, `security.redact_log_tokens`, on by
  default), so the request URI the router or an error tracker logs never keeps a usable link.
- Rate-limit keys of IPv4-mapped IPv6 addresses use the IPv4; `Retry-After` is never below one second.
- The security audit of 0.1.0 (REQ-SEC-004) is required before the first tag; the QJA findings (forgotten issuer's
  links stay usable, removed member re-entry, tokens in framework logs, claim branches) are fixed in this release.
