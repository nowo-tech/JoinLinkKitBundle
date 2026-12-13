# PSR compliance

Package: `nowo-tech/join-link-kit-bundle` (`symfony-bundle`)

| PSR | Status | Notes |
| --- | --- | --- |
| PSR-1 / PER Coding Style (PSR-12 successor) | **Adopted** | PHP-CS-Fixer (`@PER-CS` + `@PER-CS:risky`, `@Symfony`), `make cs-check` in CI |
| PSR-4 Autoloading | **Adopted** | `Nowo\JoinLinkKitBundle\` maps to `src/`, `Nowo\JoinLinkKitBundle\Tests\` to `tests/` |
| PSR-3 Logger | **Adopted** | Channel `join_link_kit`; static messages with structured context (link id, resource reference, role, hint, outcome); never a token, hash, URL or IP; default audit sink |
| PSR-14 Event dispatcher | **Adopted** | Domain events are plain classes dispatched after the commit (value objects and ids only); the access check is a named Symfony event |
| PSR-20 Clock | **Adopted** | Link timestamps, expiry checks, the pending-join TTL and the purge cut-off read an injected clock (`MockClock` in tests) |
| PSR-11 Container | **Adopted** | The provider registry receives a service locator (`Psr\Container\ContainerInterface`); no service pulls the container |
| PSR-6 / PSR-16 Cache | **Indirect** | The rate limiter state lives in a Symfony cache pool (`cache.rate_limiter`, `symfony/rate-limiter`); the bundle has no cache of its own ([FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md)) |
| PSR-7 / PSR-15 / PSR-17 / PSR-18 | **N/A** | The join pages use Symfony's HttpFoundation controller model; no PSR-7 bridge, no middleware, no outbound call |
