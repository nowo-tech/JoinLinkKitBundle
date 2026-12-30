# Installation

## Table of contents

- [Require the package](#require-the-package)
- [Register the bundle](#register-the-bundle)
- [Flex recipe](#flex-recipe)
- [Supported databases](#supported-databases)
- [Create the tables](#create-the-tables)
  - [Table prefix](#table-prefix)
  - [Columns](#columns)
- [Routes and access control](#routes-and-access-control)
- [Optional packages](#optional-packages)
  - [Twig Extra](#twig-extra)
- [First provider and first link](#first-provider-and-first-link)

## Require the package

```bash
composer require nowo-tech/join-link-kit-bundle
# installed with it: symfony/form, symfony/twig-bundle, twig/extra-bundle and twig/string-extra (REQ-TWIG-004)
# the public join pages (web.enabled, on by default)
composer require symfony/security-bundle symfony/security-csrf
composer require nowo-tech/ui-kit-bundle nowo-tech/form-kit-bundle
# optional
composer require symfony/translation              # translated pages and messages (10 locales)
composer require nowo-tech/audit-kit-bundle       # audit bridge
composer require nowo-tech/auth-kit-bundle        # Sign in / Create account buttons
composer require symfony/scheduler symfony/messenger   # scheduled purge
composer require --dev phpunit/phpunit            # the provider contract test kit
```

A host that only wants the PHP operations (its own controllers, no bundle pages) sets `web.enabled: false` and needs
none of the page packages.

## Register the bundle

Flex adds the bundle to `config/bundles.php` (until the recipe is published, Flex's auto-generated recipe rewrites the
file without `declare(strict_types=1);`: put it back if your project uses it). Without Flex, add the bundle yourself:

```php
<?php

declare(strict_types=1);

return [
    // ...
    Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class => ['all' => true],
    Nowo\JoinLinkKitBundle\NowoJoinLinkKitBundle::class  => ['all' => true],
];
```

DoctrineBundle must be registered: the bundle prepends a read-only mapping of its three tables (named
`NowoJoinLinkKitBundle`, XML by default) to the entity manager configured in `doctrine.entity_manager` (the default one
when unset), so your schema tool and your migrations see the tables.

## Flex recipe

The recipe (`.symfony/recipe/nowo-tech/join-link-kit-bundle/0.1/`) registers `Nowo\JoinLinkKitBundle\NowoJoinLinkKitBundle`
for all environments, copies `config/packages/nowo_join_link_kit.yaml` (the defaults, commented) and
`config/routes/nowo_join_link_kit.yaml` (the routes import), and prints the next steps.

**Until the recipe is published on `symfony/recipes-contrib`, Flex only registers the bundle** (its auto-generated
recipe): create `config/packages/nowo_join_link_kit.yaml` (optional, every key has a default,
[CONFIGURATION.md](CONFIGURATION.md)) and `config/routes/nowo_join_link_kit.yaml` (required for the pages,
[Routes and access control](#routes-and-access-control)) yourself. [RECIPE.md](RECIPE.md) has the copy commands and the
publishing steps.

## Supported databases

| Database | Notes |
| --- | --- |
| MySQL 8.4 and 9.7 | Reference columns get `utf8mb4_0900_bin` (binary, NO PAD) through the mapping listener |
| MariaDB 11.4 | Reference columns get `utf8mb4_nopad_bin` |
| PostgreSQL 17 | Text compares exactly by default |
| SQLite | Development and tests |

CI runs the database suite on all five. The bundle tables live on the connection of the entity manager named in
`doctrine.entity_manager`. The host grant is inside the accept transaction only when your provider writes on the same
connection; otherwise use `transaction.grant_mode: after_commit` ([CONCURRENCY.md](CONCURRENCY.md#host-options)).

## Create the tables

The bundle ships no migrations. The tables are mapped (read-only entities `JoinLink`, `JoinLinkAcceptance` and
`JoinLinkResourceLock`), so the usual tools create them:

```bash
# Doctrine Migrations
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate

# or, in development
bin/console doctrine:schema:update --dump-sql
bin/console doctrine:schema:update --force
```

With several entity managers, pass `--em=<name>` (the one in `doctrine.entity_manager`). Check the generated SQL before
running it: the reference columns must carry the binary collation on MySQL / MariaDB.

### Table prefix

`doctrine.table_prefix` (default `nowo_`, `[a-z][a-z0-9_]{0,15}` or empty) is applied to the mapping (tables and index
names) **and** to every DBAL statement of the bundle, so both always agree:

| Prefix | Links | Acceptances | Resource locks |
| --- | --- | --- | --- |
| `nowo_` (default) | `nowo_join_link` | `nowo_join_link_acceptance` | `nowo_join_link_resource_lock` |
| `app_` | `app_join_link` | `app_join_link_acceptance` | `app_join_link_resource_lock` |
| `''` | `join_link` | `join_link_acceptance` | `join_link_resource_lock` |

Changing the prefix of an installed application means renaming the tables in a migration.

### Columns

`<prefix>join_link` (one row per link; never the token):

| Column | Type | Notes |
| --- | --- | --- |
| `id` | string(36), PK | UUID v7 |
| `resource_type`, `resource_id` | string(32), string(128) | The opaque resource reference; binary on MySQL / MariaDB |
| `role` | string(32) | The role the link grants |
| `label` | string(80), nullable | Display only |
| `token_hash` | CHAR(64), unique | Lowercase hex SHA-256 of the token |
| `token_hint` | CHAR(4) | Last four characters of the token (display only) |
| `issued_by`, `revoked_by` | string(190), nullable | Actor refs; nulled by `actor:forget` |
| `issued_at`, `expires_at`, `revoked_at` | datetime | UTC, second precision |
| `max_uses`, `uses` | integer | `max_uses` null = no cap |
| `revoke_reason` | string(32), nullable | `manual`, `rotated`, `resource_closed`, `issuer_lost_right`, `purged` |
| `rotated_from` | string(36), nullable | The link this one replaced |
| `version` | integer | Row version, bumped by every write |

Indexes: unique `token_hash`; `(resource_type, resource_id, revoked_at, expires_at)`, `expires_at`, `revoked_at`,
`issued_by`.

`<prefix>join_link_acceptance` (one row per joiner and link): `id`, `link_id` (foreign key, `ON DELETE CASCADE`),
`joiner_ref` (string(190)), `outcome` (`joined` or `already_member`), `accepted_at`, `state` (string(16), `pending_grant` or `joined`, default
`joined`); unique `(link_id, joiner_ref)`,
index `joiner_ref`.

`<prefix>join_link_resource_lock` (one row per resource that ever had a link): primary key
`(resource_type, resource_id)` and `version`. Issue and rotate update it to serialise the active-link cap.

## Routes and access control

Import the bundle routes (the Flex recipe does it); nothing is registered while `web.enabled` is false:

```yaml
# config/routes/nowo_join_link_kit.yaml
nowo_join_link_kit:
    resource: .
    type: nowo_join_link_kit
```

Routes: `nowo_join_link_kit_open` (`GET /j/{token}`), `nowo_join_link_kit_show` (`GET /j`) and
`nowo_join_link_kit_accept` (`POST /j/accept`), under `web.path_prefix`. The prefix is also the container parameter
`nowo_join_link_kit.web_path` (null when the pages are off). The visitor is not signed in yet when the link opens, so
the paths must be public in your firewall; the accept action checks the user itself and sends a visitor to the login
page:

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: '^/j', roles: PUBLIC_ACCESS }
```

When the pages are on, form CSRF protection is required (the Join button is a form): enable
`framework.csrf_protection` and `framework.form.csrf_protection` and install `symfony/security-csrf`. The container
refuses to compile otherwise (`CsrfProtectionPass`). The pages also need a session.

## Optional packages

| Package | What it adds | Switch |
| --- | --- | --- |
| `symfony/security-bundle` | The signed-in joiner, the role-based checker with the role hierarchy, the user identifier as actor | Needed by `web.enabled` |
| `symfony/security-csrf`, `nowo-tech/ui-kit-bundle` ^2.74.1, `nowo-tech/form-kit-bundle` ^2.25.1 | The public join pages | `web.enabled: true` (default) |
| `nowo-tech/audit-kit-bundle` | Audit entries in the action log | `audit.auditkit: true` (default); used only when the recorder service exists |
| `nowo-tech/auth-kit-bundle` | Sign in / Create account buttons (routes `nowo_auth_kit_login` / `nowo_auth_kit_register`); registration availability from `nowo_auth_kit.registration_mode` | Automatic when AuthKit is registered |
| `symfony/translation` | Translated pages and messages (10 locales) | Automatic |
| `symfony/scheduler` with `symfony/messenger` | Schedule `nowo_join_link_kit`: purge of closed links | `scheduler.enabled: true` |

A missing package for an enabled feature fails the container build with a message naming the package.

### Twig Extra

The bundle requires `twig/extra-bundle` and `twig/string-extra` (REQ-TWIG-004). Enable
`Twig\Extra\TwigExtraBundle\TwigExtraBundle` in `config/bundles.php` (Symfony Flex does it on install) in every app
that renders `@NowoJoinLinkKitBundle/...` templates, including overrides that use Extra filters.

## First provider and first link

1. Write a provider ([USAGE.md](USAGE.md#writing-a-provider)) and tag it with `#[AsJoinResourceProvider('board')]`.
2. Map who may manage links: `security.manage_roles`, your own access checker or the `access_check` event
   ([USAGE.md](USAGE.md#access-mapping)). Nobody may manage until you do.
3. Issue a link from a controller of yours with `JoinLinkOperations::issue()` and show `$issued->url` once.
4. Open the URL in a private window: it answers `303` to `/j`, which shows the preview and the Sign in button.

```bash
bin/console nowo:join-link-kit:list board 42      # the links of a resource (never a token)
bin/console nowo:join-link-kit:purge               # closed links past retention
```
