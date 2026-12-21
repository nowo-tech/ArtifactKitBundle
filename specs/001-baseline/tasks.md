# Tasks: ArtifactKitBundle baseline (0.1.0)

**Input**: [`spec.md`](spec.md), [`plan.md`](plan.md), [`docs/CONTRACT.md`](../../docs/CONTRACT.md)

Legend: `[x]` done in the 0.1.0 branch, `[ ]` still open.

## Phase 1: Foundation

- [x] T001 Domain models, records, content source / stream, exceptions, events (FR-MODEL-001, FR-EVENT-001)
- [x] T002 Host ports and internal ports (FR-ACCESS-001, FR-BUNDLE-002)
- [x] T003 Configuration tree, environment settings, settings provider (FR-BUNDLE-001, FR-SETTINGS-001)
- [x] T004 Required-ports pass and defaults for optional ports (FR-BUNDLE-002)

## Phase 2: Data and operations

- [x] T010 Tables, read-only mapping, binary NO PAD keys, table prefix (FR-STORAGE-001)
- [x] T011 DBAL write runner with replays, lock time limits and conflict codes (FR-CONC-001)
- [x] T012 Publishing: UTF-8, kind, SVG rules, sizes, storage limits, store before the transaction (FR-PUBLISH-001)
- [x] T013 Versions, base-version conflicts, restore, rename, pruning (FR-VERSION-001)
- [x] T014 Trash, restore from the trash, purge, timed purge, block, unblock (FR-TRASH-001)

## Phase 3: Content route

- [x] T020 Tickets and key generator (FR-TICKET-001)
- [x] T021 Content route, isolation subscriber, exact headers, fixed pages, separate content site (FR-CONTENT-001)
- [x] T022 Download gate and rate limit (FR-GATE-001)

## Phase 4: Pages

- [x] T030 Pages on UiKit, FormKit forms, CSRF actions, exception mapping (FR-PAGE-001)
- [x] T031 Frame Twig function, second policy on the viewer (FR-PAGE-001)
- [x] T032 Page script with Vitest at 100 % (FR-PAGE-001)
- [x] T033 Translations in 10 locales (FR-I18N-001)

## Phase 5: Stores and operations

- [x] T040 Filesystem store and StorageKit adapter with its file context (FR-STORE-001)
- [x] T041 `generate-key`, `check-isolation`, `maintain`, `personal-data` (FR-OPS-001, FR-PRIVACY-001)
- [x] T042 Monolog ticket redaction (FR-PRIVACY-001)

## Phase 6: Demo, docs, release

- [x] T050 Demo on FrankenPHP worker mode with the write limit and the path-trick refusal
- [x] T051 Hostile fixtures and the Playwright isolation suite green in Chromium, Firefox and WebKit (contract 9.1 tests 1-4)
- [ ] T052 README screenshots (`make demo-screenshots`)
- [x] T053 Documentation set, contract map, open points
- [x] T054 Two-connection race tests and a flat-memory worker test (contract 9.1)
- [ ] T055 Warning texts reviewed in `de`, `fr`, `it`, `pt`, `nl`, `ca`, `eu`, `gl` (0.1.0 shows the English text there, OP-9)
- [ ] T056 Real devices: Safari, iPhone, iPad, Android, touch, password managers
- [x] T057 REQ-SEC-004 audit of the code (contract 9.2) with every blocking finding fixed
- [ ] T058 Tag 0.1.0 ([`docs/RELEASE.md`](../../docs/RELEASE.md))
