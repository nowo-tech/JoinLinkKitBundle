# Join Link Kit Bundle demo (Symfony 8.1, FrankenPHP worker, MySQL 8.4)

```bash
make up       # http://localhost:8291 (127.0.0.1 only)
make users    # prints the demo users (alice, bob, carol) and the password generated for this checkout
make verify   # HTTP 200 on /
make down
```

What it shows (bundle 0.1.0 is the PHP operations plus the public join pages):

- **Boards**: the home page lists them. `alice` owns "Saturday ride", `bob` owns "Sunday ride", `carol` owns nothing. Only the
  owner of a board manages its links (`App\Join\BoardOwnerAccessChecker`).
- **Provider**: a board provider (`#[AsJoinResourceProvider('board')]`) answers the preview, the membership check and
  the grant; the link's landing path is the board page.
- **Issuing**: on the board page alice presses a button that calls `JoinLinkOperations::issue()`; the link is shown
  once.
- **Joining**: the link opens `/j/{token}`, which redirects to `/j`: the preview, then Sign in, then Join (POST with
  CSRF) for carol, who lands on the board. A revoked link answers 410.

FrankenPHP **worker mode** is the default (`FRANKENPHP_MODE=worker` in `.env`; `classic` + `docker compose up -d` to
switch). Dev stack: WebProfiler, DebugBundle, Twig Inspector, Hot Reload (dev/test only). See
[docs/DEMO-FRANKENPHP.md](../../docs/DEMO-FRANKENPHP.md).

```bash
make test       # container and Twig lint
make test-e2e   # Playwright (official image), after make up
make demo-screenshots   # refresh docs/images/demo/*.webp
make shell      # a shell in the PHP container
```
