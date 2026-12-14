# Join Link Kit Bundle

[![CI](https://github.com/nowo-tech/JoinLinkKitBundle/actions/workflows/ci.yml/badge.svg)](https://github.com/nowo-tech/JoinLinkKitBundle/actions/workflows/ci.yml) [![Packagist Version](https://img.shields.io/packagist/v/nowo-tech/join-link-kit-bundle.svg?style=flat)](https://packagist.org/packages/nowo-tech/join-link-kit-bundle) [![Packagist Downloads](https://img.shields.io/packagist/dt/nowo-tech/join-link-kit-bundle.svg)](https://packagist.org/packages/nowo-tech/join-link-kit-bundle) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php)](https://php.net) [![Symfony](https://img.shields.io/badge/Symfony-7.4%20%7C%208.0%20%7C%208.1%2B-000000?logo=symfony)](https://symfony.com) [![GitHub stars](https://img.shields.io/github/stars/nowo-tech/JoinLinkKitBundle.svg?style=social&label=Star)](https://github.com/nowo-tech/JoinLinkKitBundle) [![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen)](#tests-and-coverage)

> ⭐ **Found this useful?** Install it from [Packagist](https://packagist.org/packages/nowo-tech/join-link-kit-bundle) and give it a star on [GitHub](https://github.com/nowo-tech/JoinLinkKitBundle): it helps us maintain and improve the project.

**Join links for Symfony: share a link, people join a resource of your application** (a plan, a group, a board). The
owner of the resource issues a link that always expires and can be capped, revoked and rotated. Anyone holding it sees
a minimal preview chosen by your application and, once signed in, joins with an explicit POST. The membership is added
by your own code, in the same database transaction that counts the use. Accepting twice changes nothing.

**Standard Symfony by default, DDD / hexagonal opt-in:** a standard host extends `AbstractJoinResourceProvider` and
calls its own services; a DDD host implements `JoinResourceProviderInterface` in its infrastructure layer and calls its
command handlers. The public API is interfaces and value objects with no Symfony, Doctrine or HTTP types; the bundle's
three tables are mapped read-only and written through DBAL, so the bundle never flushes, clears or resets an entity
manager.

> **Compatible with Symfony 7.4, 8.0 and 8.1** · PHP 8.2+ (Symfony 8.x requires PHP 8.4+)

![FrankenPHP Friendly Worker Mode](docs/images/frankenphp-friendly.png)

This bundle is **FrankenPHP worker mode friendly**: the kernel is kept alive and not reset between requests.

| The owner creates a link (shown once) | What a visitor sees when opening it |
|---|---|
| ![Board page of the demo: a new join link shown once, the active links with rotate and revoke](docs/images/demo/owner-link.webp) | ![Public join page of the demo: preview of the board, link expiry and sign in](docs/images/demo/join-page.webp) |

## Features

- **Bearer tokens done right**: `jl1_` + 43 base64url characters (32 random bytes), shown once in the issue / rotate
  result, stored only as SHA-256 (unique index, `hash_equals` re-check). The lists show a label and the last four
  characters. "Copy the link again" is a rotate: a new token with the same settings, the old one revoked at once.
- **Always expiring, capped, revocable**: default lifetime `P7D`, bounds `PT5M` to `P90D` per resource type, an optional
  use cap, a cap of 20 open links per resource enforced exactly under concurrency (a per-resource lock row).
- **Providers**: one service per resource type (`#[AsJoinResourceProvider('board')]`) answers `preview()`,
  `validateGrant()`, `isMember()`, `grant()` and `landingPath()`. The preview type has no slot for members, counts,
  e-mails or ids ([USAGE.md](docs/USAGE.md)).
- **PHP operations**: `JoinLinkOperations::{issue, rotate, revoke, list, browse, locate, preview, accept, purgeResource,
  purgeClosed, forgetActor, exportActor}`, access re-checked on every manage call. A host with its own API calls them
  from its controllers.
- **Public join pages** (UiKit + FormKit, on by default): `GET /j/{token}` moves the token into the session and answers
  `303` to the token-less `GET /j`; `POST /j/accept` needs a signed-in user and a CSRF token. No token in history,
  `Referer` or later logs; no OpenGraph; `no-store`, `no-referrer`, `noindex`, `frame-ancestors 'none'`.
- **Dead links answer honestly**: unknown or malformed `404`; expired, revoked or used up `410` with the reason, so the
  page can say "ask the organiser for a new link".
- **Idempotent accept under concurrency**: a row lock on the link, a unique `(link_id, joiner_ref)`, the host grant
  inside the same write unit (or after the commit with compensation), replays after deadlocks, `CONFLICT_001` /
  `CONFLICT_002` with `X-Conflict-Code` ([CONCURRENCY.md](docs/CONCURRENCY.md)).
- **Issuer re-check**: a link whose issuer lost the right to invite behaves as revoked (`issuer_lost_right`).
- **Rate limits** on preview, unknown tokens, accept and issue (`symfony/rate-limiter`, keys are SHA-256 of a salted
  client IP, IPv6 per /64, never stored outside the cache pool).
- **Audit and events** after the commit (`issued`, `rotated`, `revoked`, `accepted`, `refused`, `purged`): PSR-3 sink or
  the AuditKit bridge; ids only, never a token, hash or URL.
- **AuthKit coexistence** without a code dependency: Sign in / Create account buttons that return to `/j`; Create
  account only when AuthKit's `registration_mode` is `always`; a join link never opens registration.
- **GDPR**: only pseudonymous actor refs and timestamps are stored; `nowo:join-link-kit:actor:forget <ref>` erases,
  `--export` prints what is held ([docs/PRIVACY.md](docs/PRIVACY.md)). Closed links are purged after
  `retention.closed_days` (30) by `nowo:join-link-kit:purge` or the Scheduler bridge.
- **Console**: `nowo:join-link-kit:{list,purge,actor:forget}`.
- **Contract test kit**: `Nowo\JoinLinkKitBundle\Testing\JoinResourceProviderContractTestCase` checks your provider
  (no private data in the preview, idempotent grant, same-origin landing path, no role escalation).
- **Twig function** `nowo_join_link_pending_path()` for a "continue joining" banner on your landing page.
- FrankenPHP worker mode, kernel kept alive and **not reset**: services hold configuration only and a worker test runs
  300 mixed requests of two clients in one kernel with bounded memory
  ([FRANKENPHP-WORKER-AUDIT.md](docs/FRANKENPHP-WORKER-AUDIT.md)).
- 10 locales (en, es, it, fr, pt, de, nl, ca, eu, gl), translation domain `NowoJoinLinkKitBundle`.

Planned for 0.2.0 ([ROADMAP.md](docs/ROADMAP.md)): a manage UI, a JSON API v1 and QR codes.

## Installation

```bash
composer require nowo-tech/join-link-kit-bundle
```

The recipe registers the bundle, writes `config/packages/nowo_join_link_kit.yaml` and imports the routes; until it is
published on `symfony/recipes-contrib`, Flex only registers the bundle and you copy the two files yourself
([docs/RECIPE.md](docs/RECIPE.md)). Create the three bundle tables with your migrations or the Doctrine schema tool,
allow the join paths in `access_control`, write a provider ([docs/INSTALLATION.md](docs/INSTALLATION.md)), then:

```bash
bin/console nowo:join-link-kit:list board 42
bin/console nowo:join-link-kit:purge
```

## Requirements

- PHP >= 8.2, < 8.7 with `ext-json` and `ext-mbstring`
- Symfony 7.4, 8.0 or 8.1; Doctrine DBAL 3.8.2+ / 4, ORM 3.7+, DoctrineBundle 2.8+ / 3
- `symfony/rate-limiter`, `nowo-tech/transaction-contract` ^1.1, `nowo-tech/transaction-doctrine` ^1.10.1
- SQLite, MySQL 8.4 or 9.7, MariaDB 11.4 or PostgreSQL 17 (the databases CI runs)
- For the join pages (`web.enabled`, the default): `symfony/security-bundle`, `symfony/security-csrf`,
  `symfony/form`, `symfony/twig-bundle`, `nowo-tech/ui-kit-bundle` ^2.74.1, `nowo-tech/form-kit-bundle` ^2.25.1
- Optional: `symfony/translation`, `nowo-tech/audit-kit-bundle` (audit bridge), `nowo-tech/auth-kit-bundle` (sign-in
  and registration buttons), `symfony/scheduler` with `symfony/messenger` (scheduled purge), `phpunit/phpunit`
  (contract test kit)

## Configuration

Every key is optional. A host usually maps who may manage links and tunes one resource type:

```yaml
nowo_join_link_kit:
    resource_types:
        board:
            default_expires_in: P7D
            max_uses_limit: 500
    security:
        manage_roles: [ROLE_ADMIN]   # nobody by default; map ownership with a checker or the access_check event
```

Every key, its default and its range: [docs/CONFIGURATION.md](docs/CONFIGURATION.md).

## Usage

**[Standard Symfony host](docs/USAGE.md#standard-symfony-host)**: extend `AbstractJoinResourceProvider`:

```php
#[AsJoinResourceProvider('board')]
final class BoardJoinProvider extends AbstractJoinResourceProvider
{
    public function __construct(private BoardRepository $boards)
    {
        parent::__construct('board', ['participant']);
    }

    public function preview(ResourceRef $resource): ?JoinPreview { /* title, date, subtitle; null = gone */ }
    public function isMember(ResourceRef $resource, ActorRef $joiner): bool { /* read-only */ }
    public function grant(ResourceRef $resource, ActorRef $joiner, GrantRole $role, JoinLinkSnapshot $link): JoinGrantResult
    {
        /* add the membership, idempotent */
    }
    public function landingPath(ResourceRef $resource): string { return '/boards/' . $resource->id->value; }
}
```

Issue a link from a controller of yours (the token is in the result once):

```php
$issued = $operations->issue($this->getUser(), new IssueRequest(ResourceRef::of('board', $id), maxUses: 10));
$url = $issued->url; // https://example.test/j/jl1_...
```

**[DDD / hexagonal host](docs/USAGE.md#ddd--hexagonal-host)**: implement `JoinResourceProviderInterface` in the
infrastructure layer, call your command handler from `grant()`, and plug your own access checker.

Both paths in full, the pages, the host banner, the commands with their exit codes, the access mapping, the error codes
and the contract test kit: [docs/USAGE.md](docs/USAGE.md).

## Demo

`demo/symfony8` (Symfony 8.1, PHP 8.5, FrankenPHP worker mode, MySQL 8.4, UiKit + FormKit, http://localhost:8291): a
home page that lists two boards, a board page where the owner creates, rotates and revokes links, and the join page the
link opens (`/j`). Users `alice` (owns Saturday ride), `bob` (owns Sunday ride) and `carol`; the password is generated
per checkout and printed by `make -C demo/symfony8 users`. Run it with `make -C demo up-symfony8`, then
`make test-e2e` and `make demo-screenshots`. See
[docs/DEMO-FRANKENPHP.md](docs/DEMO-FRANKENPHP.md).

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Flex recipe](docs/RECIPE.md)
- [Configuration](docs/CONFIGURATION.md)
- [Usage](docs/USAGE.md)
- [Contributing](docs/CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Changelog](docs/CHANGELOG.md)
- [Upgrading](docs/UPGRADING.md)
- [Release](docs/RELEASE.md)
- [Security](docs/SECURITY.md)
- [Engram](docs/ENGRAM.md)
- [Spec-driven development](docs/SPEC-DRIVEN-DEVELOPMENT.md)
- [GitHub Spec Kit](docs/SPEC-KIT.md)
- [Roadmap](docs/ROADMAP.md)

### Additional documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Concurrency](docs/CONCURRENCY.md)
- [FrankenPHP worker audit](docs/FRANKENPHP-WORKER-AUDIT.md)
- [Privacy](docs/PRIVACY.md)
- [Templates and pages](docs/TEMPLATES.md)
- [Contract](docs/CONTRACT.md)
- [Demo with FrankenPHP](docs/DEMO-FRANKENPHP.md)
- [GitHub Actions CI](docs/GITHUB_CI.md)
- [PSR evaluation](docs/PSR.md)

## Tests and coverage

- Unit, integration and database suites (PHPUnit): value objects and token redaction, the operations, the join pages
  (headers, CSRF, session flow, dead-link answers), the console commands, the access matrix, the container wiring of
  a standard and a DDD host, the provider contract test kit, and a worker test (one kernel, 300 mixed requests, two
  clients, memory bound 2 MiB). The database suite runs on SQLite and, in CI, on MySQL 8.4, MySQL 9.7, MariaDB 11.4
  and PostgreSQL 17, including the two-connection tests (last slot, revoke against accept, double submit).
- Coverage:
  - PHP: 100%
  - TS/JS: N/A
  - Python: N/A

## License

MIT. See [LICENSE](LICENSE).

## Author

Created by [Héctor Franco Aceituno](https://github.com/HecFranco) at [Nowo.tech](https://nowo.tech).
