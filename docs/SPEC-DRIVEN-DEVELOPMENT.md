# Spec-driven development

This document is the single entry point for **what ArtifactKitBundle guarantees**, **how it is proven** and **which
`REQ-*` anchors** the Makefile and CI carry. There is no separate executable spec language: **PHPUnit**, **PHPStan**
and **Deptrac** are the normative proof alongside the prose.

## Table of contents

- [Layers kept in sync](#layers-kept-in-sync)
- [User stories](#user-stories)
- [Bundle functional scope](#bundle-functional-scope)
- [Validating the functional spec](#validating-the-functional-spec)
- [Requirement identifiers](#requirement-identifiers)
- [Contributor workflow](#contributor-workflow)
- [Relationship to Engram](#relationship-to-engram)
- [GitHub Spec Kit](#github-spec-kit)
- [See also](#see-also)

## Layers kept in sync

| Layer | Role | Where |
| --- | --- | --- |
| Design contract | Map from the contract (draft 4: data model, content route, ports, threats and warning, screens, tests, releases) to the code and the tests; the 0.1.0 deviations | [CONTRACT.md](CONTRACT.md), [OPEN-POINTS.md](OPEN-POINTS.md) |
| GitHub Spec Kit baseline | Feature spec (user scenarios, `FR-*`, `SC-*`, non-goals) and the 100 % code inventory of `src/` | [`specs/001-baseline/spec.md`](../specs/001-baseline/spec.md), [`specs/001-baseline/code-inventory.md`](../specs/001-baseline/code-inventory.md), manual in [SPEC-KIT.md](SPEC-KIT.md) |
| Product behaviour | What integrating applications may rely on | [USAGE.md](USAGE.md), [CONFIGURATION.md](CONFIGURATION.md), [INSTALLATION.md](INSTALLATION.md), [TEMPLATES.md](TEMPLATES.md), [SECURITY.md](SECURITY.md), [PRIVACY.md](PRIVACY.md), [CONCURRENCY.md](CONCURRENCY.md) |
| Traceability anchors | Stable `REQ-*` ids in the Makefile and CI, so PRs and issues can cite tooling behaviour | [Requirement identifiers](#requirement-identifiers) |
| Change management | Consumer-facing deltas | [CHANGELOG.md](CHANGELOG.md), [UPGRADING.md](UPGRADING.md), [RELEASE.md](RELEASE.md) |

Every change that adds, moves or removes a source file updates the baseline spec, the code inventory and the integrator
docs in the same pull request.

## User stories

| ID | Story | Scope | Integrator docs |
| --- | --- | --- | --- |
| US-01 | **As a** member of a scope, **I want** to publish an HTML, SVG or Markdown file as an artifact **so that** the others can see it in the application. | Publish, kind detection, SVG rules, sizes, storage limits | [USAGE.md](USAGE.md#the-pages) |
| US-02 | **As a** viewer, **I want** to open an artifact made by someone else without it reaching my account, my session or the page around **so that** viewing it is safe. | Content route, tickets, exact headers, sandbox, second policy, focus guard, warning | [SECURITY.md](SECURITY.md), [TEMPLATES.md](TEMPLATES.md) |
| US-03 | **As an** author, **I want** versions, restore and a clear conflict when someone published meanwhile **so that** I never overwrite another person's work by accident. | Base version, 409 with choices, restore, pruning, `ArtifactPublished` | [USAGE.md](USAGE.md#events), [CONCURRENCY.md](CONCURRENCY.md) |
| US-04 | **As a** scope manager, **I want** to rename, trash, restore from the trash and purge **so that** the list stays useful. | Trash days, purge, events | [USAGE.md](USAGE.md#the-pages) |
| US-05 | **As an** instance administrator, **I want** to block an artifact without opening it **so that** a harmful one stops everywhere at once. | Block / unblock, administrators' list, same 404 | [USAGE.md](USAGE.md#actions-the-policy-is-asked-about) |
| US-06 | **As an** integrator, **I want** to plug in my scopes, permissions, people and storage through ports (standard or DDD) **so that** the kit follows my rules. | Ports, required-port check, StorageKit and filesystem stores | [USAGE.md](USAGE.md#ports), [INSTALLATION.md](INSTALLATION.md) |
| US-07 | **As an** operator, **I want** a few slow readers never to stop the application, and a command that proves it behind my web server **so that** I can go to production safely. | Download gate, write limit, `check-isolation` | [INSTALLATION.md](INSTALLATION.md#web-server-write-limit) |
| US-08 | **As a** data protection officer, **I want** export and erasure of a person **so that** I can answer access and erasure requests. | `personal-data export` / `erase`, retention | [PRIVACY.md](PRIVACY.md) |

## Bundle functional scope

**Goal:** one audited implementation of "show a file made by someone else, safely" for Symfony applications: publish,
versions, view in an isolated frame, trash and block, while the host keeps its scopes, permissions and people.

**In scope (0.1.0):** contract sections 3 to 6 (data model, publishing, versions and pruning, trash, block and purge,
personal data, events; the content route with tickets, exact headers and the download gate; the ports; the warning),
the screens of section 8 on UiKit, the StorageKit and filesystem stores, the console commands, translations.

**Explicit non-goals (O1):** an editor, a compiler, artifacts of several files, a data store for artifacts, a bridge to
the host page. Later releases: the client API, MCP and idempotency (0.2.0), the card and embed page (0.3.0), links for
people outside (0.4.0) ([ROADMAP.md](ROADMAP.md)).

**Not in the Packagist API:** `tests/`, `demo/`, `specs/`, `.specify/`, `.cursor/` (excluded from the archive). The demo
is illustrative only.

## Validating the functional spec

```bash
make test-coverage-100   # PHPUnit (Unit, Integration, Database on SQLite) + 100 % of src/
make test-with-db        # Database suite on MySQL 8.4 and 9.7, MariaDB 11.4 and PostgreSQL 17 (REQ-TEST-005)
make phpstan igor        # PHPStan level max + FrankenPHP worker rulesets, Igor worker-state audit
composer deptrac         # layer rules (REQ-ARCH-002)
composer qa              # cs-check + test
make qa                  # the same in the container
make release-check       # the whole pre-release chain
```

Coverage floor: **100 %** of `src/` and of the page script's TypeScript (`pnpm test:coverage`). Any behaviour change
ships with tests under `tests/` (and `*.test.ts` for the script).

## Requirement identifiers

| `REQ-*` | Where | Meaning |
| --- | --- | --- |
| REQ-MAKE-001 / 002 | `Makefile` (`help`, `ensure-up`, `release-check`) | Standard targets, sequential release chain |
| REQ-MAKE-007 | `Makefile` `down-dev` | Stop without removing volumes |
| REQ-MAKE-008 | `Makefile` `update-deps` | Bundle then demo dependency updates (optional monorepo include) |
| REQ-MAKE-010 | `Makefile` `COMPOSE_BIN` | Docker Compose V2 first |
| REQ-MAKE-004 / REQ-I18N-002 | `Makefile` `validate-translations` | YAML syntax and key parity of the locales |
| REQ-TEST-003 / 006 | `Makefile` `test-coverage-100`, `coverage-check` | 100 % gate |
| REQ-TEST-005 | `Makefile` `test-with-db`, `test-coverage-with-db` | Database suite on a server |
| REQ-TEST-011 | `Makefile` `demo-smoke`; CI "Demo smoke" | Demo boots, HTTP 200 |
| REQ-DEMO-013 | `Makefile` `test-e2e`, `demo-screenshots`; `e2e.yml` | Playwright e2e and README screenshots |
| REQ-CS-001 | `Makefile` `validate-phpdoc` | PHPDoc on every class and public method |
| REQ-CS-008 | `Makefile` `igor` | Igor worker-state audit |
| REQ-ARCH-002 | `deptrac.yaml`, `composer deptrac` | Layer dependencies |
| REQ-TWIG-004 / 005 | `Makefile` `check-twig-extra`, `check-no-raw-html-form` | Twig Extra in Twig demos; no raw form tags |
| REQ-REL-003 | `Makefile` `check-open-prs` | No open PRs left at release |
| REQ-GIT-001 | `Makefile` `setup-hooks`, `check-no-cursor-coauthor`, `strip-cursor-coauthor-from-history`; CI job "Git history" | No agent co-author trailers |
| REQ-RUNTIME-003 | CI job "Databases" | Real-database concurrency suite |

When scripted behaviour changes, update the matching anchor comment and this table in the same pull request.

## Contributor workflow

1. **Clarify** the behaviour against [CONTRACT.md](CONTRACT.md) and the baseline spec (add or adjust `US-*`, `FR-*`,
   `SC-*` first).
2. **Implement with tests**: a failing test first where practical; keep the 100 % gate, PHPStan, Deptrac, Igor and
   the TypeScript tests green.
3. **Anchor scripts**: tooling changes keep or add their `REQ-*` comment.
4. **Ship integrator docs**: USAGE / CONFIGURATION / SECURITY / PRIVACY / CHANGELOG / UPGRADING whenever behaviour or
   configuration changes; refresh `specs/001-baseline/code-inventory.md` when `src/` files change.

## Relationship to Engram

[ENGRAM.md](ENGRAM.md) covers the organisation-wide plane (Engram MCP memory, `.cursor/mcp.json`, checklist hygiene).
This document covers the product plane (behaviour and traceability). Neither replaces the other; Engram points here
for local `REQ-*` traceability.

## GitHub Spec Kit

The repository is initialised for GitHub Spec Kit (`specify init --here --force --integration cursor-agent --script
sh`; `.specify/`, Cursor Agent skills in `.cursor/skills/speckit-*`). The full manual (install, initialise, navigate
`.specify/` vs `specs/`, skills) is [SPEC-KIT.md](SPEC-KIT.md). The baseline lives in
[`specs/001-baseline/`](../specs/001-baseline/): `spec.md` (scenarios, requirements, success criteria) and
`code-inventory.md` (every file of `src/` mapped to `FR-*`). Keep the inventory aligned with `src/` in every pull
request that adds, moves or removes a source file.

## See also

- [GitHub Spec Kit](SPEC-KIT.md) · [Baseline spec](../specs/001-baseline/spec.md)
- [Usage](USAGE.md) · [Configuration](CONFIGURATION.md) · [Installation](INSTALLATION.md)
- [Contributing](CONTRIBUTING.md) · [Release](RELEASE.md)
- [Demo with FrankenPHP](DEMO-FRANKENPHP.md) · [FrankenPHP worker audit](FRANKENPHP-WORKER-AUDIT.md)
