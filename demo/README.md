# Join Link Kit Bundle demos

| Demo | Symfony | PHP | URL |
|---|---|---|---|
| `symfony8` | 8.1 | 8.5 | http://localhost:8291 |

```bash
make up-symfony8      # prints "Demo started at: http://localhost:8291"
make setup-symfony8   # composer install + database
make down-symfony8
```

- FrankenPHP **worker mode** by default (`FRANKENPHP_MODE=worker`: kernel kept alive, not reset between requests);
  `classic` in `.env` + recreate.
- Pages use **UiKit**'s demo layout and default theme (REQ-DEMO-014: no CSS framework, no CDN); the login is a
  **FormKit** form with the `demo` profile (REQ-DEMO-015).
- The demo shows join links end to end: a home page that lists two boards, a board page where the owner (`alice` owns
  "Saturday ride", `bob` owns "Sunday ride") creates, rotates and revokes links, and the join page the link opens
  (`/j`), where `carol` previews, signs in and joins. The password of the three users is generated per checkout and
  printed by `make -C symfony8 users`.
- The port is bound to 127.0.0.1. MySQL 8.4 runs on the private Compose network (no published port, demo credentials).
- `make demo-smoke` from the repository root boots each demo in turn and expects HTTP 200 (REQ-TEST-011).

See [DEMO-FRANKENPHP.md](../docs/DEMO-FRANKENPHP.md).
