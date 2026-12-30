# Feature Specification: ArtifactKitBundle baseline

**Feature Branch**: `001-baseline`
**Created**: 2026-12-21
**Status**: Baseline of release 0.1.0 (core, screens, isolated content route, StorageKit and filesystem stores, demo)
**Input**: "ArtifactKitBundle: contract and threat model, draft 4" (owner decisions O1-O4, audits ZOG and ZOG-v), mapped
in [`docs/CONTRACT.md`](../../docs/CONTRACT.md) with the 0.1.0 deviations, and the 0.1.0 source tree.

Related: [`docs/SPEC-DRIVEN-DEVELOPMENT.md`](../../docs/SPEC-DRIVEN-DEVELOPMENT.md),
[`docs/CONFIGURATION.md`](../../docs/CONFIGURATION.md), [`docs/USAGE.md`](../../docs/USAGE.md),
[`docs/SECURITY.md`](../../docs/SECURITY.md), [`docs/CONCURRENCY.md`](../../docs/CONCURRENCY.md),
[`docs/OPEN-POINTS.md`](../../docs/OPEN-POINTS.md), [`plan.md`](plan.md), [`tasks.md`](tasks.md),
[`code-inventory.md`](code-inventory.md).

## Summary

ArtifactKitBundle lets the people of a Symfony application publish one-file **artifacts** (HTML, SVG or Markdown, made
by hand or by an AI) and show them to the others **without the artifact reaching the viewer's account**: the bytes are
served only from a content route with no session and no user, inside a sandboxed frame with an opaque origin, exact
headers and a fixed warning. The host owns scopes, permissions, people and storage through ports
(`Nowo\ArtifactKitBundle\Domain\Port\*`); the kit owns artifacts, versions, the trash, blocking, tickets, the download
gate and the pages. The configuration root is `nowo_artifact_kit` (strict); environment-only settings are
`ARTIFACT_KIT_*`. Main surfaces in 0.1.0: `ArtifactOperations`, `ContentGateway`, the routes of type
`nowo_artifact_kit` (pages under `<prefix>/s/{scope}/…`, `<prefix>/admin`, content `<prefix>/r/{ticket}`), the Twig
function `nowo_artifact_kit_frame()`, the page script, the commands `nowo:artifact-kit:{generate-key,check-isolation,
maintain,personal-data}`, the tables `<prefix>artifact_kit_{artifact,version,open_read,gate}` (DBAL writes, read-only
mapping). The client API, MCP and idempotency are 0.2.0; the card and embed page 0.3.0; links for people outside 0.4.0
([`docs/ROADMAP.md`](../../docs/ROADMAP.md)).

## User scenarios

### US-01 — Publish an artifact (Priority: P1)

- **Given** a person the policy allows `publish` in a scope, **when** they upload a valid UTF-8 HTML, SVG or Markdown
  file up to `max_bytes` with a title, **then** the artifact is created with version 1, the bytes unchanged, the kind
  detected from the bytes, and `ArtifactPublished` is dispatched after the commit.
- **Given** binary data, invalid UTF-8, component source, an SVG with a `DOCTYPE`, an entity, a non-UTF-8 encoding or a
  `link` / `meta` element, or a file over the limit or the host's storage limit, **then** nothing is saved and the page
  says why (413, 415, 422 or 429).
- **Given** the store or the write fails, **then** only what this request stored is expired.

### US-02 — View an artifact safely (Priority: P1)

- **Given** a person allowed to `view`, **when** they open the viewer as a document, **then** the page shows the bar, the
  fixed warning and a frame `sandbox` without `allow-same-origin`, whose address carries an encrypted ticket for
  `ticket_seconds`, and the page carries a second policy that allows frames only from the content path.
- **When** the frame loads the ticket, **then** the content route answers with no session and no user, the exact
  headers of contract 4.3, exactly the stored bytes, 200 only (no 206 / 304), through the download gate.
- **Given** an expired, forged, other-key, used-up, refused, trashed or blocked ticket, **then** the same 404, byte for
  byte; a `document` load redirects to the page; a missing `Sec-Fetch-Dest` gets a fixed page, never a redirect.
- **Given** a text field outside the bar, **then** the frame stays inert and the bar offers the own window.

### US-03 — Versions and conflicts (Priority: P1)

- **Given** the current version `n`, **when** a person publishes with base `n`, **then** version `n+1` is current and
  the old versions are pruned by the rule of contract 3.3.
- **Given** a stale base, **then** 409 `version_conflict` with the current number; with JavaScript the file is kept and
  three choices offered.
- **When** a person restores version `k`, **then** a new version points at the same bytes, with no size limit asked.
- **Given** a lock conflict that survives the replays, **then** 409 with `X-Conflict-Code`.

### US-04 — Rename, trash, purge (Priority: P2)

- Rename carries the title that was read (409 if it changed); trash hides the artifact; restore from the trash brings
  it back; purge removes it and expires its bytes; the trash is purged after `trash_days`.

### US-05 — Block (Priority: P1)

- **Given** a person who passes the `security` node (`ROLE_ADMIN` by default) and whom the policy allows `block` (an
  instance administrator), **when** they block an artifact from the
  administrators' list without opening it, **then** it gives 404 everywhere and cannot be purged until unblocked.
- **Given** a person who fails the `security` node, **then** the administrators' pages are the same 404 as an unknown page.

### US-06 — Integrate through ports (Priority: P1)

- **Given** a host without one of the four required ports, **then** the container build fails with a clear message.
- **Given** the StorageKit adapter, **then** bytes are stored and read through StorageKit's connection-level stream
  with the kit's own file context, which StorageKit's own route refuses.

### US-07 — Survive slow readers (Priority: P1)

- **Given** the download limits, **then** the fifth load of a person is 429, the second at once of a ticket 429, more than
  half of the total for one artifact 503, more than the total 503; a place is freed when the load ends or
  `downloads.seconds` + 30 s after it started.
- **Given** the web server and the outer proxy, **when** `check-isolation` runs, **then** it passes only if a stalled
  reader frees its worker within `downloads.seconds` + 30 s for every HTTP version tested, and every header, range and
  path check passes.

### US-08 — Personal data (Priority: P2)

- Export prints every version a person published with its bytes; erasure removes the person's keys and download rows
  and keeps the artifacts.

## Functional requirements

| ID | Requirement |
| --- | --- |
| FR-BUNDLE-001 | Bundle class, strict configuration tree with validated defaults, environment-only settings validated on first use, prepend of Doctrine mapping, Twig namespace, asset package and FormKit profile. |
| FR-BUNDLE-002 | Service wiring for standard and DDD hosts; the required-ports pass; defaults for the optional ports. |
| FR-SETTINGS-001 | Settings provider port (REQ-RUNTIME-004); settings read on every use. |
| FR-MODEL-001 | Value objects validated in constructors; exact identifiers (binary NO PAD, `===`; REQ-SEC-006). |
| FR-ACCESS-001 | Access guard: the policy decides, only `true` allows, fail closed, same 404 / 403 / 503 mapping. |
| FR-PUBLISH-001 | Publishing: UTF-8, kind detection, SVG rules, sizes, storage limits, store before the transaction, expire on failure. |
| FR-VERSION-001 | Versions, base-version conflicts, restore with the same reference, rename with the title read, pruning rule. |
| FR-TRASH-001 | Trash, restore from the trash, purge, timed purge, block and unblock, administrators' list. |
| FR-EVENT-001 | `ArtifactPublished` and the six state events after the commit, without title or content. |
| FR-TICKET-001 | Encrypted tickets (XChaCha20-Poly1305), current and previous key, life, three starts, purpose, key generator. |
| FR-CONTENT-001 | Content route: isolation of cookies, session and user; `Sec-Fetch-Dest` routing; exact headers; full body only; fixed pages; separate content site; header allow-list and policy guard. |
| FR-GATE-001 | Download gate and rate limit: exact limits in the database, gate row, 1 s wait, places freed at the end. |
| FR-PAGE-001 | Pages on UiKit: list, viewer, own window, download, publish, rename, trash, administrators' list; second policy on the viewer; frame from a Twig function; page script (messages, focus guard, text fields, frame address, service-worker hint, conflict choices, console line). |
| FR-STORE-001 | Content store port; filesystem adapter; StorageKit adapter with its file context. |
| FR-CONC-001 | Write units with replays, row locks with time limits, conflict codes `CONFLICT_001` / `CONFLICT_002` (REQ-RUNTIME-003). |
| FR-STORAGE-001 | DBAL tables with read-only ORM mapping, table prefix, binary NO PAD keys on MySQL / MariaDB. |
| FR-OPS-001 | Console commands: `generate-key`, `check-isolation` (with its probe), `maintain`. |
| FR-PRIVACY-001 | Export and erasure of a person; ticket redaction from logs. |
| FR-I18N-001 | Translations of the pages, the warning and the fixed pages in 10 locales (domain `NowoArtifactKitBundle`). |

## Key entities

- **Artifact**: one published HTML, SVG or Markdown file of a scope, with its title, blocking state and trash state.
- **Version**: the stored bytes of an artifact at one version number.
- **Ticket**: the encrypted, short-lived address of the content route.
- **Tables**: `<prefix>artifact_kit_{artifact,version,open_read,gate}`.

## Assumptions

- The host application provides the required ports: it owns scopes, permissions, people and storage.
- The web server and the host application leave the headers of the content route as the kit sends them (`check-isolation` verifies the isolation).
- The `ARTIFACT_KIT_*` settings, including the secret keys, come from the environment.

## Success criteria

- **SC-001**: PHPUnit 100 % line coverage of `src/`; database suite on SQLite, MySQL 8.4 and 9.7, MariaDB 11.4 and PostgreSQL 17.
- **SC-002**: Vitest 100 % coverage of the page script's TypeScript.
- **SC-003**: PHPStan max with the FrankenPHP rulesets, Deptrac 0 violations, Igor clean.
- **SC-004**: Demo e2e in Chromium, Firefox and WebKit: every attempt of the hostile fixtures blocked; the isolation fails with
  `frame-src` missing or `'self'`.
- **SC-005**: `check-isolation` passes against the demo's web server.
- **SC-006**: **154/154** files under `src/` mapped in [`code-inventory.md`](code-inventory.md) (`git ls-files src`).

## Validation

```bash
composer qa                 # code style check and tests
composer phpstan
composer deptrac
composer test-coverage
make release-check          # full pre-release gate (Docker)
bin/console nowo:artifact-kit:check-isolation   # in the host application or the demo
git ls-files src | wc -l    # must equal the inventory total
```

## Non-goals

An editor, a compiler, multi-file artifacts, a data store for artifacts, a bridge to the host page (O1); the client API,
the embed page and links for people outside in 0.1.0.
