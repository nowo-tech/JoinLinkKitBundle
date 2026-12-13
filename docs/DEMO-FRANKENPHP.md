# Demo with FrankenPHP (worker mode)

## Table of contents

- [Run it in development](#run-it-in-development)
- [What the demo shows](#what-the-demo-shows)
- [Run it in production mode](#run-it-in-production-mode)
- [Services](#services)
- [PHP version policy](#php-version-policy)
- [Worker and classic mode](#worker-and-classic-mode)
- [Development tools](#development-tools)
- [Bundle registration](#bundle-registration)
- [Makefile targets](#makefile-targets)
- [Timeouts](#timeouts)
- [Troubleshooting](#troubleshooting)

## Run it in development

```bash
cd demo/symfony8
make up       # http://localhost:8291 (bound to 127.0.0.1); last line: "Demo started at: http://localhost:8291"
make users    # prints the demo users (alice, bob, carol) and the password generated for this checkout
make verify   # HTTP 200 on /
make down
```

From the repository root: `make -C demo up-symfony8`, `make demo-smoke` (boots the demo, expects HTTP 200 on `/`,
REQ-TEST-011) and `make test-e2e` (Playwright, demo running).

## What the demo shows

A small Symfony 8.1 application on FrankenPHP worker mode and MySQL 8.4 that uses the bundle through the provider API
and the public join pages:

- **Boards**: the home page lists them. `alice` owns "Saturday ride", `bob` owns "Sunday ride", `carol` owns nothing. Only the
  owner of a board manages its links (`App\Join\BoardOwnerAccessChecker`). A board
  provider (`#[AsJoinResourceProvider('board')]`) answers the preview, the membership check and the grant.
- **Issuing**: on the board page alice presses a button that calls `JoinLinkOperations::issue()` and shows the link
  once.
- **Joining**: the link opens `/j` (via `/j/{token}`): the preview, then Sign in, then Join for carol, who lands on the
  board. Rotate and revoke work from the same page.
- **Users**: in-memory users `alice`, `bob` and `carol`. The container entrypoint writes a random `DEMO_PASSWORD` into
  `.env` on first start (never committed); `make users` prints it. The two boards are created by `app:demo:boards`.

The shell is UiKit's demo layout with its default theme (no CSS framework, no CDN; REQ-DEMO-014); the login form uses
the FormKit `demo` profile (REQ-DEMO-015).

## Run it in production mode

The image is the same; the environment decides:

1. Copy `.env.example` to `.env` and set `APP_ENV=prod`, `APP_DEBUG=0`, `FRANKENPHP_MODE=worker` and a real
   `DATABASE_URL`.
2. Install without dev packages and warm the cache:

   ```bash
   docker compose run --rm --no-deps --entrypoint composer php install --no-dev --optimize-autoloader --no-interaction
   docker compose run --rm --no-deps --entrypoint php php bin/console cache:warmup --env=prod
   ```

3. Start it: `docker compose up -d`. The entrypoint keeps `docker/frankenphp/Caddyfile` (worker mode). Hot Reload, Twig
   Inspector, the Web Profiler and the Debug bundle are registered for `dev` / `test` only.
4. Put the server behind your TLS proxy, or set `SERVER_NAME` to your domain so Caddy obtains a certificate.

## Services

| Service | Image | Notes |
| --- | --- | --- |
| `php` | `dunglas/frankenphp:1-php8.5-alpine` | Symfony 8.1; the bundle mounted from the repository root through a Composer path repository; public DNS servers pinned for Composer |
| `db` | `mysql:8.4` (no host port, REQ-DEMO-006) | Demo credentials on the private Compose network (nothing secret in the repository) |

## PHP version policy

Symfony 8 demos run on the **newest PHP minor published in the official FrankenPHP images** that the demo's
`require.php` (`>=8.4,<8.7`) allows: today PHP **8.5**. The demo pins Symfony `8.1.*` (`extra.symfony.require`,
REQ-DEMO-012). When FrankenPHP ships a newer PHP and the constraint allows it, the image moves in a follow-up change
(REQ-DEMO-010).

## Worker and classic mode

`FRANKENPHP_MODE` lives in `.env` (template `.env.example`, default `worker`) and Compose passes it to the container;
it is not baked into the image.

- `worker` (default): `docker/frankenphp/Caddyfile`, `php_server { hot_reload; worker { file /app/public/index.php;
  watch } }`. The kernel boots once and is kept alive between requests, **without a kernel reset**: the setting the
  bundle is built and tested for ([FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md)).
- `classic`: the entrypoint uses `docker/frankenphp/Caddyfile.dev` (plain `php_server { hot_reload }`, one process per
  request).

Switch by editing `.env` and recreating the container (`docker compose up -d`); a plain `restart` does not reload the
environment and no rebuild is needed. `APP_SECRET` is generated into `.env` by the entrypoint on the first start.

## Development tools

| Tool | Package (`require-dev`) | Registered for |
| --- | --- | --- |
| Web Profiler (toolbar, `/_profiler`) | `symfony/web-profiler-bundle` | `dev`, `test` |
| Debug (`dump()` server) | `symfony/debug-bundle` | `dev` |
| Nowo Twig Inspector | `nowo-tech/twig-inspector-bundle` | `dev`, `test` |
| Nowo Hot Reload (`config/packages/dev/nowo_hot_reload.yaml`) | `nowo-tech/hot-reload-bundle` | `dev`, `test` |

`config/packages/dev/twig.yaml` turns the Twig cache off and `docker/php-dev.ini` sets `opcache.revalidate_freq=0`, so
changes show on refresh.

## Bundle registration

```php
// demo/symfony8/config/bundles.php
Nowo\JoinLinkKitBundle\NowoJoinLinkKitBundle::class => ['all' => true],
```

`config/packages/nowo_join_link_kit.yaml` keeps the bundle defaults and maps who may manage links of a board; the routes
are imported with `resource: . type: nowo_join_link_kit` and `/j` is public in `access_control`.

## Makefile targets

`make -C demo/symfony8 help` lists them: `up`, `down`, `shell`, `users`, `verify` (HTTP 200 on `/`), `test-e2e`,
plus the house targets (`restart`, `build`, `install`, `setup`, `logs`, `update-bundle`, `update-deps`, `test`).

## Timeouts

The bundle makes no outbound HTTP call and runs no subprocess. A join runs one short write unit; keep the host's
`grant()` below PHP `max_execution_time`, itself below Caddy's `servers.timeouts.write`
([CONFIGURATION.md](CONFIGURATION.md#timeouts)).
The purge belongs on the console or Scheduler, where no web timeout applies.

## Troubleshooting

- `Demo not ready (HTTP 000)` right after `make up`: the first `composer install` runs inside the container; wait and
  run `make up` again.
- Composer DNS errors on WSL: the Compose file pins public DNS servers for the `php` service.
- `/j/{token}` answers 404 right after issuing: copy the whole link, including the `jl1_` prefix.
- Changes not visible in worker mode: `watch` restarts the workers on file changes; if a change is still not picked
  up, switch to `FRANKENPHP_MODE=classic` and recreate the container.
- No toolbar: check `APP_ENV=dev` and `APP_DEBUG=1` in `.env`, then recreate the container.
