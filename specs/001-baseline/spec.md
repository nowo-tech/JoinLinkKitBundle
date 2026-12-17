# Feature Specification: JoinLinkKitBundle baseline

**Feature Branch**: `001-baseline`
**Created**: 2026-12-13
**Status**: Baseline of release 0.1.0 (core and PHP operations, public join pages, purge, contract test kit, demo)
**Input**: Design contract [`docs/CONTRACT.md`](../../docs/CONTRACT.md) (answers in §23, 0.1.0 deviations in §24) and the
0.1.0 source tree.

Related: [`docs/SPEC-DRIVEN-DEVELOPMENT.md`](../../docs/SPEC-DRIVEN-DEVELOPMENT.md),
[`docs/CONFIGURATION.md`](../../docs/CONFIGURATION.md), [`docs/USAGE.md`](../../docs/USAGE.md),
[`docs/SECURITY.md`](../../docs/SECURITY.md), [`docs/CONCURRENCY.md`](../../docs/CONCURRENCY.md),
[`code-inventory.md`](code-inventory.md).

## Summary

JoinLinkKitBundle gives a Symfony application shareable **join links**: the manager of a resource (a plan, a group, a
board) issues a link, shares it in a group chat, and whoever opens it sees a short host-chosen preview, signs in and
joins. The host owns the resource and the membership through a **resource provider** (tag
`nowo_join_link_kit.resource_provider` / `#[AsJoinResourceProvider]`); the bundle owns the links (bearer tokens stored
only as SHA-256), their expiry, use limits, revocation, the accept race and the public pages. The configuration root is
`nowo_join_link_kit` (strict). Main surfaces in 0.1.0: the provider SPI
(`Nowo\JoinLinkKitBundle\Domain\Port\JoinResourceProviderInterface`, `AbstractJoinResourceProvider`), the application
entry point `JoinLinkOperations`, the public pages `GET /j/{token}`, `GET /j`, `POST /j/accept`, the console commands
`nowo:join-link-kit:{list,purge,actor:forget}`, the Scheduler purge, the bundle tables `<prefix>join_link`,
`<prefix>join_link_acceptance` and `<prefix>join_link_resource_lock` (DBAL writes, read-only mapping) and the contract
test kit in `src/Testing`. The manage UI, the JSON API v1 and QR codes are 0.2.0 ([`docs/ROADMAP.md`](../../docs/ROADMAP.md)).

## User scenarios

### US-01 — Expose a resource type (Priority: P1)

- **Given** a standard host, **when** it extends `AbstractJoinResourceProvider` with `#[AsJoinResourceProvider('board')]`,
  **then** links can be issued for `board` resources and accepted through the provider's `grant()`.
- **Given** a DDD host, **when** it implements `JoinResourceProviderInterface` and tags the service, **then** it works the
  same without the base class; two providers of one type, or a type that does not match the tag, fail the container build.

### US-02 — Issue, list, rotate and revoke (Priority: P1)

- **Given** a manager (access checker `canManage()`), **when** `issue()` runs, **then** a link with a `jl1_` token is
  returned once (URL included when the pages are on), only its hash and a 4-character hint are stored, and it expires
  (default 7 days, bounds 5 minutes to 90 days per type).
- **Given** 20 open links on a resource, **when** a 21st is issued concurrently, **then** exactly one per free slot
  succeeds (per-resource lock row) and the others fail with `JOIN_008`.
- **Given** a link, **when** it is rotated, **then** a new token with the same settings is returned and the old link is
  revoked (`rotated`) in the same unit; **when** it is revoked, **then** later accepts answer `410 revoked`; revoking twice
  is a no-op.
- **Given** a user who may not manage the resource, **then** every manage call is refused (`ACCESS_001`, or `ACCESS_002`
  when `security.hide_forbidden_resources` is false).

### US-03 — Open a link and see the preview (Priority: P1)

- **Given** a valid token, **when** `GET /j/{token}` is requested, **then** its hash is kept in the session and the browser
  is sent `303` to `/j`, which shows the preview (title, start, subtitle, image path, at most 8 extra scalars) and never
  members, counts, e-mails or ids.
- **Given** an unknown or malformed token, **then** a neutral `404` page is shown and nothing is written to the session;
  **given** an expired, revoked or used-up link, **then** `410` with the reason.
- **Given** a visitor, **then** the page offers Sign in and, only when registration is open (never under AuthKit
  `invite_only`), Create account, both returning to `/j`.

### US-04 — Join (Priority: P1)

- **Given** a signed-in user on `/j`, **when** the Join form is posted with a valid CSRF token, **then** one use is claimed,
  an acceptance is recorded and the provider grants the membership in the same write unit; the user lands on the
  provider's landing path with a flash.
- **Given** two users racing for the last use, **then** exactly one joins and the other gets `410 used_up`; **given** the
  same user posting twice, **then** the second answers `AlreadyAccepted` without consuming a use.
- **Given** a provider refusal (closed, capacity, blocked), **then** nothing is consumed and the page shows the reason.
- **Given** an issuer who lost the right to invite (`security.recheck_issuer`), **then** the link behaves as revoked
  (`issuer_lost_right`).

### US-05 — Retention and privacy (Priority: P2)

- **Given** links expired or revoked more than `retention.closed_days` ago, **when** `nowo:join-link-kit:purge` or the
  Scheduler purge runs, **then** they and their acceptances are deleted in batches; `purgeResource()` removes every link
  of a deleted resource.
- **Given** an actor, **when** `nowo:join-link-kit:actor:forget <ref> --export` runs, **then** the actor's issued links and
  acceptances are exported and the references are erased.

### US-06 — Provider contract test kit (Priority: P2)

- **Given** a host provider, **when** its test extends `JoinResourceProviderContractTestCase`, **then** the kit proves type
  match, a preview without private text, a same-origin landing path, refusal of escalating roles and an idempotent grant.

## Functional requirements

| ID | Requirement |
| --- | --- |
| FR-BUNDLE-001 | Bundle class, strict configuration tree with validated defaults, prepend of Twig namespace, FormKit profile and Doctrine mapping. |
| FR-BUNDLE-002 | Service wiring for standard and DDD hosts; compiler passes validate providers and CSRF availability. |
| FR-MODEL-001 | Exact identifiers and value objects validated in constructors (REQ-SEC-006). |
| FR-TOKEN-001 | Token format `jl1_` + 43 base64url characters, SHA-256 hash stored, `hash_equals` re-check, 4-character hint; tokens redacted from Monolog records. |
| FR-PROVIDER-001 | Provider SPI, base class, attribute, registry by type. |
| FR-ISSUE-001 | Issue / rotate / revoke / list with access checks, expiry bounds, max uses, label, active-link cap under a lock row. |
| FR-ACCEPT-001 | Preview and accept: 404 / 410 rules, row lock, unique acceptance inserted `pending_grant` before the grant and settled `joined`, use counter, host grant in the unit (or after commit with compensation; a replay grants only a pending acceptance), a removed member refused (`removed`), issuer re-check failing closed without an issuer. |
| FR-CONC-001 | Write units with replays, conflict codes `CONFLICT_001` / `CONFLICT_002`, lost-savepoint handling (REQ-RUNTIME-003). |
| FR-WEB-001 | Public pages `/j/{token}`, `/j`, `/j/accept`: session hand-off, CSRF, sign-in redirect, security headers, translated messages. |
| FR-RATE-001 | Rate limits preview, miss, accept and issue on hashed client keys. |
| FR-AUDIT-001 | Events after commit and audit records (PSR-3 sink, AuditKit bridge). |
| FR-STORAGE-001 | DBAL store with read-only ORM mapping, table prefix, binary NO PAD collations. |
| FR-RETENTION-001 | Purge of closed links (command, Scheduler), purge of a resource. |
| FR-PRIVACY-001 | Export and forget of an actor; forget revokes the actor's open links first. |
| FR-AUTH-001 | Registration availability (AuthKit bridge, open default) and sign-in / sign-up routes. |
| FR-TESTKIT-001 | Provider contract test kit. |
| FR-SETTINGS-001 | Runtime settings port (REQ-RUNTIME-004): `.env` or database values, clamped, env-only settings kept from the configuration. |
| FR-I18N-001 | Translations of the pages in 10 locales (domain `NowoJoinLinkKitBundle`). |

## Key entities

- **JoinLink**: one issued link of a resource (`<prefix>join_link`): SHA-256 token hash and 4-character hint, label, expiry, max uses, use counter, status (active, expired, revoked, exhausted), issuer and revoker references. The token itself is never stored.
- **JoinLinkAcceptance**: the unique (link, actor) record of one acceptance (`<prefix>join_link_acceptance`), `pending_grant` then `joined`; a member the host removed is refused (`removed`).
- **JoinLinkResourceLock**: the per-resource lock row (`<prefix>join_link_resource_lock`) that serialises issuing and the active-link cap.
- **ResourceRef** / **ActorRef** / **JoinLinkId**: exact, validated identifier value objects (REQ-SEC-006).
- **Resource provider** (`JoinResourceProviderInterface`): the host's side of a resource type (preview, can-issue, grant); the bundle never owns resources or membership.

## Success criteria

- **SC-001**: PHPUnit 100 % line coverage of `src/`; database suite on SQLite, MySQL 8.4 and 9.7, MariaDB 11.4 and PostgreSQL,
  including the two-connection race tests.
- **SC-002**: PHPStan max, Deptrac 0 violations, igor (worker state) clean.
- **SC-003**: Demo e2e: issue as owner, open signed out, sign in, join, revoked link 410, unknown link 404.
- **SC-004**: 100 % code inventory: every tracked file under `src/` (`git ls-files src`) appears in [`code-inventory.md`](code-inventory.md) and maps to a requirement id above.

## Non-goals

- The manage UI, the JSON API v1 and QR codes (0.2.0, [`docs/ROADMAP.md`](../../docs/ROADMAP.md)).
- Owning users, resources or membership: the host does, through the provider.
- Sending the link (chat, e-mail): the host shares it.
- Storing or logging a plaintext token (only the SHA-256 hash and a hint are kept).

## Assumptions

- The host provides authentication (a security user identifier) and the resource provider for every exposed type.
- Standard Symfony hosts use the attribute mapping on the default connection; DDD hosts use the XML mapping and their own ports (REQ-ARCH-001).
- The kernel may be kept between requests (FrankenPHP worker mode); nothing is memoised between requests.

## Validation commands

```bash
make qa              # cs-check, phpstan, deptrac, tests
make test-coverage   # 100 % PHP line coverage of src/
make release-check   # everything above plus igor, translations and the demo checks
make test-with-db    # the real-database suites (as CI)
```

