# Security

## Table of contents

- [Scope](#scope)
- [Attack surface](#attack-surface)
- [Threat model](#threat-model)
- [Mitigations](#mitigations)
  - [The content route](#the-content-route)
  - [Tickets](#tickets)
  - [The viewer page](#the-viewer-page)
  - [Publishing](#publishing)
  - [Access](#access)
  - [Exact identifiers](#exact-identifiers)
- [Secrets and cryptography](#secrets-and-cryptography)
- [Logging](#logging)
- [Permissions and exposure](#permissions-and-exposure)
- [Limits, DoS and timeouts](#limits-dos-and-timeouts)
  - [Web server write limit](#web-server-write-limit)
  - [What check-isolation verifies](#what-check-isolation-verifies)
- [CSRF](#csrf)
- [Deployment requirements](#deployment-requirements)
- [Dependency and updates](#dependency-and-updates)
- [Residual risks](#residual-risks)
- [Release security checklist (12.4.1)](#release-security-checklist-1241)
- [Reporting](#reporting)

## Scope

This document covers ArtifactKitBundle 0.1.x: publishing, versions, trash and block, the content route and its
tickets, the viewer page and its script, the download gate, the content stores, the console commands and the Monolog
processor. The client API and MCP (0.2.0), the embed page (0.3.0) and links for people outside (0.4.0) get their own
sections and audits. Privacy (GDPR) is in [PRIVACY.md](PRIVACY.md); the policy for reporting vulnerabilities is in
[`.github/SECURITY.md`](../.github/SECURITY.md). The design and threat model are the contract's (draft 4, audits ZOG
and ZOG-v); see [CONTRACT.md](CONTRACT.md).

**An artifact runs a stranger's code next to a signed-in person.** The kit's job is to give that code an opaque origin
with no cookies, storage, host page, API or network, to keep the content route free of any session or identity, and to
keep a few slow readers from stopping the application.

## Attack surface

| Surface | Who reaches it | Notes |
| --- | --- | --- |
| Content route `GET|HEAD <prefix>/r/{ticket}` | Anyone with a ticket address (the frame, a leak) | Outside the firewall; no session, no user; tickets encrypted, short, three loads |
| Viewer page and its own window | Signed-in people the access policy allows | Makes a ticket only when its own request says `Sec-Fetch-Dest: document` |
| Download route | Signed-in people the policy allows | `attachment`, `octet-stream`, `sandbox`, through the gate |
| Publish, rename and the POST actions | Signed-in people the policy allows | CSRF, re-checks under the row lock |
| Administrators' list, block, unblock | Who passes the `security` node (`ROLE_ADMIN` by default) **and** the policy allows `block` | Never opens the content; everybody else gets the 404 of an unknown page |
| Console commands | Operators | `check-isolation` calls the `--url` it is given |
| The artifact itself | Its author | Hostile by assumption (contract 6) |

## Threat model

The contract's table (section 6), with what the kit does:

| Threat | What stops it | What remains |
| --- | --- | --- |
| Reading or acting as the viewer | Opaque origin (`sandbox` without `allow-same-origin`); no `fetch`, forms or top navigation; `frame-src` by path | Firefox before 141 ignores the path (CVE-2025-8038), without the cookie in the contract's test |
| Sending data out | The content policy (`default-src 'none'`, `connect-src 'none'`, `form-action 'none'`, …) and `frame-src` around | WebRTC; name lookups in WebKit; links opened in a new tab, also from SVG and Markdown |
| Taking what the person types | Focus guard, no text field beside the frame, fixed warning | A page can draw a perfect sign-in form; about one key typed outside after a click |
| Probing the person's own network | Nothing | WebRTC connects where the page chooses |
| Freezing the browser, moving the tab | Block without opening | Contract annex A |
| Exhausting the server | Byte and rate limits; the download gate; **the web server's write limit** | Without the write limit, a few slow readers stop the whole application |
| Stolen publishing token | 0.2.0 (no tokens in 0.1.0) | — |

The exceptions that browsers do not let the kit stop are the contract's SC-001 "known exceptions"; the warning above
every artifact tells the person (see [Residual risks](#residual-risks)).

## Mitigations

### The content route

- `ContentIsolationSubscriber` runs first on every request whose **decoded** path is under `<prefix>/r/` (priority 4096;
  Symfony's router decodes the path, so `/artifacts/%72/` is the same route): it empties the
  request's cookies, the `Cookie` header, `HTTP_COOKIE` and `$_COOKIE` (on purpose: PHP's own session reads the
  superglobal; FrankenPHP fills it again for each request), and sets the security token to null. At the end (response
  -4096 and finish request) the token is null again; a session started during the request answers a plain 500.
- Only one way to write the address gets content. An encoded letter, `%2F`, a final slash, `/index.php/...`, a base path or
  a content route imported under a prefix get the isolation and the fixed 404; the last one also writes an error to the
  log. A host that calls the content controller itself (a forward, a route of its own) also gets the 404: the controller
  serves nothing without the mark of the isolation.
- The last response listener keeps only the allowed headers (`Content-Type`, `Content-Disposition`,
  `Content-Security-Policy`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`,
  `X-DNS-Prefetch-Control`, `Cross-Origin-Resource-Policy`, `Cache-Control`, `X-Robots-Tag`, `Content-Length`, `Date`,
  and `Location` on the one redirect) and lets only the kit's own response out, with exactly the kit's policy. When a
  listener of the application, or the Web Profiler, added to or changed that policy, the kit puts the one it chose back
  and logs a warning; it can only put back one of its own constants. So a policy of the
  application never applies on this route, not even a stricter one: `ARTIFACT_KIT_SCRIPTS` is the switch for scripts. A
  response that is
  not the kit's is replaced by a plain 500. None of this depends on debug mode.
- The policy (`ContentHeaders`): `sandbox` (or `sandbox allow-scripts` for HTML when `ARTIFACT_KIT_SCRIPTS` is on),
  `default-src 'none'`, `script-src 'none'` (or `'unsafe-inline'`), `connect-src 'none'`, `frame-src 'none'`,
  `worker-src 'none'`, `object-src 'none'`, `form-action 'none'`, `base-uri 'none'`, `frame-ancestors 'self'` (or the
  application's origin with a content site), `webrtc 'block'` (no browser applies it yet). `allow-same-origin` is never
  added; the value is not configurable.
- `Sec-Fetch-Dest: iframe` gets the content; `document` a redirect to the artifact's page; anything else, or none, the
  fixed page "Open this artifact from its page", never a redirect (with `require_fetch_metadata` off a missing header
  gets the content).
- `Range` is ignored; never 206 or 304; exactly the stored size is sent, or the download is cut. Every error is a fixed
  page without scripts, built in PHP, in the language of `Accept-Language`.

### Tickets

- `TicketCodec`: XChaCha20-Poly1305 (libsodium), a 24-byte random nonce, the format byte and a fixed label as
  associated data; the artifact can read its own address, so the ticket is encrypted, not only signed.
- It holds the artifact, the version, the scope, the subject, the view context, the purpose and the time. It may start
  a load for `ticket_seconds` (+ 5 s of clock difference), one at a time and three in all; the fourth is refused by a
  plain read, before the gate, and counted again under the gate's lock.
- At the route the access policy is asked again with the ticket's subject and view context. Every failure (expired,
  changed, other key, other purpose, refused, unknown, blocked, trashed) is the same 404, byte for byte.
- The kit makes a ticket only if the same call (actor, context, channel `content`, action `view`) answers yes at that
  moment. No answer, event, message or log of the kit holds a ticket address.

### The viewer page

- The frame, the bar and the warning come from the Twig function `nowo_artifact_kit_frame()` (PHP), not from a template
  a host can replace. The frame is `sandbox="allow-scripts"` or `sandbox=""`, `allow=""`, `referrerpolicy="no-referrer"`,
  and starts `inert`.
- `PagePolicySubscriber` adds a **second** `Content-Security-Policy`, `frame-src <content path>; frame-ancestors 'none'`,
  at priority -1300 (after every HttpHardening listener), plus `Cache-Control: no-store, private` and
  `Referrer-Policy: no-referrer`; the host's own policy is never edited, an address must pass both. If a later listener
  removes the second policy (the Web Profiler toolbar writes back only one), the kit adds it again after every other
  listener and logs a warning.
- The page makes a frame and a ticket only when its own request says `Sec-Fetch-Dest: document`; HTML fetched by a
  script (Turbo, a remote dialog) gets "This window cannot show the page safely". The page sends
  `turbo-visit-control: reload`.
- The page script is loaded first and stops every `message` event whose source is the frame or an opaque origin. The
  focus guard keeps the frame `inert` until the pointer enters its box or the person chooses "Enter the content", and
  again when a field outside gets the focus. While an `input` that takes text, a `textarea`, a `select` or a
  `contenteditable` element exists outside the bar (by the browser's own type, so also `type="foo"`, and in open shadow
  roots), the frame stays `inert` and the bar offers "Open the content in its
  own window". This reduces keystroke capture to about one key; it is not a guarantee.

### Publishing

- The bytes must be valid UTF-8 and are never changed. The kind comes from the bytes: SVG root, HTML doctype or known
  element, otherwise Markdown; component source and binary data are refused. SVG is parsed with nothing loaded (no
  network, no DTD, no entity substitution) and refused with a `DOCTYPE`, an entity, a non-UTF-8 encoding, or a `link` or
  `meta` element in any namespace.
- Markdown is rendered by the host's renderer, which must let no raw HTML pass, and is sent like HTML without scripts.
- A downloaded HTML or SVG file has no isolation at all: the page warns about it.

### Access

- The host's `ArtifactAccessPolicyInterface` decides everything; the kit never ships a policy that says yes. Only
  `true` allows; an exception is a refusal (logged without the subject), except `StoreUnavailableException` (503).
- The subject is always the one in the call; on the content route there is no session and no user, so a policy that
  reads "the current user" finds nothing (tested with a host policy that does so on purpose).
- Fail closed: answer `false` for any action, channel or subject kind you do not know.
- `false`, an exception, an unknown id, another scope, a trashed or blocked artifact: the same 404. May view but not
  act: 403. Failed store or policy: 503.
- The administrators' pages have a check of their own, the `security` node (REQ-UI-002), before the policy and before
  CSRF. No list shows a total. A page is cut before the policy filters its rows, so a
  short page that has a next one tells how many of its rows are hidden.
- Every write checks scope, deleted, blocked and permission again under the artifact's row lock.

### Exact identifiers

Scope keys, public ids, person keys, token ids, content references and ticket ids are compared byte for byte: binary NO
PAD columns on MySQL (`utf8mb4_0900_bin`) and MariaDB (`utf8mb4_nopad_bin`), and `===` again in PHP, also on what
`visible()` returns (REQ-SEC-006).

## Secrets and cryptography

| Secret | Where | Handling |
| --- | --- | --- |
| `ARTIFACT_KIT_TICKET_KEY` | Environment only | 32 random bytes, base64 (`nowo:artifact-kit:generate-key`). `#[SensitiveParameter]`; never in a log or an exception message |
| `ARTIFACT_KIT_TICKET_KEY_PREVIOUS` | Environment only | During a rotation: move the current value here, set a new current key, remove the previous one after `ticket_seconds` |
| Tickets | Frame address only | Encrypted and authenticated; life `ticket_seconds` |

Content hashes are SHA-256 (integrity of stored bytes). Public ids are random UUIDs (v4). The kit stores no password
and no token secret.

## Logging

- Log messages are static with structured context; no ticket, key, content or title.
- `RedactTicketsProcessor` (Monolog 3, tagged `monolog.processor`) replaces anything after `/r/` that looks like a
  ticket, the router's `ticket` parameter and any bare text of a ticket's shape with `[redacted]` in the message, the
  context and the extra data of every record. **It does not look inside objects**: an exception in the context keeps its
  own message, and a formatter that prints request addresses from it needs its own rule.
- The web server's access log is outside the kit: keep `<prefix>/r/` out of it, out of your HTTP log bundle and out of
  your error reporter ([INSTALLATION.md](INSTALLATION.md#keep-the-content-path-out-of-logs-and-the-service-worker)).
- `PersonalDataCommand` prints the exported bytes (base64) to standard output on purpose; run it only where that output
  is protected.

## Permissions and exposure

- The content route is the only route outside the firewall; it answers `GET` and `HEAD` only.
- With a content site (`ARTIFACT_KIT_CONTENT_BASE_URL`), the content route answers only on that host; which must be another host than the application's
  (cookies ignore the port; the kit refuses the same host); the other routes
  must not answer there and no cookie may be valid for it (your web server and firewall).
- The administrators' list shows title, scope, kind and state, never the content.
- Scripts in HTML artifacts are off until the host sets `ARTIFACT_KIT_SCRIPTS` (owner decision O2: for project members,
  with the warning).

## Limits, DoS and timeouts

- Sizes: `max_bytes` (1 MB default, 10 MB at most).
- Rate: `content_requests_per_minute` (120) per person on the content and download routes; used-up tickets are
  refused before the count. This limit is **approximate**: Symfony's limiter runs without a lock, so parallel requests may
  pass a few more. The exact limits are those of the download gate.
- Download gate (exact, in the database, one gate row, 1 s wait): 4 loads at once per person (429), 1 at once and 3 in
  all per ticket (429), half of `ARTIFACT_KIT_DOWNLOADS_TOTAL` per artifact (503), `ARTIFACT_KIT_DOWNLOADS_TOTAL`
  overall (503), at most a quarter of `ARTIFACT_KIT_DOWNLOADS_WORKERS`.
- A hostile page that reloads its own address: the refusal is a page without scripts, so the first refusal the frame
  shows ends the artifact's code and its requests.
- Every row lock has a time limit (`transaction.lock_seconds`); the gate waits 1 second at most.

### Web server write limit

PHP cannot cut a reader who stops reading; the worker stays blocked inside the write. **Requirement:** a stalled
reader holds no PHP worker longer than `downloads.seconds` on the content route (`<prefix>/r/`), the download route
(`<prefix>/s/{scope}/a/{id}/v/{n}/download`) and, from 0.2.0, the API content route. Put a write limit of the web
server on these paths only, at or above `downloads.seconds` and below `downloads.seconds` + 30. Caddy's write timeout
is per server (listener address), not per route: use a separate listener for these paths, or accept a server-wide
value. Full examples: [INSTALLATION.md](INSTALLATION.md#web-server-write-limit).

The web server must also refuse, on the **decoded** path, everything under the content path that is not a plain ticket
address: with `%2f`, `%5c` or `..` a by-path `frame-src` let a static file of the public folder pass, also behind an
encoded letter (`/artifacts/%72/`). And it must refuse `/index.php`: `/index.php/artifacts/...` matches no path rule and
skips the write limit ([INSTALLATION.md](INSTALLATION.md#path-tricks-under-the-content-path)).

### What check-isolation verifies

`nowo:artifact-kit:check-isolation --url=<origin> [--http=1.1,2] [--wait=N] [--skip-stall]` serves its own check page
(`max_bytes` of filler, no artifact, no data) through the real web server and fails when: the content answer does not
carry exactly the headers of 4.3 (one policy, the expected one, no cookie or extra header) or is not `max_bytes` long;
`Range` or a conditional request gets anything but 200 and the full body; a load without `Sec-Fetch-Dest` gets a
redirect, or the content while `require_fetch_metadata` is on; a `document` load gets anything but 404; `%2f`, `%5c` or
`..` under the content path (also written with an encoded letter) answers 2xx or 3xx or reaches the application; the
content address behind `/index.php` reaches the application; or **a reader that stops reading still holds its worker**: for each
version of `--http` (`1.1`, `2`; `2` needs https) it stalls a reader, waits `downloads.seconds` + 30 seconds, and
requires the gate row of that ticket to show `open_until` NULL within 5 more seconds, which happens only when the
worker left the write. The command does not detect the HTTP versions your server offers; pass them all. On an `https`
address without `--http` it checks only HTTP/1.1, says that HTTP/2 was not checked and fails. Without a
passing check, no production.

## CSRF

Every POST (publish, rename, restore, trash, restore from the trash, purge, block, unblock) needs its CSRF token,
bound to the action and the artifact; a missing or wrong token answers 403 and changes nothing. The publish and rename
forms are FormKit forms with CSRF; the container needs `framework.csrf_protection`.

## Deployment requirements

1. The content route in a firewall without security; the access policy never reads the session.
2. The content path out of the access log, the HTTP log, the error reporter and the service worker.
3. The write limit and the path-trick refusal above, confirmed by a passing `check-isolation` behind the real web
   server and the outer proxy.
4. `ARTIFACT_KIT_TICKET_KEY` from a secret store; rotation through `ARTIFACT_KIT_TICKET_KEY_PREVIOUS`.
5. What the outer proxy does with the headers, `%2f` / `%5c` and slow readers is part of the check; for the first host
   it is an open point ([OPEN-POINTS.md](OPEN-POINTS.md)).

## Dependency and updates

`composer audit` runs in CI (Critical and High fail). Dependabot updates Composer, npm and GitHub Actions. The kit
needs `ext-sodium` for the tickets and `ext-xmlreader` / `ext-libxml` for the SVG checks.

## Residual risks

- **SC-001 known exceptions** (browsers do not let the kit stop them): an artifact with scripts can open WebRTC
  connections to its author and, in some browsers, to machines of the person's network; it can make the browser look
  up a server name; so its author can learn that it was opened, when, from which address and browser, and receive what
  is typed, pasted or chosen in it. After a click in it, it can take the keyboard focus, receive keys meant for the page
  around, and replace the clipboard. In some browsers it can send the tab back to an earlier page. A link opened with
  Ctrl, Shift or the middle button goes to its site, also from pages without code. It can freeze the tab in some
  browsers. The fixed warning tells the person.
- **Leaked ticket**: for `ticket_seconds`, up to three loads of one version, while that person may still see it. After
  signing out or changing "as a member", an old ticket still works for up to `ticket_seconds`.
- **Direct opening** becomes possible with `ARTIFACT_KIT_REQUIRE_FETCH_METADATA=false` (internal networks without
  HTTPS); the isolation stays.
- **Text fields the script cannot see**: one in a closed shadow root or in another frame of the host's page does not keep
  the artifact's frame inert.
- **A download answer replaced by a listener of the application** keeps its place until `downloads.seconds` + 30 seconds.
- **Pruning**: a version that was current for a time *t* can be lost about 50 × *t* after it was replaced; the last
  version current for 24 hours is kept 90 days. In 0.1.0 only a person who may publish can cause it.
- **Without the write limit**, a few slow readers stop the whole application.
- **Translations**: 8 of the 10 locales show the warning in English until a person reviews its translation (OP-9), so
  somebody who does not read English may not understand it there.

## Release security checklist (12.4.1)

Confirm before each 0.x tag and 1.0.0 in the release PR or tag note:

| # | Item | How |
| --- | --- | --- |
| 1 | SECURITY.md current | This file and [`.github/SECURITY.md`](../.github/SECURITY.md) (supported versions) |
| 2 | `.env` ignored | `.gitignore` covers `.env`; demos ship `.env.example` with placeholders only |
| 3 | No secrets in the repository | No ticket key, credential or token in code, tests, fixtures, demos or docs (test keys are made at runtime) |
| 4 | Safe configuration and recipe | Scripts off, `require_fetch_metadata` on, 1 MB, required ports fail the build, no policy that says yes |
| 5 | Input / output | UTF-8 and kind checks, SVG rules, exact identifiers, escaped bar and warning, exact content headers |
| 6 | Dependencies | `composer audit` clean (CI and before the tag) |
| 7 | No secrets in logs | Static messages, ticket redaction, no key or content in logs or events |
| 8 | Cryptography | XChaCha20-Poly1305 tickets with an environment key; `random_bytes()`; key rotation documented |
| 9 | Permissions and exposure | Content route isolation, same-404, CSRF and header tests green |
| 10 | Limits / DoS | Gate and rate tests green; `check-isolation` documented as a production gate |
| 11 | AI security audit (REQ-SEC-004) | The audit of the code (contract 9.2, repeating the list of appendix ZOG and the changes of ZOG-v) recorded with a passing grade, every blocking finding fixed |

## Reporting

Report vulnerabilities privately by e-mail to **hectorfranco@nowo.tech** or through GitHub Security Advisories of
`nowo-tech/ArtifactKitBundle`. Please do not open a public issue. See [`.github/SECURITY.md`](../.github/SECURITY.md).
