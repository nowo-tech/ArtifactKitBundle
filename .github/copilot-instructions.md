## AI contribution guidelines (Nowo Symfony bundle)

Use this when suggesting code, tests, documentation, or CI changes for this repository.

### Scope

- This is **ArtifactKitBundle** (`nowo-tech/artifact-kit-bundle`), a **Symfony bundle** published on Packagist: people
  publish one-file artifacts (HTML, SVG, Markdown) with versions, trash and block, and others view them inside a
  sandboxed frame served by a content route that never sees a session or a user (encrypted short tickets, exact headers,
  a download gate against slow readers, a fixed warning). The host owns scopes, permissions, people and storage through
  ports. Design: `docs/CONTRACT.md` (contract draft 4, deviations, open points).
- Respect the **PHP** and **Symfony** version ranges declared in `composer.json`.
- Prefer **PHP 8 attributes** for configuration and metadata. Do not introduce `doctrine/annotations` for new code.

### Code

- Follow **PER Coding Style** (`@PER-CS` + `@Symfony`) and the project conventions in `.php-cs-fixer.dist.php`.
- Respect the layers checked by Deptrac: `Domain` (plain PHP, no Symfony / Doctrine / HTTP / Console types),
  `Application`, `Infrastructure`, UI edge (`Infrastructure/Symfony/{Command,Controller,EventSubscriber,Form,Http,Probe,Routing,Security,Twig,Web}`),
  `DependencyInjection`, `Bridge`.
- Never persist, flush, clear or reset an EntityManager in `src/`; the bundle writes its four tables through DBAL write units.
- Keep the code worker-safe (FrankenPHP, kernel not reset): no request, user or tenant state in services or statics.
- Exception messages and logs are static: never a ticket, a key, content, a title, a URL, an IP address or a person key.
- Never weaken the content route: no `allow-same-origin`, no configurable `sandbox`, no extra headers, no session or
  user there; the frame and the warning stay in PHP (`ArtifactFrameExtension`), not in a template.
- Use **strict comparison** (`===`) where appropriate.
- Keep changes **minimal** and consistent with existing patterns in `src/` and `tests/`.
- Align with `composer cs-check`, `composer phpstan`, and `composer test` expectations.

### Documentation

- User-facing documentation is **English** under `docs/` per Nowo bundle standards.
- Only `README.md` and `CODE_OF_CONDUCT.md` at repository root (no extra root markdown files).
- Keep `specs/001-baseline/code-inventory.md` in sync with `src/` and `docs/CHANGELOG.md` (`[Unreleased]`) current.

### Tests

- Add or update tests for new behaviour; keep coverage of `src/` at 100 % (`make test-coverage-100`); PHPUnit attributes.
- Database behaviour is tested on SQLite and, in CI, on MySQL 8.4 and 9.7, MariaDB 11.4 and PostgreSQL 17
  (`make test-with-db`).
- The page script (TypeScript in `src/Resources/assets/src`) keeps Vitest coverage at 100 % (`pnpm test:coverage`).

## Commits

- Never add AI co-author trailers: no `Co-authored-by: Cursor` / `cursoragent@cursor.com`, no `Co-Authored-By: Claude …` / `noreply@anthropic.com` (REQ-GIT-001).
