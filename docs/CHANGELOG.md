# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.1] - 2026-12-30

The browser console is silent by default. Run `assets:install` after updating. See [UPGRADING](https://github.com/nowo-tech/ArtifactKitBundle/blob/v0.1.1/docs/UPGRADING.md#to-011).

### Fixed

- **The browser console is silent by default** (REQ-ASSETS-005 rule 5): the page script reports a text field outside the
  bar through the bundle logger, and only when the page asks for diagnostics with `<html data-nowo-console="debug">` or
  `globalThis.NOWO_CONSOLE = 'debug'`. The report names the tag, the `id` and the `name` of the element, never its
  value. Nothing else changes: the frame stays locked and the bar shows its notice, with or without the switch.

## [0.1.0] - 2026-12-21

First release: one-file HTML, SVG and Markdown artifacts with versions, shown in a sandboxed frame from an isolated content route with encrypted tickets, exact headers and a download gate. See [UPGRADING](https://github.com/nowo-tech/ArtifactKitBundle/blob/v0.1.0/docs/UPGRADING.md#to-010).

First release (0.1.0): the core, the screens, the isolated content route and its guards, the StorageKit and filesystem
content stores, and the commands. The client API, the MCP operations and idempotency are planned for 0.2.0, the card
and the embed page for 0.3.0 ([ROADMAP.md](ROADMAP.md)). Design: [CONTRACT.md](CONTRACT.md) (contract draft 4, audits
ZOG and ZOG-v; code audits ZOI and ZOJ); deviations: [CONTRACT.md](CONTRACT.md#deviations-from-the-contract); open points:
[OPEN-POINTS.md](OPEN-POINTS.md).

### Added

- **Artifacts and versions**: one file per artifact (HTML, SVG or Markdown, valid UTF-8, never changed), up to
  `max_bytes` (1 MB by default, at most 10 MB). The kind is decided from the bytes (`KindDetector`); SVG must be
  well-formed XML without `DOCTYPE`, entities, a non-UTF-8 `encoding`, `link` or `meta` in any namespace
  (`SvgChecker`); component source (outside fenced code) and binary data are refused; Markdown needs the host's
  `ArtifactMarkdownRendererInterface`. Titles come from the form (at most 200 characters).
- **Publishing and conflict**: bytes stored before the transaction, outside any lock, and expired if the transaction
  fails (only what that request stored); `baseVersion` compared under the artifact's row lock, `409 version_conflict`
  with the current number and nothing saved. Rename carries the title that was read (`409` when it changed). Restore
  creates a new version with the same content reference and asks no store or plan limit. A reference is expired only
  after the commit and only when no version uses it, read again under the row lock.
- **Pruning** (`PruningRule`): a version current for 24 hours or more is protected for 90 days after it was replaced;
  of the others 50 stay, token-made and shortest-time-as-current first; the 10 newest and the current one never go;
  about 141 versions at most; no publish is refused for the count.
- **Trash, purge, block**: trash and restore from the trash, purge (rows, then bytes), the trash timer (`trash_days`,
  daily command, never a blocked artifact); block and unblock by an instance administrator, without opening the
  artifact; a blocked artifact is hidden from the scope's list and trash, gives 404 everywhere and cannot be purged.
  Every write re-checks scope, deleted, blocked and permission under the row lock.
- **Content route** `GET|HEAD <prefix>/r/{ticket}` (`ContentController`, `ContentIsolationSubscriber`,
  `ContentHeaders`, `ContentSender`, `FixedPages`): cookies, the `Cookie` header, `HTTP_COOKIE` and `$_COOKIE` removed
  and the security token set to null before any other listener and again at the end, decided on the decoded path and on
  the matched controller (an encoded letter, a final slash, `/index.php/...`, a base path or an import prefix get the
  fixed 404); a started session gives a plain 500; only the headers of contract 4.3 leave (`Set-Cookie`, `Link`, `Refresh`, report and CORS headers removed); a
  policy changed by another listener (the Web Profiler, a policy of the application) is put back with a log warning, a
  response that is not the kit's gives a plain 500; `Sec-Fetch-Dest` decides (`iframe`: content; `document`: redirect to
  the page; otherwise the fixed "open it from its page" page, never a redirect); `Range` and conditional requests get
  200 and the full body; exactly the stored size is sent, or the download is cut; every error page has a policy
  without scripts. Scripts in HTML only with `ARTIFACT_KIT_SCRIPTS`.
- **Tickets** (`TicketCodec`, `TicketKeyring`): XChaCha20-Poly1305 with a format byte and a fixed label as associated
  data; artifact, version, scope, subject, view context, purpose and time; `ticket_seconds` (10 to 120, default 60)
  plus 5 seconds; current and previous key from the environment; the access policy asked again at the route; every
  failure is the same 404.
- **Download gate** (`DbalDownloadGate`): one short transaction on the gate row (1 second wait, then "busy"); 4 loads
  at once per person, 1 at once and 3 in all per ticket (counted again under the lock after a plain-read shortcut),
  half of the total per artifact, `ARTIFACT_KIT_DOWNLOADS_TOTAL` overall; places freed at the end of a download or
  `downloads.seconds` + 30 seconds after a crash. Content rate per person (`content_requests_per_minute`, default 120).
- **Download route**: `application/octet-stream`, `attachment`, a cleaned file name with the extension of the kind,
  `sandbox`, `nosniff`, through the same gate; `HEAD` frees its place at once.
- **Pages** (UiKit scaffolds, FormKit forms, CSRF on every change, usable without JavaScript): list, viewer (bar,
  fixed warning, versions panel, "Enter the content", skip and back links, reload and open-in-browser links), own
  window, publish new, publish a version (conflict choices with JavaScript; without it, the form asks for the file
  again), rename, trash, administrators' list with block and unblock. The viewer sends a second
  `Content-Security-Policy` (`frame-src <content path>; frame-ancestors 'none'`) at priority -1300,
  `Cache-Control: no-store, private` and `Referrer-Policy: no-referrer`, and adds that policy again when a later
  listener removed it. It makes a frame and a ticket only when its request says `Sec-Fetch-Dest: document`.
- **Administrators' pages** behind the `security` node (`access_roles`, `ROLE_ADMIN` by default; `access_checker`;
  `allow_unauthenticated`), besides the access policy; a refusal is a 404. Lists say whether there is a next page, never
  a total.
- **Twig function** `nowo_artifact_kit_frame(frame)`: the bar, the fixed warning (author name at most 80 characters,
  no line breaks or direction marks, inside `<bdi>`) and the sandboxed, initially `inert` frame, built in PHP.
- **Page script** (`artifact-kit.js`, TypeScript, Vite IIFE): stops every `message` event from the frame, focus guard
  (inert until the pointer enters or "Enter the content"), keeps the frame inert while a text field exists outside the
  bar (by the browser's own type, also in open shadow roots) and logs the element with `console.warn`, sets the frame address only on the page's own path, service-worker
  hint, publish conflict choices; the REQ-ASSETS-005 "script loaded" line with a build id and the quiet switch.
- **Ports**: scope resolver, access policy, content store and page address (required: the container does not build
  without them); view context, person directory, subject key resolver, storage limits and Markdown renderer
  (optional, with safe defaults). Settings through `ArtifactKitSettingsProviderInterface` (REQ-RUNTIME-004).
- **Content stores**: `StorageKitContentStore` (StorageKit >= 2.2.3; context `artifact_kit` that nobody can read
  through StorageKit's own route; reads through `FileReader` / `StorageConnection::readRange()`, never the delivery
  path; `keep()` as StorageKit references) and `FilesystemContentStore` (for one server; atomic rename after size and SHA-256 checks,
  streamed reads; the daily command removes partial files and empty directories of a crash).
- **Events** after the commit: `ArtifactPublished` (also for a restore: replaced version, channel, actor, token id,
  `firstByThisToken`, `previousAuthorKey`, `contentAuthorKey`, `replacedOtherAuthor`, `kindChanged`, `restoredFrom`),
  `ArtifactRenamed`, `ArtifactTrashed`, `ArtifactRestoredFromTrash`, `ArtifactBlocked`, `ArtifactUnblocked`,
  `ArtifactPurged`. No title and no content.
- **Commands**: `nowo:artifact-kit:check-isolation` (headers, `Range`, `Sec-Fetch-Dest`, path tricks, the ways around the
  web server's rules (encoded path, `/index.php`) and a stalled reader per HTTP version, `--http=1.1,2`; on `https`
  without `--http` it fails because HTTP/2 was not checked), `nowo:artifact-kit:maintain` (daily keep, expire, trash timer, forget),
  `nowo:artifact-kit:generate-key`, `nowo:artifact-kit:personal-data export|erase`.
- **Concurrency** (REQ-RUNTIME-003): `DbalWriteRunner` on transaction-doctrine's write unit and
  `DoctrineTransactionRunner::forConnection()`, row locks with time limits on MySQL, MariaDB and PostgreSQL, replays,
  `CONFLICT_001` / `CONFLICT_002` with `X-Conflict-Code` (409).
- **Storage**: four tables (`artifact_kit_artifact`, `artifact_kit_version`, `artifact_kit_open_read`,
  `artifact_kit_gate`, prefix `nowo_`), read-only XML or attribute mapping, binary NO PAD key columns on MySQL and
  MariaDB, DBAL writes only.
- **Privacy**: export (title, dates, numbers, bytes of each version the person published) and erasure (author,
  creator, deleted by, blocked by, token label and download rows; the artifacts stay, and the pages show "Unknown
  person" in place of the name).
- **Monolog processor** `RedactTicketsProcessor`: tickets become `[redacted]` in the texts of every record (addresses, the
  router's `ticket` parameter, bare tickets), not inside objects such as an exception.
- **Translations**: domain `NowoArtifactKitBundle`, 10 locales; the three warning texts are English in `de`,
  `fr`, `it`, `pt`, `nl`, `ca`, `eu` and `gl` (marked `lang="en"`) until a person reviews their translation.
- **Docs and tooling**: the documentation set, Spec Kit baseline (`specs/001-baseline`), Flex recipe, CI (PHP and
  Symfony matrix, databases, PHPStan max with the FrankenPHP rulesets, Deptrac, Igor, Rector, CS, translations,
  PHPDoc), 100 % PHP and TS coverage.
