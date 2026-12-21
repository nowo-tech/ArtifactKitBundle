# Demo with FrankenPHP (worker mode)

## Table of contents

- [Run it in development](#run-it-in-development)
- [What the demo shows](#what-the-demo-shows)
- [The web server](#the-web-server)
- [Run it in production mode](#run-it-in-production-mode)
- [Services](#services)
- [PHP version policy](#php-version-policy)
- [Worker and classic mode](#worker-and-classic-mode)
- [Development tools](#development-tools)
- [Bundle registration](#bundle-registration)
- [End-to-end tests and screenshots](#end-to-end-tests-and-screenshots)
- [Makefile targets](#makefile-targets)
- [Troubleshooting](#troubleshooting)

## Run it in development

```bash
cd demo/symfony8
make up       # http://localhost:8293 (bound to 127.0.0.1); last line: "Demo started at: http://localhost:8293"
make users    # prints the demo users and the password generated for this checkout
make verify   # HTTP 200 on /
make down
```

From the repository root: `make -C demo up-symfony8`, `make demo-smoke` (boots the demo, expects HTTP 200 on `/`,
REQ-TEST-011) and `make test-e2e` (Playwright, demo running).

## What the demo shows

A small Symfony 8.1 application on FrankenPHP worker mode and MySQL 8.4 that uses the bundle's pages and content route:

- **Teams**: two scopes, `team-a` and `team-b`, with fixed roles (`App\Artifact\Teams`): `alice` manages Team A, `bob`
  edits Team A and views Team B, `carol` views Team A, `dave` manages Team B, `root` is the instance administrator.
- **Host ports**: `App\Artifact\DemoScopes` (scope resolver and page address), `App\Artifact\DemoAccessPolicy` (fails
  closed; on the content route it only allows `view`), `App\Artifact\DemoDirectory` (names and a Markdown renderer that
  escapes everything). The store is the kit's filesystem adapter (`var/artifacts`, outside `public/`).
- **Publishing**: from a team's list, an HTML, SVG or Markdown file up to 1 MB; then versions, restore, rename, trash and
  restore from the trash. `root` (`ROLE_ADMIN`) blocks and unblocks from `/artifacts/admin` without opening the content; the
  others get 404 there.
- **Isolation**: scripts are on in this demo (`ARTIFACT_KIT_SCRIPTS=1`, the kit's default is off) so the hostile pages
  show what the sandbox stops; the content comes from `/artifacts/r/{ticket}`, outside the firewall
  (`security.yaml`: firewall `artifact_content`, `security: false`).
- **Test harness** (dev only, `src/Harness/`, `config/routes/dev/harness.yaml`): host pages that frame an artifact with
  `frame-src` missing or `'self'` (the isolation must fail there, contract 9.1 test 3), a landing page a hostile
  artifact tries to reach, and what the policy saw on the content route.
- **Users**: in-memory users. The container entrypoint writes a random `DEMO_PASSWORD`, `APP_SECRET` and
  `ARTIFACT_KIT_TICKET_KEY` into `.env` on first start (never committed); `make users` prints the password.

The shell is UiKit's demo layout with its default theme (no CSS framework, no CDN; REQ-DEMO-014); the login form uses
the FormKit `demo` profile (REQ-DEMO-015).

## The web server

`docker/frankenphp/Caddyfile` is the worked example of [INSTALLATION.md](INSTALLATION.md#web-server-write-limit):

- one FrankenPHP worker pool of 16 (`ARTIFACT_KIT_DOWNLOADS_WORKERS=16`, `ARTIFACT_KIT_DOWNLOADS_TOTAL=4`);
- the content route and the download route go from `:80` to an inner site `:8081` (not published by Compose) whose
  server has `timeouts { write 60s }` (`downloads.seconds` is 60), with `flush_interval -1`, and without `Via` /
  `Server`; the other pages are compressed, the content never is;
- everything under `/artifacts/r/` (compared decoded, so `/artifacts/%72/` too) that is not a plain ticket address answers
  400: no `%2f`, `%5c` or `..` reaches a file of the public folder;
- `/index.php` and `/index.php/...` answer 404: that way would skip the write limit.

Run the check against it: `docker compose exec php bin/console nowo:artifact-kit:check-isolation --url=http://localhost`.

## Run it in production mode

The image is the same; the environment decides:

1. Copy `.env.example` to `.env` and set `APP_ENV=prod`, `APP_DEBUG=0`, `FRANKENPHP_MODE=worker`, a real
   `DATABASE_URL` and a ticket key from your secret store; turn `ARTIFACT_KIT_SCRIPTS` off unless your owner decided
   otherwise.
2. Install without dev packages and warm the cache:

   ```bash
   docker compose run --rm --no-deps --entrypoint composer php install --no-dev --optimize-autoloader --no-interaction
   docker compose run --rm --no-deps --entrypoint php php bin/console cache:warmup --env=prod
   ```

3. Start it: `docker compose up -d`. Hot Reload, Twig Inspector, the Web Profiler and the Debug bundle are registered
   for `dev` / `test` only; the test harness routes are dev-only.
4. Put the server behind your TLS proxy and run `check-isolation` through it.

## Services

| Service | Image | Notes |
| --- | --- | --- |
| `php` | `dunglas/frankenphp:1-php8.5-alpine` | Symfony 8.1; the bundle mounted from the repository root through a Composer path repository |
| `db` | `mysql:8.4` (no host port, REQ-DEMO-006) | Demo credentials on the private Compose network (nothing secret in the repository) |

## PHP version policy

Symfony 8 demos run on the **newest PHP minor published in the official FrankenPHP images** that the demo's
`require.php` allows: today PHP **8.5**. The demo pins Symfony `8.1.*` (`extra.symfony.require`, REQ-DEMO-012). When
FrankenPHP ships a newer PHP and the constraint allows it, the image moves in a follow-up change (REQ-DEMO-010).

## Worker and classic mode

`FRANKENPHP_MODE` lives in `.env` (template `.env.example`, default `worker`) and Compose passes it to the container.

- `worker` (default): `docker/frankenphp/Caddyfile`. The kernel boots once and is kept alive between requests,
  **without a kernel reset**: the setting the bundle is built and tested for
  ([FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md)).
- `classic`: `docker/frankenphp/Caddyfile.dev` (one process per request), with the same content paths and limits.

Switch by editing `.env` and recreating the container (`docker compose up -d`); a plain `restart` does not reload the
environment.

## Development tools

| Tool | Package (`require-dev`) | Registered for |
| --- | --- | --- |
| Web Profiler (toolbar, `/_profiler`) | `symfony/web-profiler-bundle` | `dev`, `test` |
| Debug (`dump()` server) | `symfony/debug-bundle` | `dev` |
| Nowo Twig Inspector | `nowo-tech/twig-inspector-bundle` | `dev`, `test` |
| Nowo Hot Reload | `nowo-tech/hot-reload-bundle` | `dev`, `test` |

The kit itself keeps the profiler away from the content route and its policy on the viewer page; the demo adds nothing for
that. It has one dev-only listener, `src/Dev/ViewerToolbarSubscriber.php`, that shows no toolbar on the viewer page: Twig
Inspector's filter in the toolbar is a text field, and with a text field on the page the frame stays inert (contract
4.4). An application whose toolbar has no text field does not need it.

## Bundle registration

```php
// demo/symfony8/config/bundles.php
Nowo\ArtifactKitBundle\NowoArtifactKitBundle::class => ['all' => true],
```

`config/packages/nowo_artifact_kit.yaml` sets the filesystem store and the 1 MB / 60 s limits; the routes are imported
with `resource: .` and `type: nowo_artifact_kit`; `^/artifacts/r/` has its own firewall without security.

## End-to-end tests and screenshots

`demo/symfony8/e2e/` holds the Playwright suite (official Playwright image, Chromium, Firefox and WebKit). Its
`fixtures/` are the hostile pages of contract 9.1: HTML that tries to read cookies, storage, the page around and the
application, to reach the network, open pop-ups, submit forms and navigate the top page; an SVG with a script,
`foreignObject` and external references. `make test-e2e` runs it with the demo up; `make demo-screenshots` refreshes
`docs/images/demo/*.webp`.

## Makefile targets

`make -C demo/symfony8 help` lists them: `up`, `down`, `restart`, `build`, `install`, `setup`, `db-schema`, `shell`,
`logs`, `cache-clear`, `update-bundle`, `test`, `verify` (HTTP 200 on `/`), `users`, `release-check`,
`demo-screenshots`.

## Troubleshooting

- `Demo not ready (HTTP 000)` right after `make up`: the first `composer install` runs inside the container; wait and
  run `make up` again.
- The frame shows "Open this artifact from its page": the browser did not send `Sec-Fetch-Dest` (an old browser or a
  proxy that drops it); with plain HTTP on another host than `localhost`, set
  `ARTIFACT_KIT_REQUIRE_FETCH_METADATA=false` and recreate the container.
- The content answers 500: something started a session on the content route or replaced its answer (see the log). A log
  warning that another listener dropped or changed the kit's policy names a mistake of the application; the kit repaired it.
- Changes not visible in worker mode: `watch` restarts the workers on file changes; if a change is still not picked up,
  switch to `FRANKENPHP_MODE=classic` and recreate the container.
