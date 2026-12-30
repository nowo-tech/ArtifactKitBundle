# Installation

## Table of contents

- [Require the package](#require-the-package)
- [Register the bundle](#register-the-bundle)
- [Flex recipe](#flex-recipe)
- [Environment variables](#environment-variables)
- [Supported databases](#supported-databases)
- [Create the tables](#create-the-tables)
- [Implement the ports](#implement-the-ports)
- [Choose a content store](#choose-a-content-store)
- [Routes, firewall and access control](#routes-firewall-and-access-control)
- [Keep the content path out of logs and the service worker](#keep-the-content-path-out-of-logs-and-the-service-worker)
- [Web server write limit](#web-server-write-limit)
  - [Caddy](#caddy)
  - [Path tricks under the content path](#path-tricks-under-the-content-path)
- [Check the isolation](#check-the-isolation)
- [Daily maintenance](#daily-maintenance)
- [Deployment notes from the first host](#deployment-notes-from-the-first-host)
- [Production checklist](#production-checklist)

## Require the package

```bash
composer require nowo-tech/artifact-kit-bundle
# installed with it: UiKit, FormKit, transaction-contract, transaction-doctrine, SecurityBundle, Form, Twig,
# RateLimiter, Uid, Validator, twig/extra-bundle and twig/string-extra
# optional
composer require nowo-tech/storage-kit-bundle    # content store adapter (store.adapter: storage_kit), ^2.2.3
composer require symfony/monolog-bundle          # ticket addresses redacted from every log record
composer require symfony/translation             # translated pages and warning (10 locales)
```

The PHP extensions `sodium` (tickets), `xmlreader` and `libxml` (SVG checks), `json` and `mbstring` are required.

## Register the bundle

Flex does it for you. Without Flex, add the bundle to `config/bundles.php` after DoctrineBundle, SecurityBundle,
TwigBundle, UiKit and FormKit:

```php
return [
    // ...
    Nowo\UiKitBundle\NowoUiKitBundle::class             => ['all' => true],
    Nowo\FormKitBundle\NowoFormKitBundle::class         => ['all' => true],
    Nowo\ArtifactKitBundle\NowoArtifactKitBundle::class => ['all' => true],
];
```

The bundle prepends: a read-only Doctrine mapping of its tables (named `NowoArtifactKitBundle`, XML by default) on the
entity manager of `doctrine.entity_manager` (the default one when unset); the Twig namespace `@NowoArtifactKitBundle`
(your `templates/bundles/NowoArtifactKitBundle/` first); the FormKit profile `artifact_kit` (unless you declare one with
that name); and the asset package `nowo_artifact_kit` (`/bundles/nowoartifactkit`). Run `bin/console assets:install`
so the page script and style are served.

## Flex recipe

The recipe (`.symfony/recipe/nowo-tech/artifact-kit-bundle/0.1/`) registers
`Nowo\ArtifactKitBundle\NowoArtifactKitBundle` for all environments, copies `config/packages/nowo_artifact_kit.yaml`
(the defaults) and `config/routes/nowo_artifact_kit.yaml` (the routes import), adds `ARTIFACT_KIT_TICKET_KEY` (empty:
set it with `generate-key`), `ARTIFACT_KIT_DOWNLOADS_WORKERS=16`, `ARTIFACT_KIT_DOWNLOADS_TOTAL=4` and
`ARTIFACT_KIT_SCRIPTS=0` to your `.env`, and prints the next steps.

## Environment variables

Three variables are **required**; the settings service fails on first use without them (the container still builds):

```dotenv
# 32 random bytes in base64: bin/console nowo:artifact-kit:generate-key. A secret: keep it in your secret store.
ARTIFACT_KIT_TICKET_KEY=
# All PHP workers that serve requests, over every server (the host application: 16 per server).
ARTIFACT_KIT_DOWNLOADS_WORKERS=16
# Loads of all servers together; at most a quarter of the workers (contract 4.6).
ARTIFACT_KIT_DOWNLOADS_TOTAL=4
```

The other `ARTIFACT_KIT_*` variables (`SCRIPTS`, `CONTENT_BASE_URL`, `APP_ORIGIN`, `TICKET_KEY_PREVIOUS`,
`REQUIRE_FETCH_METADATA`) are optional: [CONFIGURATION.md](CONFIGURATION.md#environment-variables). Scripts in HTML
artifacts stay **off** until you set `ARTIFACT_KIT_SCRIPTS=1`.

## Supported databases

| Database | Notes |
| --- | --- |
| MySQL 8.4 and 9.7 | Key columns get `utf8mb4_0900_bin` (binary, NO PAD) through the mapping listener |
| MariaDB 11.4 | Key columns get `utf8mb4_nopad_bin` |
| PostgreSQL 17 | Text compares exactly by default |
| SQLite | Development and tests |

CI runs the database suite on all five. The tables live on the connection of the entity manager named in
`doctrine.entity_manager`.

## Create the tables

The bundle ships no migrations. Generate them from the mapping:

```bash
php bin/console doctrine:migrations:diff     # then review and run doctrine:migrations:migrate
# or, in development
php bin/console doctrine:schema:update --force
```

Tables (default prefix `nowo_`, `doctrine.table_prefix`): `nowo_artifact_kit_artifact`, `nowo_artifact_kit_version`,
`nowo_artifact_kit_open_read` and `nowo_artifact_kit_gate`. The one row of the gate table is created on first use by a
duplicate-safe insert; the migration does not need to insert it. On MySQL and MariaDB the mapping listener sets the
binary NO PAD collation of every key column; keep it when you edit a generated migration.

## Implement the ports

| Port (`Nowo\ArtifactKitBundle\Domain\Port\…`) | Required | Default |
| --- | --- | --- |
| `ArtifactScopeResolverInterface` | Yes | The container does not build |
| `ArtifactAccessPolicyInterface` | Yes | The container does not build |
| `ArtifactContentStoreInterface` | Yes (or `store.adapter`) | The container does not build |
| `ArtifactPageAddressInterface` | Yes | The container does not build |
| `ArtifactViewContextProviderInterface` | No | Null: own rights only, also for an administrator |
| `ArtifactPersonDirectoryInterface` | No | "Unknown person" |
| `ArtifactSubjectKeyResolverInterface` | No | `getUserIdentifier()` of the signed-in user |
| `ArtifactStorageLimitsInterface` | No | Only the kit's limits |
| `ArtifactMarkdownRendererInterface` | No | Markdown is refused at publishing |

Register your implementation as a service and alias the interface (autowiring does it when there is one
implementation). The rules of each port: [USAGE.md](USAGE.md#ports).

## Choose a content store

- **StorageKit** (`store.adapter: storage_kit`): requires `nowo-tech/storage-kit-bundle` >= 2.2.3 (the version in
  `require-dev` and `suggest` of this package) and `store.user_resolver`, a service implementing
  `Nowo\ArtifactKitBundle\Bridge\StorageKit\StorageKitUserResolverInterface` (StorageKit's upload needs the security
  user of the person key). Reads go through StorageKit's server-side reader at connection level (`FileReader` →
  `StorageConnection::readRange()` → the filesystem's `readStream()`, or the S3 body chunks as they arrive), **not**
  StorageKit's file-delivery path: no redirect to the bucket, no temporary file. StorageKit's
  `purge.retention_days` must be **2 or more**: the adapter's `olderThan()` lists nothing, so StorageKit's own purge
  cleans orphans, and the kit's `keep()` must have run first (contract 5.2: a store with its own cleaning waits at
  least 48 hours).
- **Filesystem** (`store.adapter: filesystem`, `store.directory`): for **one server**; several servers need StorageKit or
  a store of your own (or a volume they all share, which the kit does not test). The directory must be outside the
  public folder.
- **Your own**: leave `store.adapter` null and alias `ArtifactContentStoreInterface`. `open()` must stream (no full
  copy in memory or in a temporary file), and a reference of another scope or artifact opens nothing.

## Routes, firewall and access control

Import the routes (the Flex recipe does it):

```yaml
# config/routes/nowo_artifact_kit.yaml
nowo_artifact_kit:
    resource: .
    type: nowo_artifact_kit
```

**Import them without a `prefix`** (nor a prefix from a parent import, a locale prefix for example): the firewall, the
web server rules and the viewer's policy all name `<route_prefix>/r/`. Change `route_prefix` instead. When the content
route is reached under another path, the kit isolates the request all the same, answers the fixed 404 and logs an error
that says so. For the same reason the kit does not work in a subdirectory of a host (a base path, also one from a
trusted `X-Forwarded-Prefix`): the content route then answers 404.

| Route | Path (default prefix `/artifacts`) | Methods |
| --- | --- | --- |
| `nowo_artifact_kit_list` | `/artifacts/s/{scope}` | GET |
| `nowo_artifact_kit_trash` | `/artifacts/s/{scope}/trash` | GET |
| `nowo_artifact_kit_publish_new` | `/artifacts/s/{scope}/new` | GET, POST |
| `nowo_artifact_kit_view` | `/artifacts/s/{scope}/a/{id}` | GET |
| `nowo_artifact_kit_download` | `/artifacts/s/{scope}/a/{id}/v/{number}/download` | GET |
| `nowo_artifact_kit_publish_version` | `/artifacts/s/{scope}/a/{id}/publish` | GET, POST |
| `nowo_artifact_kit_rename` | `/artifacts/s/{scope}/a/{id}/rename` | GET, POST |
| `nowo_artifact_kit_restore` | `/artifacts/s/{scope}/a/{id}/v/{number}/restore` | POST |
| `nowo_artifact_kit_trash_one` | `/artifacts/s/{scope}/a/{id}/trash` | POST |
| `nowo_artifact_kit_untrash` | `/artifacts/s/{scope}/a/{id}/untrash` | POST |
| `nowo_artifact_kit_purge` | `/artifacts/s/{scope}/a/{id}/purge` | POST |
| `nowo_artifact_kit_admin` | `/artifacts/admin` | GET |
| `nowo_artifact_kit_block` | `/artifacts/admin/{id}/block` | POST |
| `nowo_artifact_kit_unblock` | `/artifacts/admin/{id}/unblock` | POST |
| `nowo_artifact_kit_content` | `/artifacts/r/{ticket}` | GET, HEAD |

The pages need a signed-in user (your firewall) and CSRF. **The content route must be outside the firewall's
session**: give it its own firewall without security, before your main one:

```yaml
# config/packages/security.yaml
security:
    firewalls:
        artifact_content:
            pattern: ^/artifacts/r/
            security: false
        main:
            # your firewall; the kit's pages under /artifacts/s/ and /artifacts/admin need a signed-in user
    access_control:
        - { path: '^/artifacts/(s|admin)(/|$)', roles: ROLE_USER }
```

The administrators' pages (`/artifacts/admin`) have a check of their own besides the access policy: `ROLE_ADMIN` by
default, or the roles or checker of `nowo_artifact_kit.security`
([CONFIGURATION.md](CONFIGURATION.md#administrators-pages)). Whoever fails it gets the same 404 as for an unknown page.

Even so, the kit removes the cookies and the security token on the content route before any other listener and
answers 500 if a session starts during the request. Your access policy must never read the session or the current
user: it gets the person in the call.

## Keep the content path out of logs and the service worker

- **HTTP access log and error reports**: a ticket address is a bearer secret for `ticket_seconds`. Keep
  `<prefix>/r/` out of your web server's access log, your HTTP log bundle and your error reporter. The kit's Monolog
  processor (`RedactTicketsProcessor`, active when Monolog 3 is installed) replaces tickets in the texts of your Monolog
  records with `[redacted]` (addresses, the router's `ticket` parameter and bare tickets). It cannot see the web
  server's log, nor inside an object in the context, such as the exception of an error record.
- **Service worker**: a service worker that answers page loads turns `Sec-Fetch-Dest` into `empty`, and nobody sees
  an artifact (the failure is safe: no frame, no ticket, only the "cannot show" page, plus a hint when
  `navigator.serviceWorker.controller` is set). With PwaBundle, add the kit's paths to
  `service_worker.deny_cache_patterns`. PwaBundle matches these entries as **substrings** of the URL, and your list
  replaces its defaults, so repeat the defaults you rely on:

```yaml
nowo_pwa:
    service_worker:
        deny_cache_patterns:
            - '/login'
            - '/logout'
            - '/admin'
            - '/api/'
            # ... the other PwaBundle defaults you keep
            - '/artifacts/s/'    # the viewer (and the other kit pages)
            - '/artifacts/r/'    # the content route
```

- **Links to the viewer** from Turbo pages need `data-turbo="false"`; the viewer page also sends
  `<meta name="turbo-visit-control" content="reload">`.

## Web server write limit

PHP cannot cut a reader who stops reading: the worker is blocked inside the write. A few such readers stop a whole
application (contract 4.6, measured with 4 workers at 10 MB). **Requirement of the installation: a reader who stops
reading holds no PHP worker longer than `downloads.seconds` (default 60) on the content and download paths.** In 0.1.0
these are:

- the content route `<prefix>/r/{ticket}` (default `/artifacts/r/`);
- the download route `<prefix>/s/{scope}/a/{id}/v/{number}/download`;
- 0.2.0 adds the API content route `<prefix>/artifacts/v1/artifacts/{id}/versions/{n}/content`; add it then.

The way to meet it is a **write limit of the web server for these paths only**, at or above `downloads.seconds` (so a
normal download is not cut early) and low enough that the stalled worker is freed before the kit releases its place
(`downloads.seconds` + 30 seconds). A value of `downloads.seconds` + 15 seconds (75 s for the default) fits. Do not put
it on the whole application: it would also cut event streams and other long answers. The kit sends at most
`downloads.seconds` worth of data itself; at 60 seconds a 10 MB page needs a reader of about 170 KB/s, slower ones see
a cut page and the "Reload" text.

`check-isolation` tests the result, not the setting ([Check the isolation](#check-the-isolation)).

### Caddy

Caddy's write timeout is a property of a **server**, that is of a listener address (`servers <listener> { timeouts {
write … } }` in the global options); there is no per-route write timeout, and a path matcher cannot set one. So there
are two correct ways:

**1. A separate listener for the content paths (recommended).** The outer proxy (or the main site, through
`reverse_proxy`) sends the content and download paths to a second Caddy listener that has its own write timeout. The
rest of the application keeps the server-wide default.

```caddyfile
{
	servers :8081 {
		timeouts {
			write 75s    # >= downloads.seconds (60), below downloads.seconds + 30
		}
	}
}

# Main site: everything else, with the default timeouts.
:80 {
	root * /app/public

	# See "Path tricks under the content path": both `handle` blocks go first.
	@front path /index.php /index.php/*
	handle @front {
		respond 404
	}
	@artifact_tricks expression `{http.request.uri.path}.startsWith("/artifacts/r/") && !{http.request.orig_uri}.matches("^/artifacts/r/[A-Za-z0-9_-]+([?].*)?$")`
	handle @artifact_tricks {
		respond 400
	}

	@artifact_content path_regexp ^/artifacts/(r/|s/[^/]+/a/[^/]+/v/[0-9]+/download$)
	handle @artifact_content {
		reverse_proxy 127.0.0.1:8081
	}
	handle {
		php_server    # keep your own php_server / worker lines here
	}
}

# Content listener: only the content and download paths, with the write limit above.
:8081 {
	bind 127.0.0.1
	root * /app/public
	@not_content not path_regexp ^/artifacts/(r/|s/[^/]+/a/[^/]+/v/[0-9]+/download$)
	respond @not_content 404
	php_server    # the same worker configuration as the main site
}
```

With the hop through `reverse_proxy`, the inner listener sees `127.0.0.1` as the client: set Caddy's
`trusted_proxies` and Symfony's `trusted_proxies` for the forwarded address and scheme. With a content site this is
required: the kit compares the whole origin (`https://host`), and PHP must see `https`. When an outer proxy (Traefik, an
Ingress) can route by path, point the two path patterns straight at `:8081` instead and skip the hop. With a separate
content site (`ARTIFACT_KIT_CONTENT_BASE_URL`) on its own listener, that listener's server-wide write timeout is
enough.

**2. The server-wide value.** If the whole server only serves the application and you accept that every answer is cut
after the write timeout, set `servers { timeouts { write 75s } }` for that server. Every long answer on it (event
streams, large exports) is cut too; check that nothing of yours needs more.

The behaviour of a Caddy write timeout on HTTP/1.1 and HTTP/2 is what `check-isolation --http=1.1,2` measures; the
syntax above is valid Caddyfile, the freeing of the worker must be confirmed by the check on your installation.

### Path tricks under the content path

The content path is the only `frame-src` of the viewer page, and a browser compares it with the **decoded** path. So the
web server must do two things on the server that receives the browser's request:

1. **Refuse everything under the content path that is not a plain ticket address.** Without it,
   `/artifacts/r/..%2f..%2fbundles/x.js` reaches a static file of the public folder, and a rule that looks at the raw
   text only misses `/artifacts/%72/..%2f..%2fbundles/x.js` (both measured). Compare the decoded path, and require the
   raw one to be exactly the prefix and a ticket of `[A-Za-z0-9_-]`.
2. **Give the front controller no address of its own.** `/index.php/artifacts/r/<ticket>` and
   `/index.php/artifacts/s/.../download` match no path rule and so skip the write limit. The kit refuses the first
   itself; only the web server can refuse the second.

In Caddy (the same lines are in the example above):

```caddyfile
@front path /index.php /index.php/*
handle @front {
	respond 404
}
@artifact_tricks expression `{http.request.uri.path}.startsWith("/artifacts/r/") && !{http.request.orig_uri}.matches("^/artifacts/r/[A-Za-z0-9_-]+([?].*)?$")`
handle @artifact_tricks {
	respond 400
}
```

`{http.request.uri.path}` is the decoded path, `{http.request.orig_uri}` the text the browser sent. Use `handle` blocks,
not a bare `respond`: Caddy runs `handle` before `respond`, so another `handle` would win. Everything else of the site
must then be in a `handle` too. Another web server needs the same two rules; whatever you use, `check-isolation` decides.

An outer proxy in front may decode or normalise the path before Caddy sees it; `check-isolation` fails when any of
these addresses reaches something.

## Check the isolation

```bash
bin/console nowo:artifact-kit:check-isolation --url=https://app.example --http=1.1,2
```

`--url` is the origin browsers use for the content route (the application, or the content site when
`ARTIFACT_KIT_CONTENT_BASE_URL` is set). The command serves its own **check page** (`max_bytes` of filler, no artifact,
no data) with its own tickets, through the real web server, and fails when:

1. the content answer (`Sec-Fetch-Dest: iframe`) is not 200, does not carry exactly the headers of contract 4.3 (one
   policy, the expected one; no cookie, `Link`, `Refresh`, report or CORS header; transport headers such as `Date`,
   `Server`, `Alt-Svc`, `Via` and `Strict-Transport-Security` are allowed) or is not exactly `max_bytes` long;
2. `Range`, `If-None-Match` or `If-Modified-Since` get anything but 200 and the full body;
3. a load without `Sec-Fetch-Dest` gets a redirect, or gets the content while `require_fetch_metadata` is on;
4. a `Sec-Fetch-Dest: document` load of a check ticket gets anything but 404 (and never a redirect);
5. `%2f`, `%2F`, `%5c`, `%5C`, `..%2f`, `%2e%2e/` and the like under the content path, also with a letter of the path
   itself encoded (`/artifacts/%72/`), answer 2xx or 3xx or reach the application; a valid ticket under such an encoded
   path answers anything but 4xx; or the content address behind the front controller (`/index.php/artifacts/r/...`,
   `/%69ndex.php/...`) is not refused by the web server itself;
6. **a stalled reader still holds its worker**: for each HTTP version of `--http` (`1.1` and `2`, comma separated;
   default `1.1`; `2` needs https) it opens the check page, stops reading, waits `downloads.seconds` + 30 seconds (or
   `--wait`), then up to 5 more seconds for the gate row of that ticket to show `open_until` NULL, which happens only
   when the PHP worker left the write and freed its place. If the row still holds the place, the web server's write
   limit is missing or too long.

`--skip-stall` skips check 6 (it takes about 95 seconds per HTTP version with the defaults), says so in
its last line and does not make the command fail: use it while you write the other rules, never as the last run. The command does not
detect which HTTP versions your server offers: pass every version browsers can use (`--http=1.1,2`; HTTP/3 is not
tested). Without `--http` it checks HTTP/1.1; with an `https` address it then also prints
`NOT CHECKED stalled reader, HTTP/2` and **fails**, because browsers use HTTP/2 there. Pass `--http=1.1` only when your
server offers nothing else. Exit code 0 only when every check passes. **Without a passing check, no production**, and raise `max_bytes`
to 10 MB only after the check passes at that size.

## Daily maintenance

Run `bin/console nowo:artifact-kit:maintain` once a day (cron, Scheduler or your job runner). It calls `keep()` for
every reference in use first, then expires what this installation stored more than 24 hours ago and no version uses,
purges up to 100 artifacts whose `trash_days` have passed (never a blocked one), and forgets the gate rows whose ticket
has ended.

## Deployment notes from the first host

Facts from the first host application (for its DEVOPS team; open items are in
[OPEN-POINTS.md](OPEN-POINTS.md)):

- **Workers**: 16 FrankenPHP workers per server (2 × CPU). `ARTIFACT_KIT_DOWNLOADS_WORKERS` is the sum over all
  servers; `ARTIFACT_KIT_DOWNLOADS_TOTAL` is at most a quarter of it (4 for one server).
- **Proxies**: Traefik in front of Caddy `:80`. What Traefik does with the response headers, with encoded `%2f` /
  `%5c` and with slow readers is **unknown, to be confirmed by DEVOPS** (open point). On Kubernetes the Ingress
  terminates TLS and Caddy trusts `X-Forwarded-For`.
- **HTTP versions**: Caddy speaks HTTP/1.1 and HTTP/2 on Docker Compose, HTTP/1.1 and h2c on the Helm chart, no
  HTTP/3. Run `check-isolation --http=1.1,2` where browsers reach HTTP/2 over TLS; h2c behind the Ingress is not
  covered by the command's `2` (which needs https), so the check through the Ingress is the one that counts.
- **Large answers**: the host application excludes the content, download and API content routes from its Caddy large-answer
  hand-over (the kit sends no internal redirect or "sendfile" in 0.1.0, contract 4.6) and adds a Caddy write limit on
  those paths.

## Production checklist

1. `ARTIFACT_KIT_TICKET_KEY`, `ARTIFACT_KIT_DOWNLOADS_WORKERS` and `ARTIFACT_KIT_DOWNLOADS_TOTAL` set from your secret
   store; `ARTIFACT_KIT_SCRIPTS` only after the owner's yes.
2. Tables created; the four required ports implemented; the access policy fails closed and never reads the session.
3. Content route in a firewall without security; content path out of the access log, the HTTP log, the error
   reporter and the service worker.
4. Web server write limit on the content and download paths; everything but a plain ticket address refused under the
   content path (decoded), and `/index.php` refused.
5. `nowo:artifact-kit:check-isolation --url=… --http=1.1,2` passes behind the real web server and the outer proxy.
6. The routes imported without a prefix; `nowo_artifact_kit.security` names who opens the administrators' pages.
7. `nowo:artifact-kit:maintain` scheduled daily; StorageKit `purge.retention_days` >= 2 when StorageKit is the store.
