# ArtifactKitBundle Constitution

## Core Principles

### I. Documented integrator contract
Product behaviour lives in `docs/CONTRACT.md` (contract v1.0: owner answers Q-JL-1 … 13 of 2026-12-13, plus the accepted
0.1.0 deviations), `specs/001-baseline/spec.md`, `docs/SPEC-DRIVEN-DEVELOPMENT.md` and the integrator docs (`USAGE.md`,
`CONFIGURATION.md`, `SECURITY.md`, `PRIVACY.md`). The code is the reference for
0.1.0; demos are illustrative unless promoted in the spec.

### II. Spec-first, test-proven
PHPUnit, PHPStan (level max, FrankenPHP rulesets) and Deptrac are the mechanical proof. Behavioural changes require
tests; the coverage of `src/` (including `src/Testing`) stays at 100 %.

### III. 100% code inventory traceability
Every production file under `src/` appears in `specs/001-baseline/code-inventory.md` with a semantic requirement id.
New, moved or removed files update the inventory in the same pull request.

### IV. Cursor + Spec Kit
GitHub Spec Kit is initialized with **Cursor Agent** (`cursor-agent`, scripts `sh`). Skills live in
`.cursor/skills/speckit-*`.

### V. Symfony compatibility
Follow the PHP (`>=8.2 <8.7`) and Symfony (`^7.4 || ^8.0`) ranges of `composer.json` and the README badges.

### VI. Standard by default, DDD opt-in
Works out of the box in a standard Symfony project (`AbstractJoinResourceProvider`, role-based access, default
resolvers); usable from a strict DDD / hexagonal host (`JoinResourceProviderInterface` without base class, own
resolver and checker, XML mapping, separate entity manager). Public contracts are interfaces and value objects without
Symfony, Doctrine or HTTP types; layers are checked by Deptrac. Both host kinds are tested.

### VII. Bearer secrets handled as secrets, exact and fail closed
A join link token is shown once and only its SHA-256 is stored; it never reaches a log, event, audit record, session or
message, and it leaves the URL at once. GET never mutates; joining is a POST with CSRF. The bundle writes host data
only through the provider's `grant()` inside its own write unit and never persists, flushes, clears or resets an entity
manager (DBAL only). Every link expires; managing links is denied by default; a join link never opens registration.
Identifiers compare byte for byte; messages and logs never carry a token, hash, URL, IP or user reference.

### VIII. Worker-safe
FrankenPHP worker mode with the kernel kept alive and not reset: no request, user or visitor state in services; the
bundle keeps no memo; a 300-request worker test proves flat memory and no leak between two clients.

## Governance
Amendments update this file, the baseline spec when principles affect behavior, and `docs/CHANGELOG.md` when
consumer-visible.

**Version**: 1.0.0 | **Ratified**: 2026-11-24 | **Last Amended**: 2026-11-24
