# Configuration

## Table of contents

- [Full reference](#full-reference)
- [Environment variables](#environment-variables)
- [Pages and routes](#pages-and-routes)
- [Sizes and times](#sizes-and-times)
- [Downloads and slow readers](#downloads-and-slow-readers)
- [Transaction](#transaction)
- [Content store](#content-store)
- [Administrators' pages](#administrators-pages)
- [Doctrine](#doctrine)
- [Separate content site](#separate-content-site)
- [Rules checked at build time and at first use](#rules-checked-at-build-time-and-at-first-use)
- [Runtime settings (environment or database)](#runtime-settings-environment-or-database)
- [Translations](#translations)
- [Not configurable](#not-configurable)

The configuration root is `nowo_artifact_kit`. The tree is strict: unknown keys are refused and out-of-range values
fail the container build. Some settings are **environment-only by design** (contract 5.2, REQ-RUNTIME-004): `scripts`,
the content site, the ticket keys, `downloads.total`, `downloads.workers` and `require_fetch_metadata`. They are not
keys of the tree.

## Full reference

```yaml
nowo_artifact_kit:
    route_prefix: /artifacts            # pages under <prefix>/s/{scope} and <prefix>/admin, content at <prefix>/r/{ticket}
    max_bytes: 1048576                  # 1..10485760; 1 MB recommended for 0.1.0
    trash_days: 30                      # 1..3650; days in the trash before the daily command purges
    ticket_seconds: 60                  # 10..120; seconds a ticket may START a load (plus 5 for clock differences)
    content_requests_per_minute: 120    # 1..10000; content route and download requests per person and minute
    downloads:
        seconds: 60                     # 5..600; longest download; the web server's write limit must be >= this
        per_person: 4                   # 1..64; loads at once per person (429 beyond)
    mcp:
        max_content_bytes: 737280       # 1..737280; 0.2.0, can only lower the fixed MCP limits
    transaction:
        max_replays: 2                  # 0..5; replays of a write after a deadlock or lock wait timeout
        lock_seconds: 5                 # 1..30; longest wait for a row lock of a write
    rate_limiter_pool: cache.rate_limiter   # cache pool of the content rate, shared by all servers
    security:                           # the administrators' pages, besides the access policy (REQ-UI-002)
        access_roles: [ROLE_ADMIN]      # any of these; []: no role check here
        access_checker: ~               # service id of ArtifactKitAccessCheckerInterface (instead of the roles)
        allow_unauthenticated: false    # development only: skips this check, the access policy alone decides
    store:
        adapter: ~                      # storage_kit | filesystem | ~ (you alias ArtifactContentStoreInterface)
        directory: ~                    # filesystem: the directory, outside the public folder (required then)
        user_resolver: ~                # storage_kit: service id of StorageKitUserResolverInterface (required then)
    doctrine:
        entity_manager: ~               # the entity manager whose connection holds the tables (null: the default)
        mapping: xml                    # xml | attribute (read-only mapping for schema tools)
        table_prefix: nowo_             # empty, or 1..16 of a-z, 0-9 and "_", starting with a letter
```

## Environment variables

| Variable | Required | Default | Format and rule |
| --- | --- | --- | --- |
| `ARTIFACT_KIT_TICKET_KEY` | **Yes** | none | Base64 of 32 bytes (XChaCha20-Poly1305 key). `bin/console nowo:artifact-kit:generate-key`. Secret |
| `ARTIFACT_KIT_TICKET_KEY_PREVIOUS` | No | empty | The previous key during a rotation: tickets are made with the current key and read with either. Secret |
| `ARTIFACT_KIT_DOWNLOADS_WORKERS` | **Yes** | none | Positive integer: the PHP workers that serve requests, over all servers |
| `ARTIFACT_KIT_DOWNLOADS_TOTAL` | **Yes** | none | Positive integer, at most a quarter of `ARTIFACT_KIT_DOWNLOADS_WORKERS` (integer division): loads of all servers together |
| `ARTIFACT_KIT_SCRIPTS` | No | `false` | Boolean (`1`, `true`, `on`, `yes` / `0`, `false`, `off`, `no`). Turns scripts on in HTML artifacts (`sandbox allow-scripts`, `script-src 'unsafe-inline'`). Off: HTML is sent without scripts, with its own warning |
| `ARTIFACT_KIT_CONTENT_BASE_URL` | No | empty (same host) | `https://host` or `https://host:port`, lowercase, no path, **another host** than `ARTIFACT_KIT_APP_ORIGIN`. The content route then answers only on that host |
| `ARTIFACT_KIT_APP_ORIGIN` | With a content base | empty | `http(s)://host[:port]`, no path: the application's origin, used as `frame-ancestors` of the content when it has a site of its own. Required when `ARTIFACT_KIT_CONTENT_BASE_URL` is set |
| `ARTIFACT_KIT_REQUIRE_FETCH_METADATA` | No | `true` | Boolean. `false` accepts a **missing** `Sec-Fetch-Dest` (an internal network without HTTPS, where browsers send no `Sec-Fetch-*`); a wrong value is still refused |

An empty value means "not set". A missing required value, a value of the wrong format, a total above a quarter of
the workers, or a key that is not base64 of 32 bytes raise `InvalidValueException` when the settings or the keys are
first used (env values are resolved at runtime, not at container build). The names are also in
`ServiceDefinitions::ENV`.

With `ARTIFACT_KIT_REQUIRE_FETCH_METADATA=false`, a viewer page loaded without the header gets the frame **without
`src`**: the ticket address is in a `data-` attribute that the kit's script copies into `src` only when
`location.pathname` is that page's own path. Without JavaScript such an installation shows the "open it in your
browser" link. Direct opening of a content address becomes possible; the isolation itself stays (contract 4.2).

## Pages and routes

`route_prefix` must look like `/artifacts`: one or more segments of lowercase letters, digits, `_` and `-`, no trailing
slash. It also defines the content path (`<prefix>/r/`), which your firewall, logs, service worker and web server
rules must name ([INSTALLATION.md](INSTALLATION.md#routes-firewall-and-access-control)). The scope route value
matches `[A-Za-z0-9_.:~-]{1,190}`.

## Sizes and times

- `max_bytes`: the largest file. 1 MB by default and recommended for 0.1.0; the host may raise it to at most 10 MB once
  `check-isolation` passes at that size. No body limit of PHP or the web server has to change at 1 MB; at 10 MB raise
  them on the two publish routes only.
- `ticket_seconds`: how long a ticket may **start** a load (one at a time, three in all). After signing out or
  changing "as a member", an old ticket still works for up to this time.
- `trash_days`: an artifact in the trash for longer is purged by `nowo:artifact-kit:maintain` (at most 100 per run,
  never a blocked one).
- `content_requests_per_minute`: a sliding window per person on the content and download routes (`symfony/rate-limiter`
  on `rate_limiter_pool`; the key is a SHA-256 of the subject, so the cache never holds a person key). A load refused
  because its ticket is used up does not count.

## Downloads and slow readers

The exact limits of contract 4.6 live in the database (`<prefix>artifact_kit_open_read` and the one gate row as their
lock):

| Limit | Value | When reached |
| --- | --- | --- |
| Per person | `downloads.per_person` (4) at once | 429 |
| Per ticket | 1 at once, 3 in all (fixed) | 429 |
| Per artifact | half of `ARTIFACT_KIT_DOWNLOADS_TOTAL`, at least 1 | 503 |
| All servers together | `ARTIFACT_KIT_DOWNLOADS_TOTAL` | 503 |

A place is freed when the download ends or, after a crash, `downloads.seconds` + 30 seconds after it started.
`downloads.seconds` is also the time the kit allows itself to send a file; the web server's write limit on the content
and download paths must be **at or above** it and must free a stalled worker before `downloads.seconds` + 30
([INSTALLATION.md](INSTALLATION.md#web-server-write-limit)).

## Transaction

Every write runs in one short transaction on the kit's connection, replayed up to `transaction.max_replays` times after
a deadlock or lock wait timeout; every row lock waits at most `transaction.lock_seconds`. A conflict that survives the
replays answers 409 with `X-Conflict-Code` ([CONCURRENCY.md](CONCURRENCY.md)).

## Content store

| `store.adapter` | Needs | Notes |
| --- | --- | --- |
| `storage_kit` | `nowo-tech/storage-kit-bundle` >= 2.2.3 and `store.user_resolver` | Bytes in StorageKit's context `artifact_kit`; reads through `FileReader` / `StorageConnection::readRange()`; StorageKit's `purge.retention_days` must be 2 or more |
| `filesystem` | `store.directory` | One server only (a volume shared by several is not tested); outside the public folder. The daily command also removes partial files and empty directories a crash left more than 24 hours ago |
| `~` (null) | Your alias of `ArtifactContentStoreInterface` | The container does not build without it |

## Administrators' pages

`<prefix>/admin` and its block and unblock actions pass two checks: the `security` node, then your access policy
(`block` for each artifact).

| Key | Meaning |
| --- | --- |
| `access_roles` | Roles that open the pages, any of them (default `[ROLE_ADMIN]`; the role hierarchy applies). An empty list: no role check here, only the access policy |
| `access_checker` | Service id of your `Nowo\ArtifactKitBundle\Infrastructure\Symfony\Security\ArtifactKitAccessCheckerInterface`; it replaces the role check |
| `allow_unauthenticated` | Development only: `true` skips this check. The pages still need a signed-in person and the access policy's yes |

A signed-in person who fails the check gets the same 404 as for an unknown page; with nobody signed in, your firewall's
entry point answers. No list of the kit shows a total, only whether there is a next page; a short page
that has a next one still tells how many of its rows the policy hides.

## Doctrine

`doctrine.entity_manager` names the manager whose connection holds the tables; `doctrine.mapping` chooses XML (default)
or attribute mapping for schema tools; `doctrine.table_prefix` prefixes the table and index names (REQ-ORM-002).

## Separate content site

Contract 4.5: required before sharing with people outside (0.4.0), optional before. Set
`ARTIFACT_KIT_CONTENT_BASE_URL=https://content.example` (not a subdomain of the application) and
`ARTIFACT_KIT_APP_ORIGIN=https://app.example`. Both on the same host are refused, also with another port: cookies
ignore the port. The content route then answers only on that host (other hosts get the
fixed 404; the whole origin is compared, so behind a proxy set `trusted_proxies` for PHP to see `https`), the content's `frame-ancestors` is the application's origin, and the viewer's second policy allows that
address. No other route should answer there and no cookie should be valid for it; that is your web server's and
firewall's job. If your own `Content-Security-Policy` does not allow the content site in `frame-src`, the frame stays
empty: add it to your policy for the kit's pages.

## Rules checked at build time and at first use

At container build:

- a required port is missing (scope resolver, access policy, content store, page address): the build fails with the
  port's name;
- `store.adapter: filesystem` without `store.directory`, `storage_kit` without StorageKit installed or without
  `store.user_resolver`;
- a bad `route_prefix` or `doctrine.table_prefix`, or any value outside its range.

At first use: the environment variables above.

## Runtime settings (environment or database)

The kit reads its settings through one port, `Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface`
(`settings(): ArtifactKitSettings`), on every use and never memoises the answer. The default,
`ConfiguredArtifactKitSettingsProvider`, answers this configuration plus the environment. A host that keeps some values
in a database aliases the interface to its own service:

```yaml
services:
    Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface: '@App\Artifact\DatabaseArtifactSettings'
```

The settings that the contract reserves for the environment (`scripts`, `contentBaseUrl`, `appOrigin`,
`downloadsTotal`, `downloadsWorkers`, `requireFetchMetadata`) must still come from it in your provider; the ticket keys
are not part of the settings at all (`TicketKeyring`). `ArtifactKitSettings` validates its values in its constructor.

| Setting | Type | Default | Secret | Env-only |
| --- | --- | --- | --- | --- |
| `maxBytes` | int (1..10485760) | 1048576 | no | no |
| `trashDays` | int | 30 | no | no |
| `ticketSeconds` | int (10..120) | 60 | no | no |
| `downloadsSeconds` | int | 60 | no | no |
| `downloadsPerPerson` | int | 4 | no | no |
| `contentRequestsPerMinute` | int | 120 | no | no |
| `mcpMaxContentBytes` | int (<= 737280) | 737280 | no | no |
| `scripts` | bool | false | no | yes (owner decision O2) |
| `contentBaseUrl`, `appOrigin` | string or null | null | no | yes |
| `downloadsTotal`, `downloadsWorkers` | int | none | no | yes |
| `requireFetchMetadata` | bool | true | no | yes (security control) |
| Ticket keys | base64 | none | yes | yes (not a setting) |

The kit makes no outbound call from a request; `check-isolation` calls the `--url` you give it, from the console.

## Translations

Translation domain `NowoArtifactKitBundle`, 10 locales (`en`, `es`, `it`, `fr`, `pt`, `de`, `nl`, `ca`, `eu`, `gl`).
Override a message in your own catalogue (REQ-I18N-001):

```yaml
# translations/NowoArtifactKitBundle.es.yaml
artifact_kit:
    list:
        title: 'Páginas del proyecto'
```

The `artifact_kit.warning.*` texts are security texts (contract 6.1): change them only with a reviewer. The English and
Spanish ones are the contract's; the other eight locales show the English text, marked `lang="en"`, until a person
reviews their translation ([OPEN-POINTS.md](OPEN-POINTS.md)).

## Not configurable

- The `sandbox` value and the content policy (contract 4.3); `allow-same-origin` is never added.
- `frame-ancestors` has no exception for any client.
- The ticket limits (one load at a time, three in all), the 5 seconds of clock difference, the 1 second wait for the
  gate row, the 30 seconds after `downloads.seconds` before a crashed place is freed.
- The pruning rule (24 hours current → kept 90 days; 50 others; the 10 newest; contract 3.3).
- The fixed MCP limits (737,280 bytes base64, 163,840 bytes text) can only be lowered (0.2.0).

The deviations from the contract are listed in [CONTRACT.md](CONTRACT.md#deviations-from-the-contract).
