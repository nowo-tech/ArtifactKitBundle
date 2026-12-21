# Implementation Plan: ArtifactKitBundle baseline (0.1.0)

**Branch**: `001-baseline` | **Date**: 2026-12-21 | **Spec**: [`spec.md`](spec.md)

## Summary

Build release 0.1.0 of the contract (draft 4, section 9.2): the core (sections 3 to 6), the screens of section 8, the
StorageKit adapter and the hostile fixture, as a Symfony bundle that works in FrankenPHP worker mode without a kernel
reset. Contract-to-code map and deviations: [`docs/CONTRACT.md`](../../docs/CONTRACT.md).

## Technical context

| Item | Choice |
| --- | --- |
| Language | PHP >= 8.2 (`ext-sodium`, `ext-xmlreader`, `ext-libxml`); TypeScript for the page script |
| Framework | Symfony 7.4 / 8.x (AbstractBundle), Twig, UiKit pages, FormKit forms |
| Storage | Doctrine DBAL 3/4 on the host's connection; ORM mapping read-only for schema tools; SQLite, MySQL 8.4 / 9.7, MariaDB 11.4, PostgreSQL 17 |
| Transactions | `nowo-tech/transaction-contract` and `transaction-doctrine` (write units, replays, conflict codes) |
| Content bytes | Host port; StorageKit (connection-level `readStream`) or filesystem adapters shipped |
| Cryptography | libsodium XChaCha20-Poly1305 tickets |
| Tests | PHPUnit (Unit, Integration, Database), Vitest (jsdom), Playwright in the demo |
| Quality | PHPStan max + FrankenPHP rulesets, Deptrac, Rector, PHP-CS-Fixer (PER-CS), Igor |
| Runtime | FrankenPHP worker mode, kernel kept alive and not reset |

## Constitution check

See [`.specify/memory/constitution.md`](../../.specify/memory/constitution.md): host-owned decisions through ports, the
content route never sees a session or a user, fixed headers not configurable, exact identifiers, worker-safe services,
DBAL writes in short write units, 100 % coverage, English docs.

## Structure

```text
src/Domain            models, records, ports, events, exceptions (no framework types)
src/Application       operations, content gateway, tickets, settings, access guard, content checks, pruning
src/Infrastructure    DBAL repository, gate, write runner, Doctrine mapping, filesystem store, defaults
src/Infrastructure/Symfony  controllers, subscribers, forms, routing, Twig, commands, probe, DI
src/Bridge            StorageKit store, Monolog redaction
src/Resources         assets (TS/CSS), public (built), Doctrine XML, translations, views
tests/                Unit, Integration (Web, Console, DI, Probe, Store, Dbal, Smoke), Database
demo/symfony8         FrankenPHP worker demo, Caddy write limit, hostile fixtures, Playwright
```

## Phases

1. Domain and ports, configuration tree, settings, required-ports pass.
2. Tables, repository, write runner, publishing and versions, pruning, trash and block, events.
3. Tickets, content route, isolation and page-policy subscribers, fixed pages, download gate.
4. Pages on UiKit, FormKit forms, frame Twig function, page script with its tests.
5. Stores (filesystem, StorageKit), commands (`generate-key`, `check-isolation`, `maintain`, `personal-data`).
6. Demo with the write limit and the hostile fixtures; docs; REQ-SEC-004 audit before the tag (ZOI, ZOJ).

## Risks

- The isolation depends on the web server and the outer proxy (write limit, path tricks, headers): `check-isolation` is
  the production gate ([`docs/OPEN-POINTS.md`](../../docs/OPEN-POINTS.md)).
- Browser behaviour (SC-001 exceptions) changes over time: the warning tells the person; the e2e suite runs three
  engines.
