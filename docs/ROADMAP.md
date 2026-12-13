# Roadmap

## Table of contents

- [Slices](#slices)
- [0.2.0: manage UI, JSON API and QR](#020-manage-ui-json-api-and-qr)
- [Later](#later)
- [Road to 1.0.0](#road-to-100)

The bundle is built slice by slice from [CONTRACT.md](CONTRACT.md) (section 18). Each slice is one or more pull
requests with tests, docs and a green CI; every 0.x tag waits for its immediate security audit (bearer secrets and a
grant path).

## Slices

| Slice | Version | Content | Status |
| --- | --- | --- | --- |
| S0 scaffold | `main`, no tag | Composer, Docker (MySQL 8.4 and 9.7, MariaDB 11.4, PostgreSQL 17), Makefile + `release-check`, CI, PHPStan, Igor, Rector, CS, Deptrac, coverage gate, Spec Kit baseline, docs set, Flex recipe, strict config tree | Done (with 0.1.0) |
| A: core + operations + pages | **0.1.0** | Provider SPI, tokens (`jl1_`, SHA-256 only), `JoinLinkOperations` (issue, rotate, revoke, list, browse, locate, preview, accept, purgeResource, purgeClosed, forgetActor, exportActor), public join pages (`/j`), write units with replays and conflict codes, rate limits, access guard and event, audit with the AuditKit bridge, AuthKit coexistence, purge command and Scheduler bridge, `list` / `purge` / `actor:forget` commands, contract test kit, host banner Twig function, 10 locales, demo with two users and one board resource | Built, waiting for the immediate audit |
| B: manage UI + API | 0.2.0 | Below | Not started |
| Later | 0.3+ | Below | Not started |

## 0.2.0: manage UI, JSON API and QR

- **Manage UI** (opt-in, UiKit scaffolds and FormKit forms): a list per resource (label, hint, role, uses, expiry,
  status; Rotate and Revoke through confirm dialogs), an issue dialog (expiry preset, use cap, role, label) and a result
  view that shows the URL once with a copy button, mounted per resource type by configuration; a Twig component the
  host can embed in its own resource page.
- **JSON API v1** under `<prefix>/join-link/v1` (default prefix `/api`) with a shipped OpenAPI document: issue, list,
  rotate, revoke, preview and accept; `application/problem+json` errors with the stable codes; the token travels in the
  JSON body, never the path; CSRF for session-cookie authentication. Hosts with their own API keep calling
  `JoinLinkOperations` and leave the bundle API off.
- **QR codes** of a freshly issued link through an optional QrCodeBundle bridge (not cached or stored).
- Playwright e2e per access profile and WebP screenshots; immediate security audit (permissions, CSRF, API).

## Later

- **Approval-required links** ("request to join", the owner approves) only if a consumer asks for them: a pending
  state, notifications and a second UI.
- A per-link landing override; an MCP tool to issue a link if the owner asks.

## Road to 1.0.0

1.0.0 is tagged after the first consumers (a DDD application and a standard application) run on 0.1 / 0.2,
`bundle-req-audit` reaches 100 % of the applicable REQs and the REQ-SEC-004 audit passes. Owner decisions are recorded
in [CONTRACT.md](CONTRACT.md#23-answers-2026-12-13); the accepted 0.1.0 deviations in
[CONTRACT.md](CONTRACT.md#24-010-deviations-from-this-contract).
