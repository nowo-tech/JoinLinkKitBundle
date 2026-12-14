# Privacy (GDPR)

## Table of contents

- [Role of the bundle](#role-of-the-bundle)
- [What JoinLinkKit stores](#what-joinlinkkit-stores)
- [What the preview shows](#what-the-preview-shows)
- [Retention and purge](#retention-and-purge)
- [Errors, logs and audit](#errors-logs-and-audit)
- [Erasure and export](#erasure-and-export)
- [Host checklist](#host-checklist)

## Role of the bundle

JoinLinkKit processes personal data only on behalf of the host application (as part of its processing): who issued,
revoked and accepted a join link. It holds pseudonymous references and timestamps, no names, e-mail addresses or IP
addresses of its own. The host's membership data stays in the host, written by the host's provider. JoinLinkKit sends
nothing anywhere and makes no outbound call.

## What JoinLinkKit stores

| Data | Where | Personal? | Retention |
| --- | --- | --- | --- |
| Link: resource reference, role, label, token **hash**, last four characters of the token, expiry, use counters | `<prefix>join_link` | The label is free text chosen by the issuer: keep it free of personal data | Until `retention.closed_days` (30) after the link expired or was revoked, or until `purgeResource()` |
| Issuer and revoker references, timestamps | `<prefix>join_link.issued_by`, `revoked_by`, `issued_at`, `revoked_at` | Yes: an actor reference (by default the user identifier, which may be an e-mail address) | With the link; nulled by `actor:forget` |
| Acceptances: link, joiner reference, outcome, state, time | `<prefix>join_link_acceptance` | Yes: a joiner reference | With the link (deleted with it); deleted by `actor:forget` |
| Resource lock rows | `<prefix>join_link_resource_lock` | No (type, id, counter) | Deleted by `purgeResource()` |
| Pending join | The session (`nowo_join_link_kit.pending`): the token hash, the link id and a time | Not personal | Cleared on accept or when it expires (`web.pending_ttl`, 1 h) or with the session |
| Rate limiter state | The configured cache pool | Keys are salted SHA-256 hashes of the client IP (IPv6 per /64), not reversible without the salt | The limiter window (minutes to one hour) |

**Never stored**: the token itself, IP addresses, user agents, e-mail addresses or names. No token, hash, URL or IP in
any log, event or audit record.

If your actor references are e-mail addresses (a Symfony user identifier often is), they are personal data in these
tables; prefer an opaque user id with a custom `JoinActorResolverInterface` when that matters to you.

## What the preview shows

The preview is chosen by your provider and shown to **anyone holding the link**, signed in or not, until the link
expires or is revoked. The `JoinPreview` type has no slot for members, counts, e-mails or ids. Avoid personal data in
the title, subtitle and extras (an organiser's full name, a home address) unless that is a deliberate, documented choice
of your application. The page carries no OpenGraph tags, so chat apps that unfurl links never see the resource.

## Retention and purge

- `retention.closed_days` (default 30, 0 to 3650): how long an **expired or revoked** link and its acceptances stay.
  Links that are still valid (including all-uses-taken links, until they expire) are not purged.
- `nowo:join-link-kit:purge` deletes closed links past retention with their acceptances, in batches of 500. Schedule it
  with cron, or enable `scheduler.enabled` (a daily `nowo_join_link_kit` schedule, consumed with
  `messenger:consume scheduler_nowo_join_link_kit`). There is no opportunistic purge on issue: the command or the
  schedule is the only trigger.
- `nowo:join-link-kit:purge --resource-type=board --resource-id=42` or `JoinLinkOperations::purgeResource()` deletes
  every link of a resource at once (call it when you delete the resource).

## Errors, logs and audit

- Exception messages are static translation keys; they carry no token, hash, resource id or user reference.
- Log records, events and audit entries carry link ids, resource references, role, hint (last four characters),
  outcome and error code. They are written to the PSR-3 channel `join_link_kit` or AuditKit's action log; their
  retention is the sink's (your log retention, or AuditKit's).
- Unknown-token misses are logged at `info` with an 8-character prefix of the hashed client key, never the IP.

## Erasure and export

- `bin/console nowo:join-link-kit:actor:forget <ref>` first revokes every open link the actor issued (reason
  `issuer_lost_right`: a forgotten issuer can no longer vouch for them), then deletes the actor's acceptances and sets
  `issued_by` and `revoked_by` to null on the links they touched, in one write unit. The links themselves (and their
  use counters) stay until they are purged. The command prints the number of rows changed. With
  `security.recheck_issuer` on (the default) a link without an issuer fails closed.
- `bin/console nowo:join-link-kit:actor:forget <ref> --export` prints, as JSON, the actor's acceptances (link id,
  outcome, time) and the links they issued (id, resource, role, time) for an access request. It changes nothing.
- `JoinLinkOperations::forgetActor()` and `exportActor()` do the same from PHP, for your erasure procedure.
- The membership itself is yours: removing the person from the resource is the host's job. Erasing an acceptance does
  not remove the membership, and the use it consumed is not given back.

## Host checklist

- Provider previews free of personal data (or documented as a choice).
- Link labels free of personal data; tell issuers.
- `purge` scheduled (cron or Scheduler); `retention.closed_days` set to your policy.
- `actor:forget` part of your erasure procedure, with your own membership removal.
- Actor references: decide whether e-mail addresses may be used as references.
- Audit sink retention and access defined.
- `/j/` excluded from access logs, analytics and error trackers that record URLs.
