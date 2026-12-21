# Artifact Kit Bundle demo (Symfony 8.1, FrankenPHP worker, MySQL 8.4)

```bash
make up       # http://localhost:8293 (127.0.0.1 only)
make users    # prints the demo users and the password generated for this checkout
make verify   # HTTP 200 on /
make down
```

What it shows (bundle 0.1.0: the core, the screens and the isolated content route):

- **Teams**: two scopes, `team-a` and `team-b`. Roles are fixed in `App\Artifact\Teams`: `alice` manages Team A, `bob`
  edits Team A and views Team B, `carol` views Team A, `dave` manages Team B, `root` is the instance administrator.
- **Host ports** (contract 5): `App\Artifact\DemoScopes` (scope resolver + page address), `App\Artifact\DemoAccessPolicy`
  (fails closed; on the content route it only allows `view`), `App\Artifact\DemoDirectory` (names + a Markdown renderer
  that escapes everything). The store is the kit's filesystem adapter (`var/artifacts`).
- **Publishing**: from a team's list, an HTML, SVG or Markdown file up to 1 MB; then versions, restore, rename, trash
  and restore from the trash. `root` (`ROLE_ADMIN`) blocks and unblocks from `/artifacts/admin`
  without opening the content.
- **Isolation**: the viewer frames the content in `sandbox="allow-scripts"` (scripts are on in this demo,
  `ARTIFACT_KIT_SCRIPTS=1`) from `/artifacts/r/{ticket}`, a route with no session and its own exact headers.
- **Web server** (`docker/frankenphp/Caddyfile`): the content and download paths go through an inner site with a
  60-second write limit (contract 4.6), never compressed; anything but a plain ticket address under
  `/artifacts/r/` answers 400, and `/index.php` 404.
- **Test harness** (dev only, `src/Harness/`, `config/routes/dev/harness.yaml`): host pages that frame an artifact
  with `frame-src` missing or `'self'` (the isolation must fail there, contract 9.1 test 3), a landing page a hostile
  artifact tries to reach, and what the policy saw on the content route.

FrankenPHP **worker mode** is the default (`FRANKENPHP_MODE=worker` in `.env`; `classic` + `docker compose up -d` to
switch). Dev stack: WebProfiler, DebugBundle, Twig Inspector, Hot Reload (dev/test only). See
[docs/DEMO-FRANKENPHP.md](../../docs/DEMO-FRANKENPHP.md).

```bash
make test       # container and Twig lint
make test-e2e   # Playwright in Chromium, Firefox and WebKit (official image, --workers=2), after make up
make demo-screenshots   # refresh docs/images/demo/*.webp
make shell      # a shell in the PHP container
```

The e2e suite (`e2e/tests/`) publishes the hostile pages of `e2e/fixtures/` (HTML that tries to read cookies, storage,
the page around and the application, to reach the network, open pop-ups, submit forms and navigate the top page; an SVG
with a script, `foreignObject` and external references) and checks, in each browser, that every attempt is blocked.
