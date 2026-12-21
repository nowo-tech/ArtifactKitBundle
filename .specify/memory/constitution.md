# ArtifactKitBundle Constitution

## Core Principles

### I. Documented integrator contract
Product behaviour lives in `docs/CONTRACT.md` (the map of "ArtifactKitBundle: contract and threat model, draft 4",
owner decisions O1-O4, audits ZOG and ZOG-v, plus the 0.1.0 deviations), `docs/OPEN-POINTS.md`, `specs/001-baseline/spec.md`, `docs/SPEC-DRIVEN-DEVELOPMENT.md` and the integrator docs (`USAGE.md`,
`CONFIGURATION.md`, `SECURITY.md`, `PRIVACY.md`). The code is the reference for
0.1.0; demos are illustrative unless promoted in the spec.

### II. Spec-first, test-proven
PHPUnit, PHPStan (level max, FrankenPHP rulesets) and Deptrac are the mechanical proof. Behavioural changes require
tests; the coverage of `src/` and of the page script's TypeScript stays at 100 %.

### III. 100% code inventory traceability
Every production file under `src/` appears in `specs/001-baseline/code-inventory.md` with a semantic requirement id.
New, moved or removed files update the inventory in the same pull request.

### IV. Cursor + Spec Kit
GitHub Spec Kit is initialized with **Cursor Agent** (`cursor-agent`, scripts `sh`). Skills live in
`.cursor/skills/speckit-*`.

### V. Symfony compatibility
Follow the PHP (`>=8.2 <8.7`) and Symfony (`^7.4 || ^8.0`) ranges of `composer.json` and the README badges.

### VI. Standard by default, DDD opt-in
Works in a standard Symfony project (ports as plain services, filesystem or StorageKit store, default subject resolver)
and in a strict DDD / hexagonal host (ports in its infrastructure layer, XML mapping, own entity manager). Public
contracts are interfaces, enums and value objects without Symfony, Doctrine or HTTP types; layers are checked by
Deptrac. The kit never ships an access policy that says yes: the host decides, and fails closed.

### VII. Isolation is not configurable
An artifact is hostile by assumption. Its bytes are served only by the content route, which removes cookies, the
session and the user, answers with exactly the headers of contract 4.3 (`sandbox` without `allow-same-origin`, no
network), and refuses with the same 404 whatever the reason. The frame, the bar and the fixed warning are rendered in
PHP; the viewer carries a second policy that allows frames only from the content path. Tickets are encrypted, short and
limited to three loads. The bundle writes only its own four tables through DBAL and never persists, flushes, clears or
resets an entity manager. Identifiers compare byte for byte; messages and logs never carry a ticket, key, content or
title. A few slow readers must never stop the application: exact download limits, and a web-server write limit
checked by `check-isolation` before production.

### VIII. Worker-safe
FrankenPHP worker mode with the kernel kept alive and not reset: no request, user or scope state in services; the
bundle keeps no memo; the only stateful service (the StorageKit file context) resets per call and on `kernel.reset`.

## Governance
Amendments update this file, the baseline spec when principles affect behavior, and `docs/CHANGELOG.md` when
consumer-visible.

**Version**: 1.0.0 | **Ratified**: 2026-12-21 | **Last Amended**: 2026-12-21
