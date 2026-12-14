# Concurrency (REQ-RUNTIME-003)

## Table of contents

- [Write paths](#write-paths)
- [How an accept runs](#how-an-accept-runs)
- [Atomicity](#atomicity)
- [Acceptance states and replays](#acceptance-states-and-replays)
- [Row locks and the active-link cap](#row-locks-and-the-active-link-cap)
- [Conflict codes](#conflict-codes)
- [Rules applied](#rules-applied)
- [Host options](#host-options)
- [Tests and the Databases job](#tests-and-the-databases-job)
- [Residual risk](#residual-risk)

## Write paths

| Write path | Unit | Concurrency control | Conflict answer (console exit) |
| --- | --- | --- | --- |
| Issue | One write unit | The resource's lock row is updated first (`<prefix>join_link_resource_lock`, inserted if missing), then the open links are counted: the cap `limits.max_active_per_resource` is exact | Replayed up to `transaction.max_replays` (3), then `CONFLICT_001` (`CONFLICT_002` if the request had already committed earlier work) |
| Rotate | One write unit | The same lock row, then the old link row is locked and re-read (a revoked link answers `JOIN_003`, a deleted one `JOIN_001`); the old link is revoked (`rotated`) and the new one inserted in the same unit | As issue |
| Accept | One write unit, or two with `after_commit` | The link row is locked (`SELECT ... FOR UPDATE`), re-checked, then the unique `(link_id, joiner_ref)` and the use counter; the host `grant()` runs inside the unit by default | As issue; see below |
| Revoke | One write unit | Conditional `UPDATE ... WHERE id = ? AND revoked_at IS NULL`, which takes the same row lock; idempotent | As issue |
| Revoke by lost issuer right | One write unit of its own | The same conditional update, run at accept before the refusal is thrown, so the refusal keeps it | As issue |
| `purgeClosed()`, `purgeResource()` | Batches of 500 | Keyset by id, links and acceptances deleted together; `purgeResource()` also deletes the lock row | Lock: exit 1 on the console, run it again |
| `forgetActor()` | One write unit | Revokes the actor's open links (conditional update), deletes the actor's acceptances and nulls `issued_by` / `revoked_by`; revoked events after the commit | As issue |

Preview, `locate()`, `list()`, `browse()` and `exportActor()` write nothing and take no lock (a preview of a link whose
issuer lost the right answers revoked without writing).

## How an accept runs

1. **Checks without a lock**: the rate limits, the token syntax, the unique `token_hash` lookup and a `hash_equals`
   re-check, the provider's `preview()` (null means the resource is gone), expiry, revocation and, with
   `security.recheck_issuer`, the issuer's right (a lost right revokes the link in its own unit and answers `JOIN_003`).
2. **The write unit** (`grant_mode: in_transaction`, the default), under the link row lock:
   1. lock the link row and re-check it (revoked, expired);
   2. read the joiner's acceptance and ask the provider `isMember()`; a recorded acceptance or an existing member is
      answered as in [Acceptance states and replays](#acceptance-states-and-replays) (no use consumed);
   3. `uses >= max_uses` answers `JOIN_004` (used up);
   4. insert the acceptance `pending_grant` (when the insert adds no row, another unit recorded it: `AlreadyAccepted`,
      no use, no grant) and increment `uses`;
   5. call the provider's `grant()` (refusal: `JoinRefusedException` rolls back the whole unit, nothing is consumed);
      a result `AlreadyMember` settles the acceptance as `already_member` and gives the use back; otherwise it is
      settled `joined`;
   6. commit.
3. With `grant_mode: after_commit`, step 5 runs after the commit and a second unit settles the acceptance
   ([Atomicity](#atomicity)).
4. **After the commit**: `JoinLinkAcceptedEvent`, the audit record, the landing path of the provider.

A revoke that commits first makes every later accept answer `JOIN_003`; an accept that committed first stands. Two
joiners racing for the last use: one `Joined`, the other `JOIN_004`.

## Atomicity

- `in_transaction` (default): the use, the acceptance and the host grant commit or roll back together. The write unit
  runs on the connection of `doctrine.entity_manager`; give it the manager your provider writes with and the grant is
  exactly once. Inside a host transaction the unit runs once, as a nested level (savepoint); a failure rolls back to it.
- `after_commit` (for a membership on another connection): the claim commits first (the acceptance is inserted
  `pending_grant` and the use counted), then `grant()` runs, then a second unit settles the acceptance: `joined`, or
  `already_member` with the use given back, or, when `grant()` refuses, the pending row deleted and the use given back.
  The settle acts only on a row still `pending_grant`, so two replays never give a use back twice. A crash between the
  commit and the grant leaves the acceptance `pending_grant`; the joiner's replay finds it and calls `grant()` again
  (no new use: it is already counted), which repairs it. The grant is therefore **at-least-once** and `grant()` must
  be idempotent.

## Acceptance states and replays

Every accept works under the link row lock, by the joiner's acceptance:

| Acceptance | Member now | Result |
| --- | --- | --- |
| none | yes | `AlreadyMember` recorded once (`joined`), no use |
| none | no | cap checked (`JOIN_004` when used up), acceptance inserted `pending_grant` **before** the grant, use counted, grant, settled `joined` |
| `joined` | yes | `AlreadyAccepted`, nothing written, no grant |
| `joined`, outcome `joined` | no | refused, `JOIN_005` reason `removed`: the person joined through this link and was removed since; the link does not let them back (both grant modes) |
| `joined`, outcome `already_member` | no | a fresh join: the person was a member when they opened the link and left since; cap checked, the row reclaimed (`joined`, `pending_grant`), use counted, grant |
| `pending_grant` | yes | settled `joined`, `AlreadyAccepted`, no grant |
| `pending_grant` | no | granted again (in the unit with `in_transaction`, after the commit with `after_commit`), no new use |

The claim branches on whether the insert added a row: when another unit recorded the acceptance in between, it answers
`AlreadyAccepted` without counting a use or calling `grant()`.

## Row locks and the active-link cap

"At most N open links per resource" cannot be a count followed by an insert (two issuers would both see 19). Issue
and rotate first `UPDATE` the resource's lock row, which serialises every issue of that resource on all platforms
(including SQLite's single writer), then count the open links and insert. The lock row is tiny, created on first use,
and deleted by `purgeResource()`.

## Conflict codes

| Code | Meaning | Console exit | Web | Safe to retry |
| --- | --- | --- | --- | --- |
| `CONFLICT_001` | A lock conflict (deadlock, lock-wait timeout, serialization failure) survived the replays and nothing of the request committed | 1 | `transaction.conflict_status` (409 or 503) with `Retry-After` and `X-Conflict-Code: CONFLICT_001` | Yes, after the delay |
| `CONFLICT_002` | The same after the request had already committed earlier work (`CommitLedger`) | 1 | Same status with `X-Conflict-Code: CONFLICT_002`, no `Retry-After` | Check first: part of the request is saved |

The join page shows a "try again" message for the first and a "check before you retry" message for the second.
Retry classes (transaction-doctrine): MySQL 1213 / 1205, MariaDB 1020, PostgreSQL 40001 / 40P01 / 55P03. Unique
violations and lost connections are not conflicts: they propagate. A call to `JoinLinkOperations` from your own code
throws `Nowo\TransactionContract\ConcurrencyConflict` (with `committed` and `retryAfterSeconds()`); map it as the page
does.

## Rules applied

- Units: `nowo-tech/transaction-doctrine` `WriteUnit` (`transaction.max_replays` attempts, jitter) around
  `DoctrineTransactionRunner::forConnection()` on the bundle's connection. The unit receives Symfony's `doctrine`
  registry, so a host entity manager that a conflict closed is repaired before the next attempt; the bundle itself
  never persists, flushes, clears or resets an entity manager.
- The lost-savepoint pattern: a failure inside a nested level rolls back to the savepoint and propagates; a missing
  savepoint is never treated as success.
- With transaction-doctrine's bundle installed its `CommitLedger` is passed to the unit: an attempt that already
  committed is never replayed and the final error is `CONFLICT_002`.
- Each write is one unit; nothing remote runs inside it. The host's `grant()` must not commit, must not open its own
  transaction on the bundle's connection and must dispatch its side effects after the commit.
- Events (`JoinLinkIssuedEvent`, `JoinLinkRotatedEvent`, `JoinLinkRevokedEvent`, `JoinLinkAcceptedEvent`,
  `JoinLinkRefusedEvent`, `JoinLinksPurgedEvent`) and audit records come after the commits, never inside a unit.
- Token hashes, resource references and actor references are exact: binary NO PAD on MySQL / MariaDB and compared with
  `===` (or `hash_equals`) in PHP after every lookup (REQ-SEC-006).
- The 410 / 404 answers of a gone link are decided from the locked row inside the unit, so an expiry between the read
  and the lock is honoured.

## Host options

- **Same connection** (default): give `doctrine.entity_manager` the manager your providers write with. Their writes
  (including an entity manager `flush()` inside `grant()`) are then inside the accept transaction.
- **Another connection**: set `transaction.grant_mode: after_commit` and make `grant()` idempotent (a second call for
  the same resource and joiner changes nothing and returns `AlreadyMember`).
- `grant()` throws `JoinRefusedException` with a reason (`capacity`, `resource_closed`, `blocked`, ...) to refuse; any
  other exception rolls the unit back and propagates.
- A DDD host calls its command handler synchronously from `grant()`.

## Tests and the Databases job

`tests/Integration/Database` runs on SQLite by default and on a server with `NOWO_TEST_DATABASE_URL`
(`make test-with-db`). `ConcurrencyTest` uses **two connections**:

- two joiners racing for the last use: one joins, the other gets `JOIN_004`;
- a revoke committed while an accept is in flight: the accept answers revoked;
- a link row held by the other connection: `CONFLICT_001` and nothing committed;
- the lock row serialises two issues against the cap.

`JoinTest` and `IssueAndManageTest` cover the idempotent accept (a second accept consumes nothing and does not call
`grant()`), the refused grant rolling the whole unit back, the issuer re-check, the `after_commit` grant with
compensation, rotate against a concurrent revoke or delete, and the cap. `StoreAndRetentionTest` covers purge batches,
forget and export, exact identifiers and UTC timestamps.

The CI job **"Databases"** runs the suite on SQLite, MySQL 8.4, MySQL 9.7, MariaDB 11.4 and PostgreSQL 17
([GITHUB_CI.md](GITHUB_CI.md#jobs-of-this-repository)).

## Residual risk

- With `after_commit`, a crash between the claim and the grant leaves a use claimed (`pending_grant`) without a
  membership until the joiner retries (a replay grants again; the grant is at-least-once).
- DBAL 3 without `setNestTransactionsWithSavepoints(true)`: inside a host transaction a failure marks the whole host
  transaction rollback-only (DBAL's emulated nesting).
- A provider writing on another connection while `grant_mode` is `in_transaction` is outside the unit: a failure after
  its write and before the commit leaves its membership in place (its `grant()` is idempotent, so the retry converges).
