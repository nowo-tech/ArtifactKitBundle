# Artifact Kit Bundle

[![CI](https://github.com/nowo-tech/ArtifactKitBundle/actions/workflows/ci.yml/badge.svg)](https://github.com/nowo-tech/ArtifactKitBundle/actions/workflows/ci.yml) [![Packagist Version](https://img.shields.io/packagist/v/nowo-tech/artifact-kit-bundle.svg?style=flat)](https://packagist.org/packages/nowo-tech/artifact-kit-bundle) [![Packagist Downloads](https://img.shields.io/packagist/dt/nowo-tech/artifact-kit-bundle.svg)](https://packagist.org/packages/nowo-tech/artifact-kit-bundle) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php)](https://php.net) [![Symfony](https://img.shields.io/badge/Symfony-7.4%20%7C%208.0%20%7C%208.1%2B-000000?logo=symfony)](https://symfony.com) [![GitHub stars](https://img.shields.io/github/stars/nowo-tech/ArtifactKitBundle.svg?style=social&label=Star)](https://github.com/nowo-tech/ArtifactKitBundle) [![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen)](#tests-and-coverage)

> ⭐ **Found this useful?** Install it from [Packagist](https://packagist.org/packages/nowo-tech/artifact-kit-bundle) and give it a star on [GitHub](https://github.com/nowo-tech/ArtifactKitBundle): it helps us maintain and improve the project.

**Artifacts for Symfony: people publish small HTML, SVG and Markdown pages in a scope of your application** (a project,
a tenant) and open them in a viewer. Each page is one file of up to 1 MB (10 MB as an option), with versions, restore,
a version conflict check, a trash, and a block for instance administrators. An artifact runs a stranger's code next to
a signed-in person, so the kit serves it only inside a sandboxed frame, from a content route that has **no session and
no current user**, with an encrypted ticket that is valid for one version, a short time and three loads.

Your application keeps the people, the scopes and the permissions: it answers the kit's ports (scope resolver, access
policy, content store, page address). The kit's four tables are mapped read-only and written through DBAL, so the kit
never flushes, clears or resets an entity manager. The design and its threat model: [docs/CONTRACT.md](docs/CONTRACT.md).

> **Compatible with Symfony 7.4, 8.0 and 8.1** · PHP 8.2+ (Symfony 8.x requires PHP 8.4+)

![FrankenPHP Friendly Worker Mode](docs/images/frankenphp-friendly.png)

This bundle is **FrankenPHP worker mode friendly**: the kernel is kept alive and not reset between requests.

| The viewer: bar, fixed warning and the sandboxed frame | A team's list of artifacts |
|---|---|
| ![Viewer page of the demo: the bar with title, version and author, the warning, and the artifact in its frame](docs/images/demo/viewer.webp) | ![List page of the demo: the team's artifacts with title, kind, version and author, and the publish button](docs/images/demo/list.webp) |

The screenshots come from the demo's Playwright suite (`make -C demo up-symfony8`, then `make demo-screenshots`) and are
written to `docs/images/demo/`.

## Features

- **One file per artifact**: HTML, SVG or Markdown, valid UTF-8, never changed. The server decides the kind from the
  bytes (no HTML parser); SVG must be well-formed XML without `DOCTYPE`, entities, a non-UTF-8 `encoding`, `link` or
  `meta`. Component source and binary data are refused. Markdown needs a host renderer that lets no raw HTML pass.
- **Versions**: publishing over an artifact needs the base version; a different current version answers `409
  version_conflict` and saves nothing. Restore makes a new version with the same content reference (it stores nothing,
  so no size or plan limit can refuse it). A pruning rule keeps every version that was current for 24 hours for 90
  days and holds about 141 versions at most; no publish is ever refused for the count.
- **Trash, purge, block**: delete moves to the trash (`trash_days`, default 30), purge deletes the rows, then the bytes.
  An instance administrator blocks an artifact everywhere without opening it; a blocked artifact cannot be purged.
- **Isolated content route** `GET|HEAD <prefix>/r/{ticket}`: cookies, the `Cookie` header, `$_COOKIE` and the security
  token are removed before any other listener; a session started during the request is a 500; only an allow-list of
  headers leaves; the policy is `sandbox` (with `allow-scripts` only when the host turns scripts on), `default-src
  'none'`, `connect-src 'none'`, `frame-ancestors 'self'`. The content is served only when `Sec-Fetch-Dest` is
  `iframe`.
- **Tickets**: XChaCha20-Poly1305 with a key of their own from the environment (current and previous, for rotation),
  `ticket_seconds` (60) to start a load, one load at a time and three in all; the access policy is asked again at the
  route. Ticket addresses are redacted from Monolog records.
- **Viewer page**: the frame is `inert` until the pointer enters it or the person chooses "Enter the content"; a second
  `Content-Security-Policy` allows only the content path; `Cache-Control: no-store, private`; a fixed warning that
  cannot be closed (built in PHP, not a template); the page script keeps the frame inert while a text field exists
  outside the bar.
- **Slow readers and downloads**: exact limits in the database (4 loads at once per person, 1 at once and 3 in all per
  ticket, half of the total per artifact, `ARTIFACT_KIT_DOWNLOADS_TOTAL` overall); a place is freed when the download
  ends, or `downloads.seconds` + 30 seconds after a crash.
- **`nowo:artifact-kit:check-isolation`** checks what really arrives through your web server: headers, `Range`,
  `Sec-Fetch-Dest`, `%2f` / `%5c` / `..` (also behind an encoded path), the way through `/index.php`, and a stalled reader
  for each HTTP version you name. Without a passing check, no
  production.
- **Content stores**: StorageKit (`nowo-tech/storage-kit-bundle` ^2.2.3, streamed reads), a filesystem directory, or
  your own `ArtifactContentStoreInterface`.
- **Pages** on UiKit scaffolds and FormKit forms: list, viewer, own window, publish, rename, trash, administrators'
  list. Every change needs CSRF and works without JavaScript.
- **Concurrency** (REQ-RUNTIME-003): one short transaction per write with exact re-checks under the artifact's row
  lock, replays after deadlocks, `CONFLICT_001` / `CONFLICT_002` with `X-Conflict-Code`
  ([docs/CONCURRENCY.md](docs/CONCURRENCY.md)).
- **Events after the commit**: published (also for a restore, with what the host needs to tell the authors), renamed,
  trashed, restored from the trash, blocked, unblocked, purged. No title and no content in them.
- **GDPR**: export and erasure of a person key (`nowo:artifact-kit:personal-data`); on erasure the artifacts stay,
  without the person's name ([docs/PRIVACY.md](docs/PRIVACY.md)).
- FrankenPHP worker mode, kernel kept alive and **not reset**: stateless services, no memo
  ([docs/FRANKENPHP-WORKER-AUDIT.md](docs/FRANKENPHP-WORKER-AUDIT.md)).
- 10 locales (en, es, it, fr, pt, de, nl, ca, eu, gl), translation domain `NowoArtifactKitBundle`; the three
  warning texts are English in 8 of them until a person reviews the translation ([docs/OPEN-POINTS.md](docs/OPEN-POINTS.md)).

Planned ([docs/ROADMAP.md](docs/ROADMAP.md)): the client API, MCP operations and idempotency in 0.2.0; the card and the
embed page in 0.3.0; links for people outside, on a separate domain, in 0.4.0.

## Installation

```bash
composer require nowo-tech/artifact-kit-bundle
```

With Symfony Flex the recipe registers the bundle, writes `config/packages/nowo_artifact_kit.yaml` and imports the
routes. Then set the three required environment variables, create the four tables, implement the four required ports,
keep the content route out of the firewall's session, the HTTP log and the service worker, and give the web server a
write limit on the content paths ([docs/INSTALLATION.md](docs/INSTALLATION.md)):

```bash
bin/console nowo:artifact-kit:generate-key    # the value of ARTIFACT_KIT_TICKET_KEY
bin/console nowo:artifact-kit:check-isolation --url=https://app.example --http=1.1,2
```

## Requirements

- PHP >= 8.2, < 8.7 with `ext-json`, `ext-mbstring`, `ext-sodium`, `ext-xmlreader` and `ext-libxml`
- Symfony 7.4, 8.0 or 8.1 (FrameworkBundle, SecurityBundle with CSRF, Form, Twig, RateLimiter, Uid, Validator)
- Doctrine DBAL 3.8.2+ / 4, ORM 3.7+, DoctrineBundle 2.8+ / 3
- `nowo-tech/ui-kit-bundle` ^2.88.1, `nowo-tech/form-kit-bundle` ^2.25.1, `nowo-tech/transaction-contract` ^1.1,
  `nowo-tech/transaction-doctrine` ^1.10.1
- SQLite, MySQL 8.4 or 9.7, MariaDB 11.4 or PostgreSQL 17 (the databases CI runs)
- Optional: `nowo-tech/storage-kit-bundle` ^2.2.3 (content store adapter), `symfony/monolog-bundle` (ticket
  redaction), `symfony/translation`
- A web server that can put a write limit on the content paths: see
  [docs/INSTALLATION.md](docs/INSTALLATION.md#web-server-write-limit)

## Configuration

Every key is optional; three environment variables are required:

```yaml
nowo_artifact_kit:
    route_prefix: /artifacts
    max_bytes: 1048576            # 1 MB; at most 10 MB, and only after check-isolation passes at that size
    downloads:
        seconds: 60               # the web server's write limit on the content paths must be >= this
    store:
        adapter: storage_kit      # storage_kit | filesystem | ~ (you alias ArtifactContentStoreInterface)
        user_resolver: App\Artifact\StorageKitUsers
```

```dotenv
ARTIFACT_KIT_TICKET_KEY=              # bin/console nowo:artifact-kit:generate-key (keep it in your secrets)
ARTIFACT_KIT_DOWNLOADS_WORKERS=16     # PHP workers of all servers together
ARTIFACT_KIT_DOWNLOADS_TOTAL=4        # at most a quarter of the workers
```

Every key, every `ARTIFACT_KIT_*` variable and its default: [docs/CONFIGURATION.md](docs/CONFIGURATION.md).

## Usage

Implement the required ports in your application (a standard host as plain services, a DDD host in its infrastructure
layer). The access policy is the important one:

```php
final class ProjectArtifactPolicy implements ArtifactAccessPolicyInterface
{
    public function allows(ArtifactActor $actor, ArtifactAction $action, ArtifactTarget $target): bool
    {
        if ($actor->subject->kind !== 'person') {
            return false; // fail closed: unknown subject kinds, channels and actions say no
        }
        // Load the person from $actor->subject->key, never "the current user": the content route has none.
        return match ($action) {
            ArtifactAction::View => $this->members->isMember($actor->subject->key, $target->scopeKey),
            ArtifactAction::Publish, ArtifactAction::Edit, ArtifactAction::Restore => $this->members->canEdit($actor->subject->key, $target->scopeKey),
            default => false,
        };
    }

    public function visible(ArtifactActor $actor, array $targets): array { /* the artifact ids the actor may view */ }
}
```

The pages live under `<prefix>/s/{scope}` (list, viewer, publish, trash) and `<prefix>/admin`. The ports, the pages,
the events, the commands and the errors: [docs/USAGE.md](docs/USAGE.md).

### Browser console

The kit's page script logs one line when it loads (REQ-ASSETS-005):

```text
📦 [artifact-kit] script loaded, build: 2026-12-21T14:08Z
```

Set `<html data-nowo-console="quiet">` or `globalThis.NOWO_CONSOLE = 'quiet'` to silence it. When a text field sits
outside the bar of a viewer page, the script keeps the frame inert and logs the element with `console.warn` (contract
4.4); that warning is not behind a debug flag. See [docs/USAGE.md](docs/USAGE.md#browser-console).

## Demo

`demo/symfony8` (Symfony 8.1, FrankenPHP worker mode, MySQL, UiKit + FormKit) publishes and opens artifacts. Run it
with `make -C demo up-symfony8`, then `make test-e2e` and `make demo-screenshots`. See
[docs/DEMO-FRANKENPHP.md](docs/DEMO-FRANKENPHP.md).

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Configuration](docs/CONFIGURATION.md)
- [Usage](docs/USAGE.md)
- [Contributing](docs/CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Changelog](docs/CHANGELOG.md)
- [Upgrading](docs/UPGRADING.md)
- [Release](docs/RELEASE.md)
- [Security](docs/SECURITY.md)
- [Engram](docs/ENGRAM.md)
- [Spec-driven development](docs/SPEC-DRIVEN-DEVELOPMENT.md)
- [GitHub Spec Kit](docs/SPEC-KIT.md)
- [Roadmap](docs/ROADMAP.md)

### Additional documentation

- [Contract](docs/CONTRACT.md)
- [Open points](docs/OPEN-POINTS.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Concurrency](docs/CONCURRENCY.md)
- [FrankenPHP worker audit](docs/FRANKENPHP-WORKER-AUDIT.md)
- [Privacy](docs/PRIVACY.md)
- [Templates and pages](docs/TEMPLATES.md)
- [Demo with FrankenPHP](docs/DEMO-FRANKENPHP.md)
- [GitHub Actions CI](docs/GITHUB_CI.md)
- [PSR evaluation](docs/PSR.md)

## Tests and coverage

- Unit, integration and database suites (PHPUnit): kind detection and the SVG rules, tickets and keys, the operations
  (publish, conflict, restore, pruning, trash, block, purge, events), the download gate and its limits, the content
  route (exact headers, `Sec-Fetch-Dest`, `Range`, cookies and session, fourth load, expiry, separate domain), host
  mistakes (extra headers, a second policy, a started session), the pages with CSRF, the commands (including
  `check-isolation` against a held worker), the container wiring, and the StorageKit and filesystem stores. The
  database suite runs on SQLite and, in CI, on MySQL 8.4, MySQL 9.7, MariaDB 11.4 and PostgreSQL 17.
- The page script (focus guard, text-field check, frame address, message stopper, publish conflict, console line) has
  Vitest tests.
- Browser tests (Playwright) run against the demo (`make test-e2e`).
- Coverage:
  - PHP: 100%
  - TS/JS: 100%
  - Python: N/A

## License

MIT. See [LICENSE](LICENSE).

## Author

Created by [Héctor Franco Aceituno](https://github.com/HecFranco) at [Nowo.tech](https://nowo.tech).
