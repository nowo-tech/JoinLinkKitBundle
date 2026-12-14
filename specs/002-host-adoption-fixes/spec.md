# Feature Specification: host adoption fixes (0.1.1)

**Feature Branch**: `fix/0.1.1-host-adoption`
**Created**: 2026-12-14
**Status**: Implemented for 0.1.1 (patch, no BC break)
**Input**: Findings of the first host application that adopted 0.1.0. Baseline: [`../001-baseline/spec.md`](../001-baseline/spec.md).

## Summary

Four gaps found while a host app adopted 0.1.0: AuthKit's sign-in and sign-up buttons never appeared on `/j`, the Flex
install created no configuration or routes file, a date-only start showed `00:00`, and hosts calling the operations
from their own controllers had to hash client IPs their own way. Scope is kept to these four; nothing else changes.

## User scenarios

### US-01 — AuthKit buttons whatever the bundle order (Priority: P1)

- **Given** AuthKit registered before or after this bundle in `config/bundles.php` and `web.login_route` /
  `web.register_route` left null, **when** a visitor opens `/j`, **then** Sign in (and Create account when AuthKit's
  registration mode is `always`) point to AuthKit's routes, named as its default profile names them.
- **Given** a configured `web.login_route` or `web.register_route`, **then** it wins over AuthKit's.
- **Given** AuthKit detected but its routes not imported, **then** `/j` answers `200` without the buttons, the accept
  answers `401` and a warning is logged (no `500`).
- Root cause: 0.1.0 decided it in the extension's `load()`, where the container does not expose the other bundles'
  extensions, so AuthKit was never seen. 0.1.1 decides it in `ResourceProviderPass`, once every extension is loaded.

### US-02 — Flex recipe (Priority: P2)

- **Given** the recipe in `.symfony/recipe/nowo-tech/join-link-kit-bundle/0.1/`, **then** its manifest registers the
  bundle and copies `config/`, its configuration passes the strict tree and its routes import is served by the bundle
  loader (`FlexRecipeTest`).
- The recipe is not on a Flex endpoint yet, so `composer require` runs Flex's auto-generated recipe (bundle only).
  [`docs/RECIPE.md`](../../docs/RECIPE.md) documents the manual copy and the recipes-contrib submission (an owner step).

### US-03 — Date-only start (Priority: P2)

- **Given** a `JoinPreview` with `startsAtDateOnly: true`, **when** `/j` renders, **then** the start shows the localized
  day only (no `00:00`, no zone): the `Y-m-d` of `startsAt` as given, never shifted into `timezone`,
  `<time datetime="Y-m-d">`. A locale ICU refuses falls back to the plain format.
- **Given** any date of the page, **then** it is localized in the request locale with ext-intl (`IntlDateFormatter`
  medium date, short time), `Y-m-d` / `Y-m-d H:i` without ext-intl. The new argument is last and optional (default
  false): no BC break.

### US-04 — Public client key helper (Priority: P2)

- **Given** a host controller, **when** it autowires `JoinClientKeyFactoryInterface`, **then** `fromRequest()` /
  `fromIp()` return the same `ClientKey` the pages use, so both share the limiter buckets. `ClientKeyFactory` stays the
  internal implementation.

## Functional requirements

| ID | Requirement |
| --- | --- |
| FR-AUTH-001 (amended) | AuthKit's sign-in / sign-up routes are resolved at compile time (extension or `nowo_auth_kit.registration_mode`, route names from `nowo_auth_kit.profiles`), independent of bundle order; configured routes win. |
| FR-RECIPE-001 | The recipe stays valid against the configuration tree and the route loader (REQ-RECIPE-001). |
| FR-WEB-002 | Page dates go through `|nowo_join_link_date`: request locale, preview zone, date-only starts without time. |
| FR-RATE-002 | `JoinClientKeyFactoryInterface` (autowirable alias of `ClientKeyFactory`) exposes the pages' client key. |

## Success criteria

- PHPUnit 100 % statements and elements of `src/`, including both bundle orders with a stand-in AuthKit bundle and the
  date filter with and without ext-intl.
- PHPStan, Deptrac, CS, Rector, igor and the translation check clean; CI green.
