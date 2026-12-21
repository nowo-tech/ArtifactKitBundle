# Artifact Kit Bundle demos

| Demo | Symfony | PHP | URL |
|---|---|---|---|
| `symfony8` | 8.1 | 8.5 | http://localhost:8293 |

```bash
make up-symfony8      # prints "Demo started at: http://localhost:8293"
make setup-symfony8   # composer install + database
make down-symfony8
```

- FrankenPHP **worker mode** by default (`FRANKENPHP_MODE=worker`: kernel kept alive, not reset between requests);
  `classic` in `.env` + recreate.
- Pages use **UiKit**'s demo layout and default theme (REQ-DEMO-014: no CSS framework, no CDN); the login is a
  **FormKit** form with the `demo` profile (REQ-DEMO-015); the kit's own pages (list, viewer, publish, rename, trash,
  administrators' list) use the same layout.
- Two teams (the kit's scopes) and five people: `alice` (manager, Team A), `bob` (editor, Team A; viewer, Team B),
  `carol` (viewer, Team A), `dave` (manager, Team B) and `root` (instance administrator: blocks without opening). The
  password is generated per checkout and printed by `make -C symfony8 users`; the ticket key is made at first start
  by `bin/console nowo:artifact-kit:generate-key` and kept in `.env` only.
- The content route `/artifacts/r/{ticket}` is outside the firewall's session and goes through an inner Caddy site
  with a 60-second write limit (`downloads.seconds`, contract 4.6); anything but a plain ticket
  address under it answers 400, and `/index.php` 404.
- The port is bound to 127.0.0.1. MySQL 8.4 runs on the private Compose network (no published port, demo credentials).
- `make demo-smoke` from the repository root boots each demo in turn and expects HTTP 200 (REQ-TEST-011);
  `make test-e2e` runs the Playwright isolation suite in Chromium, Firefox and WebKit (`--workers=2`).

See [DEMO-FRANKENPHP.md](../docs/DEMO-FRANKENPHP.md).
