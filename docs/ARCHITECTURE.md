# Architecture

## Table of contents

- [Layers](#layers)
- [Directory map](#directory-map)
- [Requests](#requests)
  - [Viewer page](#viewer-page)
  - [Content route](#content-route)
  - [Publish](#publish)
- [Storage](#storage)
- [Extension points](#extension-points)
- [Checks](#checks)

## Layers

The bundle follows REQ-ARCH-001 (standard Symfony and DDD hosts) and is checked by Deptrac (`deptrac.yaml`,
`make deptrac`, REQ-ARCH-002):

| Layer | Namespace | May use |
| --- | --- | --- |
| Domain | `Domain\` (models, records, content source / stream, ports, events, exceptions) | PSR, transaction-contract |
| Application | `Application\` (operations, content gateway, tickets, settings, access guard, content checks, pruning) | Domain, PSR, transaction-contract |
| Infrastructure | `Infrastructure\` except `Infrastructure\Symfony\` (DBAL repository, gate, write runner, Doctrine mapping, filesystem store, support adapters) | Domain, Application, Symfony, Doctrine, transaction-doctrine |
| UI | `Infrastructure\Symfony\{Command,Controller,EventSubscriber,Form,Http,Probe,Routing,Security,Twig,Web}` | Domain, Application, Infrastructure, Symfony, UiKit, FormKit |
| Bridge | `Bridge\` (StorageKit adapter, Monolog processor) | Domain, Application, Infrastructure, the bridged package |
| DependencyInjection | `NowoArtifactKitBundle`, `Infrastructure\Symfony\DependencyInjection\` | Everything (composition root) |

Ports carry no framework type: a host implements them in its own layer. The tables are mapped read-only for schema
tools; every read and write goes through DBAL on the kit's connection.

## Directory map

```text
src/
├── NowoArtifactKitBundle.php           bundle class, prepends Doctrine mapping, Twig path, asset package, FormKit profile
├── Domain/
│   ├── Model/                          ArtifactAction, ArtifactActor, ArtifactSubject, ArtifactTarget, ArtifactKind, Channel
│   ├── Artifact/                       records and views (ArtifactRecord, VersionRecord, ArtifactView, ArtifactPage, …)
│   ├── Content/                        ArtifactContentSource, ArtifactContentOwner, ArtifactContentStream
│   ├── Port/                           host ports and the kit's internal ports (repository, gate, write runner, ids, rate)
│   ├── Event/                          ArtifactPublished and the six state events
│   └── Exception/                      the kit's exceptions (all extend ArtifactKitException)
├── Application/
│   ├── ArtifactOperations.php          publish, restore, rename, trash, untrash, purge, block, view, list
│   ├── ContentGateway.php              tickets, content and download deliveries, check tickets
│   ├── Maintenance.php                 the daily command's work
│   ├── PersonalData.php                export and erasure
│   ├── Access/AccessGuard.php          asks the policy, maps answers to 404 / 403 / 503, exact ids
│   ├── Content/                        KindDetector, SvgChecker
│   ├── Settings/                       ArtifactKitSettings, the provider port and the configured provider
│   ├── Ticket/                         Ticket, TicketCodec (XChaCha20-Poly1305), TicketKeyring
│   └── Version/PruningRule.php         which old versions go
├── Infrastructure/
│   ├── Dbal/                           DbalArtifactRepository, DbalDownloadGate, DbalWriteRunner, DbalSql, TableNames
│   ├── Doctrine/                       read-only entities, SchemaMetadataListener (binary NO PAD keys on MySQL / MariaDB)
│   ├── Store/                          FilesystemContentStore, FileContentStream
│   ├── Support/                        defaults: null view context, unknown person directory, UUID ids, Symfony rate limiter
│   └── Symfony/
│       ├── Command/                    generate-key, check-isolation, maintain, personal-data
│       ├── Controller/                 PageController, FormController, ActionController, ContentController
│       ├── DependencyInjection/        ConfigurationTree, ServiceDefinitions, SettingsFactory, Compiler/RequiredPortsPass
│       ├── EventSubscriber/            ContentIsolationSubscriber, PagePolicySubscriber, PageExceptionSubscriber
│       ├── Form/                       PublishType, RenameType, FormProfile
│       ├── Http/                       ContentHeaders, ContentSender, FixedPages
│       ├── Probe/                      CurlHttpProbe (check-isolation)
│       ├── Routing/                    ArtifactKitRouteLoader (type nowo_artifact_kit)
│       ├── Security/                   UserIdentifierSubjectKeyResolver
│       ├── Twig/                       ArtifactFrameExtension (nowo_artifact_kit_frame), FrameView
│       └── Web/                        PageViews (UiKit page objects), WebContext, UiNames
├── Bridge/
│   ├── StorageKit/                     StorageKitContentStore, StorageKitContentStream, ArtifactFileContext, user resolver port
│   └── Monolog/                        RedactTicketsProcessor
└── Resources/
    ├── assets/                         TypeScript and CSS sources of the page script (Vite, Vitest)
    ├── public/                         built css/artifact-kit.css, js/artifact-kit.js
    ├── config/doctrine/                XML mappings of the four tables
    ├── translations/                   NowoArtifactKitBundle.<locale>.yaml (10 locales)
    └── views/                          the page templates
```

## Requests

### Viewer page

1. `PageController::view` reads the actor (`WebContext`: the subject from the token storage through the subject key
   resolver, the view context from the host's provider), then `ArtifactOperations::view` (policy `view`, exact ids).
2. If the request says `Sec-Fetch-Dest: document`, `ContentGateway::issue` asks the policy again with channel `content`
   and makes a ticket; otherwise the frame region says the window cannot show the page.
3. `view.html.twig` renders the layout, `nowo_artifact_kit_frame(frame)` renders the bar, the warning and the frame.
4. `PagePolicySubscriber` adds the second policy, `Cache-Control: no-store, private` and `Referrer-Policy`, and checks at
   the end that the policy is still there.

### Content route

1. `ContentIsolationSubscriber` (request, priority 4096) strips cookies and sets the token to null.
2. `ContentController` reads the ticket (`ContentGateway::ticket`) and routes by `Sec-Fetch-Dest`; for `iframe`
   `ContentGateway::open` refuses a used-up ticket by a plain read, applies the rate limit, asks the policy with the
   ticket's subject and view context, enters the gate (`DbalDownloadGate::enter`) and opens the store's stream.
3. `ContentSender` streams exactly the stored size with `ContentHeaders`; in a `finally` it closes the stream and frees
   the gate place (`ContentGateway::finish`).
4. `ContentIsolationSubscriber` (response, -4096) keeps the allowed headers, checks the one policy and the absent
   session; any exception becomes the fixed 404 (exception listener, priority 64).

### Publish

1. `FormController` validates the FormKit form and calls `ArtifactOperations::publishNew` / `publishVersion`.
2. The bytes are checked (`KindDetector`, `SvgChecker`, sizes, `ArtifactStorageLimitsInterface`), then `put()` into
   the store outside any transaction.
3. `DbalWriteRunner` runs the write unit (row lock, re-checks, version insert, pruning); afterwards `keep()`, `expire()`
   and the event ([CONCURRENCY.md](CONCURRENCY.md)).

## Storage

| Table (prefix `nowo_` by default) | Rows |
| --- | --- |
| `artifact_kit_artifact` | One per artifact: public id, scope key, title, kind, current version, creator, created / updated, deleted at / by, blocked at / by |
| `artifact_kit_version` | One per version: number, kind, content reference, bytes, SHA-256, author, channel, token id and label, restored-from, created and replaced times |
| `artifact_kit_open_read` | One per content load: subject kind and key, artifact, ticket id, start, `open_until` (NULL once the load ended), `forget_at` |
| `artifact_kit_gate` | The one gate row the loads lock (inserted on first use) |

The bytes live in the content store (StorageKit, the filesystem adapter, or the host's), never in the database.

## Extension points

- The host ports ([USAGE.md](USAGE.md#ports)).
- The settings provider (`ArtifactKitSettingsProviderInterface`) for runtime settings ([CONFIGURATION.md](CONFIGURATION.md)).
- Events after the commit ([USAGE.md](USAGE.md#events)).
- Template overrides around the frame ([TEMPLATES.md](TEMPLATES.md)); the frame itself is not overridable.

## Checks

PHPStan level max (with the FrankenPHP rulesets), Deptrac, Rector, PHP-CS-Fixer, Igor, PHPUnit with 100 % coverage of
`src/`, Vitest with 100 % coverage of the TypeScript, and the database suite on SQLite, MySQL, MariaDB and PostgreSQL
([GITHUB_CI.md](GITHUB_CI.md)).
