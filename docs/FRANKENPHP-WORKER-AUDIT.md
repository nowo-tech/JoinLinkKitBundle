# FrankenPHP worker audit (`resetKernel = false`)

## Table of contents

- [Scope](#scope)
- [Findings](#findings)
- [No memo](#no-memo)
- [Worker test](#worker-test)
- [Static analysis](#static-analysis)
- [Host rules](#host-rules)

Audited revision: 0.1.0 (pre-release, `[Unreleased]`).

## Scope

FrankenPHP worker mode with the kernel booted once, kept alive and **not reset** between requests (kernel reset false:
the `services_resetter` is not relied on). Every bundle service must give the same answer to the next request, the next
visitor and the next user. The precondition is the kernel kept alive; `FRANKENPHP_RESET_KERNEL=false` (or an equivalent
runtime option) is only how a host gets there.

## Findings

| Area | Finding | Status |
| --- | --- | --- |
| Services | `final readonly` services hold configuration only (settings, table names, caps, role lists, the provider locator, the limiter factories) | Ok |
| Per-call state | Tokens, hashes, previews, snapshots, outcomes and client keys are created per call and live in local variables or return values | Ok |
| Token | `JoinToken` only exists in the issue / rotate result and the presented token of one call; nothing keeps it on a service | Ok |
| Pending join | Read from and written to the request's own session on every call (`PendingJoinStore`); the store holds a clock and a TTL | Ok |
| User and actor | Read from the token storage on every call (`JoinPageController`, `SecurityActorResolver`, `JoinLinkGuard`) | Ok |
| Client key | Derived from the request on every call (`ClientKeyFactory` holds only the salt) | Ok |
| Rate limiters | The factories are configuration; limiter instances are created per call and their state lives in the cache pool | Ok |
| Access events | `JoinLinkAccessCheckEvent` holds its grant / deny flag on the per-decision event object | Ok |
| Write units | One unit per write; nothing survives the closure; a closed host entity manager is repaired by the unit's `doctrine` registry | Ok |
| Entity managers | Never persisted, flushed, cleared or reset by the bundle (DBAL only) | Ok |
| Twig | The extension reads the current request (session, locale) on every call; it keeps only whether ext-intl is loaded | Ok |
| Providers | Host code: the contract test kit checks the rules it can observe; a provider must be stateless | Host |
| `exit` / `die` | None in `src/` | Ok |

## No memo

The bundle keeps no cache, memo, static property or `kernel.reset` hook: nothing accumulates between requests, so
nothing needs a reset.

## Worker test

`tests/Integration/Worker/WorkerModeTest::oneKernelServesManyRequestsWithoutLeaks`:

| Item | Value |
| --- | --- |
| Kernel | One booted kernel, never rebooted or reset (two browsers sharing it, `disableReboot()`) |
| Iterations | 300 (warm-up 60) |
| Mix | Issue a link for one of two boards, a visitor opens it (`303`) and previews it; a second, signed-in client previews and, every tenth iteration, sees the Join form or the Open link; revoke; purge of a resource every 50 iterations |
| Assertions | Each client sees only its own pending join (the signed-in client gets `404` on `/j` without opening a link); each preview shows the right board; the form or Open link is present when expected |
| Memory | `memory_get_usage()` growth after the warm-up below 2 MiB |

It runs in `make test` and in CI.

## Static analysis

- PHPStan level max with the `nowo-tech/phpstan-frankenphp` classic and worker rulesets (`make phpstan`, CI job
  "PHPStan").
- Igor (`composer igor`, `make igor`): the writes that Igor sees carry an `@igor-ignore` with their reason: the closures
  handed to the write runner (called inside one unit, nothing kept), the grant / deny flags of the per-decision access
  event (not a shared service) and the session entry removals of `PendingJoinStore` (the request's own session).

## Host rules

- Providers are services of your application: keep them stateless, and do not cache a preview or a membership in a
  property between calls.
- If your application bypasses the services resetter, clearing your own entity managers between requests stays your
  job; JoinLinkKit never touches them.
- Keep `grant()` short and free of remote calls: it runs inside a request, holding a row lock.
- Run purges from the console or Scheduler, not from a worker request.
