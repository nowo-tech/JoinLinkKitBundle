# Security

## Table of contents

- [Scope](#scope)
- [Attack surface](#attack-surface)
- [Threat model](#threat-model)
- [Mitigations](#mitigations)
  - [Tokens](#tokens)
  - [Access and who may join](#access-and-who-may-join)
  - [Join pages](#join-pages)
  - [Exact identifiers](#exact-identifiers)
- [Secrets and cryptography](#secrets-and-cryptography)
- [Logging](#logging)
- [Permissions and exposure](#permissions-and-exposure)
- [Limits, DoS and timeouts](#limits-dos-and-timeouts)
- [CSRF](#csrf)
- [Dependency and updates](#dependency-and-updates)
- [Residual risks](#residual-risks)
- [Release security checklist (12.4.1)](#release-security-checklist-1241)
- [Reporting](#reporting)

## Scope

This document covers JoinLinkKitBundle 0.1.x: the provider SPI, the link tokens and their storage, the operations, the
public join pages, the access guard, the rate limits, the console commands, the AuditKit, AuthKit and Scheduler bridges
and the contract test kit. The 0.2 manage UI and JSON API get their own section and audit. Privacy (GDPR) is in
[PRIVACY.md](PRIVACY.md); the policy for reporting vulnerabilities is in [`.github/SECURITY.md`](../.github/SECURITY.md).

A join link is a **bearer secret**: whoever holds it can see the preview and, once signed in, join. The bundle's job is
to keep that secret out of storage, logs and URLs that outlive the click, to bound what it can do (expiry, uses, role,
rate) and to make it revocable at once.

## Attack surface

| Surface | Input | Notes |
| --- | --- | --- |
| `GET /j/{token}` | A token in the path | Public; token guessing, link-unfurl bots, token leaks through logs |
| `GET /j` | The session entry | Public; shows the host's preview |
| `POST /j/accept` | A CSRF token; the session entry | Signed-in users only; the only place a membership is added |
| Console commands | Arguments, options | Operator channel (shell access) |
| Providers | Host code | Decide the preview, the roles and the grant; run inside the bundle's transaction |
| Database | `<prefix>join_link`, `<prefix>join_link_acceptance`, `<prefix>join_link_resource_lock` (DBAL, bound parameters) | Token hashes only, never a token |
| Rate limiter state | A cache pool (`cache.rate_limiter`) | Keys are salted hashes of the client IP |
| Configuration | `nowo_join_link_kit` tree, Flex recipe | Strict tree; no secrets; no `.env` setting |
| Bridges | AuditKit (audit sink), AuthKit (registration mode parameter), Scheduler | Optional |
| PHP API | `JoinLinkOperations` | Every manage call re-checks access |

## Threat model

| Threat | Control |
| --- | --- |
| Token guessing and enumeration | 256-bit tokens; the `miss` limiter per client; unknown and malformed tokens answer the same neutral 404 |
| Token read from the database or a backup | Only the SHA-256 is stored (a hash of a 256-bit random value cannot be reversed); the token is shown once, in the issue or rotate result |
| Token leaking through the URL (history, `Referer`, proxy and access logs, analytics) | `GET /j/{token}` moves the link into the session and answers `303` to the token-less `/j`; `Referrer-Policy: no-referrer`; the bundle never logs a token; docs tell hosts to exclude `/j/` from access-log and analytics collection |
| Link-unfurl bots and prefetchers | GET never mutates; accept needs a signed-in user, a POST and a CSRF token; no OpenGraph tags, so unfurls never show the resource title |
| Forced join (CSRF, `<img src>`) | POST only; the CSRF token is bound to the link id; fail closed |
| Replay after revoke, race at the last use | Row lock on the link plus conditional updates inside one write unit ([CONCURRENCY.md](CONCURRENCY.md)); a revoke that commits first wins |
| Preview data leak (members, e-mails, internals) | `JoinPreview` has no slot for them; the host chooses the fields; the contract test kit checks the rendered preview for known private texts |
| Privilege escalation through the role | `validateGrant()` at issue; the role is the link's, never taken from a request; `grant()` re-validates |
| Issuer lost the right to invite | Re-check at preview and accept (`security.recheck_issuer`); the link behaves as revoked (`issuer_lost_right`) |
| IDOR on manage (revoking another resource's link) | The link's resource is compared byte for byte with the route's resource, then `canManage` |
| Open redirect after accept or login | `landingPath()` must be a same-origin path (`/` followed by anything but `/` or `\`), else `/`; the login target is the join page's own path |
| Token planted in a victim's session | The pending entry only enables a preview; joining needs the victim's explicit POST after seeing the resource title; the entry expires (`web.pending_ttl`) |
| Clickjacking on the Join button | `X-Frame-Options: DENY` and `frame-ancestors 'none'` |
| Registration bypass | A join link never opens registration: Create account shows only when AuthKit's `registration_mode` is `always` |
| Look-alike ids (`Bob` vs `bob`, NBSP, ZWSP) | [Exact identifiers](#exact-identifiers) |
| Resource exhaustion | Rate limits, 20 open links per resource, bounded list pages, keyset paging, bounded purge batches |
| Secret in logs and errors | Redacting token value object, static messages, `#[\SensitiveParameter]`, no token, hash or URL in events or audit |

## Mitigations

### Tokens

- Format: `jl1_` followed by 43 base64url characters (32 bytes from `random_bytes()`, 256 bits). The prefix versions the
  format and lets secret scanners and log scrubbers recognise a leaked link.
- Storage: `token_hash`, the lowercase hex SHA-256 of the whole token string, in a `CHAR(64)` column with a **unique
  index**. No pepper: a hash of a 256-bit random value is not reversible, and a pepper would add key management for no
  gain. The clear token is never stored, logged, put in events, audit records, the session (it holds the hash) or a
  message.
- Lookup: syntax check first (anything else is a cheap, counted miss), then one indexed query by the hash of the
  presented string (so index timing reveals nothing about stored tokens), then a `hash_equals()` re-check in PHP.
- Display: the token exists in `IssuedJoinLink` only, once; `JoinToken` redacts itself in `__toString`, `json_encode`,
  `var_dump` and serialisation, and every API takes it as `#[\SensitiveParameter]`. Lists show the label and the last
  four characters (the hint). "Copy the link again" is a rotate.
- Expiry: every link expires (default `P7D`, bounds `PT5M` to `P90D` per resource type). Revocation is immediate.
- Dead links answer honestly: unknown or malformed `404`, expired, revoked or used up `410` with the reason. A 256-bit
  token cannot be enumerated, so the reason only reaches someone who once held a real link.

### Access and who may join

Managing links (issue, rotate, revoke, list) is **denied by default**: `security.manage_roles` is empty and the default
checker knows only roles, so a host maps ownership with its own `JoinLinkAccessCheckerInterface` or the `access_check`
event ([USAGE.md](USAGE.md#access-mapping)). Without a user, managing is denied unless the demo-only
`security.allow_unauthenticated` is set; `access_checker: allow_all` without it fails the container build.

Joining needs a signed-in user holding one of `security.access_roles` (default `ROLE_USER`) and an actor resolver that
accepts the user (a null actor refuses with `not_eligible`). A signed-out POST goes to the login page.

A host voter or listener that grants `access_check` overrides the deny-by-default for the cases it grants: map
permissions deliberately.

### Join pages

- `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow`,
  `X-Frame-Options: DENY`, `Content-Security-Policy: frame-ancestors 'none'` on every response of the three routes.
- The page takes the link from the **session**, never from the form: a forged form cannot point the accept at another
  link. The form is a FormKit form whose CSRF token id is bound to the link (`nowo_join_link_kit_accept/<linkId>`).
- Preview fields are host data rendered escaped; the optional image is a same-origin path with `referrerpolicy` off.
- The container refuses to compile with the pages on and form CSRF protection off (`CsrfProtectionPass`).

### Exact identifiers

Resource types and ids, actor references, roles, token hashes and hints are exact value objects: no trimming, no case
folding, control and format characters refused. The columns are binary NO PAD on MySQL / MariaDB (`utf8mb4_0900_bin` /
`utf8mb4_nopad_bin`), exact by default on PostgreSQL and SQLite, and every row read by resource or actor is re-compared
with `===` in PHP (REQ-SEC-006).

## Secrets and cryptography

The bundle holds no secret key. SHA-256 is used for token lookup and for the client keys of the rate limiter. The
limiter key is `SHA-256(rate_limit.ip_salt | client IP)`, IPv6 reduced to its /64; the salt defaults to
`%kernel.secret%` and the key only lives in the cache pool. An IPv4-mapped IPv6 address (`::ffff:a.b.c.d`) is keyed by
its IPv4, so a dual-stack listener does not give one client two buckets. Hosts derive the same key through
`JoinClientKeyFactoryInterface` instead of hashing IPs their own way (an unsalted or differently salted hash would split
or weaken the buckets). Randomness is `random_bytes()`. No `.env` setting.

The `miss` limiter is defence in depth, not the guessing control: it slows one client that walks many wrong tokens
and keeps that noise out of the database, but an attacker with many addresses gets many buckets. Guessing stays out of
reach because a token carries 256 bits of randomness, not because of the limiter. `PresentedToken::fromHash()` is
internal (the join pages' session entry): never build it from request data, which would skip the syntax check and the
miss limiter; use `PresentedToken::fromToken()` for anything a visitor sends.

## Logging

PSR-3 channel `join_link_kit`. Messages are static; context carries ids, counts, role, hint and outcome. Never a
token, hash, URL, preview text, e-mail or IP. A miss is logged at `info` with an 8-character prefix of the client key
and whether the token was well formed.

Other code sees the token in `GET /j/{token}` before the bundle redirects: Symfony's `RouterListener` logs the matched
request URI at `info` (channel `request`), the HTTP kernel puts the URI in the context of an uncaught exception, the web
profiler stores every request with its URI, and an error tracker (Sentry and the like) sends the URL with each event. So
the bundle registers a Monolog processor, `RedactJoinTokensProcessor`, on by default
(`security.redact_log_tokens: true`, Monolog 3): it replaces every `jl1_` + 43-character token in the message, the
context and the extra of every record with `jl1_[redacted]`, whatever the channel. Objects in the context (an exception)
are not rewritten. Turn it off only when no log leaves a trusted place. What the processor cannot reach:

- the profiler: keep it off in production (it always is in `prod`), and treat a dev profile as holding live links;
- an error tracker's own request capture: strip `/j/` URLs in its `before_send` hook, or scrub the path segment;
- web server and proxy access logs: exclude `/j/` or log the path without its last segment (see
  [USAGE.md](USAGE.md)).

## Permissions and exposure

| Action | Who |
| --- | --- |
| Open a link, see the preview | Anyone holding the token (rate limited) |
| Join | A signed-in user with `security.access_roles`, by POST with CSRF |
| Issue, rotate, revoke, list | The guard: checker, then `access_check` listeners |
| Console | Anyone with a shell (operator channel; no access check) |
| Purge a resource, forget, export an actor | Host code or the console |

No route is registered while `web.enabled` is false.

## Limits, DoS and timeouts

Rate limits per client or actor (`preview` 60 per minute, `miss` 20 per 15 minutes, `accept` 20 per hour, `issue` 30 per
hour), an open-link cap per resource, a use cap per link, list pages of at most 200, purge batches of 500. Every
request does bounded indexed queries; the heaviest write holds one row lock for one short transaction. Behind a proxy,
configure Symfony's trusted proxies, otherwise every client shares the proxy's address.

## CSRF

`POST /j/accept` is a Symfony form with CSRF protection (token bound to the link), and a missing or invalid token
answers `403` without touching the link. A host that calls `accept()` from its own controller must protect that action
itself (REQ-SEC-005); the PHP operations carry no CSRF check.

## Dependency and updates

`composer audit` runs in every CI matrix cell (Critical / High fail the build) and before each tag. Runtime
dependencies are Symfony components, Doctrine DBAL / ORM / bundle, `symfony/rate-limiter`,
`nowo-tech/transaction-contract` and `nowo-tech/transaction-doctrine`; Dependabot proposes updates weekly. Security
fixes are released as patch versions of the supported minor ([`.github/SECURITY.md`](../.github/SECURITY.md)).

## Residual risks

- **Whoever holds the link can join**, by design. Use short lifetimes and use caps, rotate or revoke when a link is
  posted somewhere it should not be, and keep roles minimal.
- **Host providers**: the bundle cannot see what a provider does. A provider that grants more than the issuer may, or
  puts personal data in the preview, defeats the model; the contract test kit checks the rules it can observe.
- **Host voters and listeners**: a host `access_check` listener that grants overrides the bundle's deny-by-default.
- **Proxy and access logs**: the token travels in the path of `GET /j/{token}` once. Exclude `/j/` from access logs,
  analytics and error trackers that record URLs; the bundle cannot do it for your proxy.
- **Console**: no access check (shell access is the control); restrict who has a shell.
- **Preview is public**: anyone with the link sees the host's preview fields, including after the issuer's membership
  ends, until the link expires or is revoked.
- **`after_commit` grants** are at-least-once ([CONCURRENCY.md](CONCURRENCY.md#atomicity)); keep `grant()` idempotent.
- **Session invalidation at sign-in** loses the pending join; the visitor opens the link again.

## Release security checklist (12.4.1)

Confirm before each 0.x tag and 1.0.0 in the release PR or tag note:

| # | Item | How |
| --- | --- | --- |
| 1 | SECURITY.md current | This file and [`.github/SECURITY.md`](../.github/SECURITY.md) (supported versions) |
| 2 | `.env` ignored | `.gitignore` covers `.env`; demos ship `.env.example` with placeholders only |
| 3 | No secrets in the repository | No credential or token in code, tests, fixtures, demos or docs (GitGuardian / `gitleaks`) |
| 4 | Safe configuration and recipe | Recipe and defaults: deny by default, expiring links, no unauthenticated access, CSRF required |
| 5 | Input / output | Token syntax before any query, exact identifiers, escaped preview, same-origin landing paths, security headers on the pages |
| 6 | Dependencies | `composer audit` clean (CI and before the tag) |
| 7 | No secrets in logs | Static messages, no token / hash / URL / IP in logs, events or audit |
| 8 | Cryptography | SHA-256 for lookup only, `random_bytes()` for tokens; no key material handled |
| 9 | Permissions and exposure | Access matrix, CSRF and header tests green; the join routes are the only public surface |
| 10 | Limits / DoS | Rate limit, cap and concurrency tests green; limits unchanged or documented |
| 11 | AI security audit (REQ-SEC-004) | Immediate audit of the slice recorded with a passing grade in `BUNDLES_SECURITY_ANALYSIS.md`, every blocking finding fixed |

## Reporting

Report vulnerabilities privately by e-mail to **hectorfranco@nowo.tech** or through GitHub Security Advisories of
`nowo-tech/JoinLinkKitBundle`. Please do not open a public issue. See [`.github/SECURITY.md`](../.github/SECURITY.md).
