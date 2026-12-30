# Usage

## Table of contents

- [Concepts](#concepts)
- [Ports](#ports)
  - [Scope resolver](#scope-resolver)
  - [Access policy](#access-policy)
  - [Page address](#page-address)
  - [Content store](#content-store)
  - [Optional ports](#optional-ports)
  - [Standard and DDD hosts](#standard-and-ddd-hosts)
- [Actions the policy is asked about](#actions-the-policy-is-asked-about)
- [The pages](#the-pages)
- [Calling the operations from your own code](#calling-the-operations-from-your-own-code)
- [Events](#events)
- [Console reference](#console-reference)
- [Errors](#errors)
- [Browser console](#browser-console)

## Concepts

- **Artifact**: one file (HTML, SVG or Markdown) with a title, in one **scope** (your project or tenant), with a public
  id (random UUID) and numbered versions. Its creator, its authors and its deleters are **person keys**: your
  application's stable ids of people.
- **Version**: never changed after it is written, except the time it was replaced. Restoring makes a new version that
  points at the same bytes.
- **Content route**: the only place the bytes are shown, inside a sandboxed frame, with a ticket made by the viewer
  page.
- **Actor**: who calls (`ArtifactActor`: a subject of kind `person` with a key, a channel `web`, `api`, `mcp` or
  `content`, a token id on the API, and an optional view context).
- **Target**: what the call is about (`ArtifactTarget`: scope key, artifact id or null for the scope, creator key).

## Ports

All ports are in `Nowo\ArtifactKitBundle\Domain\Port` and use no Symfony, Doctrine or HTTP types. Register a service
and alias the interface (autowiring does it when you have one implementation).

### Scope resolver

```php
interface ArtifactScopeResolverInterface
{
    public function scopeKey(string $routeValue): ?string;   // null: no such scope (404)
    public function routeValue(string $scopeKey): string;    // the inverse
}
```

The pages carry the scope in their path (`<prefix>/s/{scope}/…`, value `[A-Za-z0-9_.:~-]{1,190}`); the resolver turns it
into your scope key.

### Access policy

```php
interface ArtifactAccessPolicyInterface
{
    public function allows(ArtifactActor $actor, ArtifactAction $action, ArtifactTarget $target): bool;
    /** @param list<ArtifactTarget> $targets @return list<string> the artifact ids the actor may view */
    public function visible(ArtifactActor $actor, array $targets): array;
}
```

Rules (contract 5.1):

1. **The subject is always the one in the call**, never "the current user": on the content route there is no session
   and no security token. Load the person from `$actor->subject->key`.
2. **Fail closed**: answer `false` for any action, channel or subject kind you do not know; later releases add some
   (`share` is unused in 0.1.0; `api`, `mcp` and the subject kind `link` come later).
3. The view context (`$actor->viewContext`, at most 200 bytes from your own provider) **names or narrows, never
   grants**: read the stored grant it names (this person, this scope, open, not expired, still an administrator), apply
   "at most as a member" last, refuse unknown or damaged text. Null means own rights only, also for an administrator.
4. A disabled or erased account is always refused.
5. `visible()` returns ids among the targets; the kit compares them byte for byte with what it asked about.
6. Throwing is a refusal (the same 404), except `StoreUnavailableException`, which is a 503.

### Page address

```php
interface ArtifactPageAddressInterface
{
    public function webUrl(string $scopeKey, string $artifactId, ?int $version = null): string;  // absolute; ?version=N
}
```

Used for the redirect of a `Sec-Fetch-Dest: document` load of a content address. Usually your router and the kit's
`nowo_artifact_kit_view` route:

```php
final class ArtifactPages implements ArtifactPageAddressInterface
{
    public function __construct(private UrlGeneratorInterface $urls, private ArtifactScopeResolverInterface $scopes) {}

    public function webUrl(string $scopeKey, string $artifactId, ?int $version = null): string
    {
        return $this->urls->generate('nowo_artifact_kit_view', ['scope' => $this->scopes->routeValue($scopeKey), 'id' => $artifactId]
            + ($version === null ? [] : ['version' => $version]), UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
```

### Content store

Either `store.adapter` (`storage_kit` or `filesystem`, [CONFIGURATION.md](CONFIGURATION.md#content-store)) or your own
`ArtifactContentStoreInterface`:

| Method | Contract |
| --- | --- |
| `put(ArtifactContentSource, ArtifactContentOwner): string` | Reads the source to its end; returns a reference of at most 255 characters. Called before the transaction, outside any lock |
| `keep(list<string>)` | The references are in use from now on; after each commit and daily; may be repeated |
| `open(reference, scopeKey, artifactId): ArtifactContentStream` | A stream (`size()`, `read(maxBytes)`, `close()`) that returns before the object has arrived; nothing held whole in memory or a temporary file; a reference of another scope or artifact opens nothing (`StoreUnavailableException`) |
| `expire(list<string>)` | Gone at once for `open()`; deleted now or later; may be repeated |
| `olderThan(before, after): list<string>` | A page of references this installation wrote before `$before`, in a stable order; empty ends the walk |

`ArtifactContentOwner` carries scope, artifact, person key, byte count and SHA-256. No method returns an address for a
browser. A store that cleans unreferenced objects by itself must wait at least 48 hours.

With `storage_kit`, implement `Nowo\ArtifactKitBundle\Bridge\StorageKit\StorageKitUserResolverInterface`
(`user(string $personKey): ?object`, the security user StorageKit's upload needs) and set `store.user_resolver`.

### Optional ports

| Port | Method | Default |
| --- | --- | --- |
| `ArtifactViewContextProviderInterface` | `viewContext(ArtifactSubject, scopeKey): ?string` (at most 200 bytes; called only on the kit's pages) | Null |
| `ArtifactPersonDirectoryInterface` | `displayName(subjectKind, subjectKey): ?string` | "Unknown person" |
| `ArtifactSubjectKeyResolverInterface` | `personKey(object $user): ?string` (null: not a person of the kit, 404) | `getUserIdentifier()` when it is a valid key; alias your own when the identifier can change (an e-mail address) |
| `ArtifactStorageLimitsInterface` | `mayStore(scopeKey, bytes): bool` (never asked for a restore) | Kit limits only |
| `ArtifactMarkdownRendererInterface` | `render(markdown): string` (no raw HTML may pass) | Markdown refused |

### Standard and DDD hosts

A standard host implements the ports as plain services next to its controllers. A DDD host implements them in its
infrastructure layer and calls its own query handlers from the policy. The kit's public types are interfaces, enums and
`final readonly` value objects with no framework types; the tables are the kit's own, on the entity manager you name
(`doctrine.entity_manager`), mapped read-only and written through DBAL.

## Actions the policy is asked about

| Where | Action | Target |
| --- | --- | --- |
| List and trash pages (to open them) | `view` | The scope (`artifactId` null) |
| "Publish" button and publishing a new artifact | `publish` | The scope |
| Viewer, own window, download, ticket (channel `content`), content route | `view` | The artifact |
| Publish a version, rename | `edit` | The artifact |
| Restore an old version | `restore` | The artifact |
| Trash, restore from the trash, purge; which rows the trash shows | `delete` | The artifact |
| Administrators' list rows, block, unblock (after the `security` node's check) | `block` | The artifact (any scope) |

Every write asks again under the artifact's row lock.

## The pages

| Page | Route | Notes |
| --- | --- | --- |
| List | `nowo_artifact_kit_list` | Live artifacts of the scope the actor may view (`visible()`); never blocked ones; "Publish" when allowed |
| Viewer | `nowo_artifact_kit_view` (`?version=N`, `?window=1` for the own window) | Bar, warning, frame; versions panel with download and restore; ticket only on `Sec-Fetch-Dest: document` |
| Download | `nowo_artifact_kit_download` | `attachment`, through the gate |
| Publish new / version | `nowo_artifact_kit_publish_new`, `nowo_artifact_kit_publish_version` | FormKit form; with JavaScript the conflict choices keep the file |
| Rename | `nowo_artifact_kit_rename` | Carries the title that was read |
| Trash | `nowo_artifact_kit_trash` | Rows the actor may `delete`, days left, restore and purge |
| Administration | `nowo_artifact_kit_admin` | Only for `nowo_artifact_kit.security` (`ROLE_ADMIN` by default), otherwise 404; then every artifact the actor may `block`, every scope and state; block and unblock without opening |

No list shows a total: a page says only whether there is a next one, and that can be a page with fewer rows, because
the rows you may not see are left out.

Link to the viewer with `data-turbo="false"` from Turbo pages. Layout, blocks, translations and overrides:
[TEMPLATES.md](TEMPLATES.md).

## Calling the operations from your own code

`Nowo\ArtifactKitBundle\Application\ArtifactOperations` is a public service:

```php
$actor  = ArtifactActor::web(ArtifactSubject::person($personKey));
$result = $operations->publishNew($actor, $scopeKey, 'Sales report', new ArtifactContentSource($path, filesize($path)));
$operations->publishVersion($actor, $scopeKey, $result->artifactId, $result->version, $source);  // 409 on a stale base
$operations->restore($actor, $scopeKey, $artifactId, 2, $currentVersion);
$operations->rename($actor, $scopeKey, $artifactId, $titleThatWasRead, 'New title');
$operations->trash($actor, $scopeKey, $artifactId);
$operations->untrash($actor, $scopeKey, $artifactId);
$operations->purge($actor, $scopeKey, $artifactId);
$operations->block($actor, $artifactId);
$operations->unblock($actor, $artifactId);
$view = $operations->view($actor, $scopeKey, $artifactId);           // ArtifactView: artifact, versions, selected, rights
$page = $operations->list($actor, $scopeKey, 1);                     // ArtifactPage
```

They throw the kit's exceptions ([Errors](#errors)). `ContentGateway`, `Maintenance` and `PersonalData` are public
services too.

## Events

Dispatched after the commit through the PSR-14 dispatcher; no title and no content.

| Event | Fields |
| --- | --- |
| `ArtifactPublished` | `artifactId`, `scopeKey`, `version`, `replacedVersion`, `channel`, `actorKey`, `tokenId`, `firstByThisToken`, `previousAuthorKey`, `contentAuthorKey`, `replacedOtherAuthor`, `kindChanged`, `restoredFrom` (also for a restore) |
| `ArtifactRenamed`, `ArtifactTrashed`, `ArtifactRestoredFromTrash`, `ArtifactBlocked`, `ArtifactUnblocked`, `ArtifactPurged` | `artifactId`, `scopeKey`, `channel`, `actorKey` |

Your application sends the messages of contract 3.6 (who is told when another person's version is replaced). Nobody
should be told about an artifact they may no longer view.

```php
#[AsEventListener]
final class TellReplacedAuthors
{
    public function __invoke(ArtifactPublished $event): void
    {
        if ($event->replacedOtherAuthor) {
            // inbox of $event->previousAuthorKey and $event->contentAuthorKey: who, artifact, version, link (webUrl)
        }
    }
}
```

## Console reference

| Command | What it does | Exit codes |
| --- | --- | --- |
| `nowo:artifact-kit:generate-key` | Prints a new ticket key (base64 of 32 random bytes) | 0 |
| `nowo:artifact-kit:check-isolation --url=<origin> [--http=1.1,2] [--wait=N] [--skip-stall]` | Checks the content route behind the real web server ([INSTALLATION.md](INSTALLATION.md#check-the-isolation)) | 0 all passed (also with `--skip-stall`, which prints `NOT CHECKED`), 1 a check failed or HTTP/2 was not checked on an `https` address without `--http`, 2 bad `--url` or `--http` |
| `nowo:artifact-kit:maintain` | Daily: `keep()` every reference in use, expire unused bytes older than 24 hours (the filesystem store also removes old partial files and empty directories), purge the expired trash (100 per run), forget ended reads; prints the four counts | 0 |
| `nowo:artifact-kit:personal-data export <personKey>` | One JSON line per version the person published (artifact, title, version, kind, created, base64 bytes) | 0, 2 on bad arguments |
| `nowo:artifact-kit:personal-data erase <personKey> --force` | Erasure (contract 3.5); prints the records changed | 0, 2 without `--force` or on bad arguments |

## Errors

On the kit's pages (`PageExceptionSubscriber`), rendered by your error pages:

| Exception | Status | Notes |
| --- | --- | --- |
| `ArtifactNotFoundException`, `InvalidValueException` | 404 | Every refusal: unknown, other scope, no access, trashed, blocked, a policy that failed or said no |
| `ActionForbiddenException` | 403 | May view but not act |
| `StoreUnavailableException` | 503 | `Retry-After: 5` |
| `DownloadRefusedException` | 429 (`person`, `ticket`, `rate`) or 503 (`artifact`, `total`, `busy`) | `Retry-After: 5` |
| `ContentRefusedException` | 413 `too_large`, 429 `quota_exceeded`, 422 `title` / `empty`, 415 otherwise (`not_utf8`, `binary`, `component`, `markdown_off`, `svg_malformed`, `svg_doctype`, `svg_encoding`, `svg_link`) | The publish form shows the reason |
| `VersionConflictException`, `TitleChangedException` | 409 | No `X-Conflict-Code` |
| `LockConflictException` | 409 | `X-Conflict-Code: CONFLICT_001` or `CONFLICT_002` |

The content route has its own fixed pages (404, "open it from its page", the limit pages, 503), plain HTML without
scripts.

## Browser console

The kit ships one page script, `artifact-kit.js` (built from TypeScript in `src/Resources/assets/src`, installed under
`/bundles/nowoartifactkit/js/`). It is loaded in the head of the kit's pages, before the other scripts.

- **Script-loaded line** (REQ-ASSETS-005): once per page, also when the script is loaded twice:

  ```text
  📦 [artifact-kit] script loaded, build: 2026-12-21T14:08Z
  ```

  The build value is `builtAt` from the committed `build-info.json` (it changes only when the TS / CSS sources change).
- **Quiet switch**: nothing is printed with `<html data-nowo-console="quiet">` or `globalThis.NOWO_CONSOLE = 'quiet'`.
  Use one of the two, not both with different values: if either one says `debug`, the diagnostics are printed.
- **Debug switch**: diagnostics are off by default. `<html data-nowo-console="debug">` or
  `globalThis.NOWO_CONSOLE = 'debug'`, set before the page is parsed, turns them on. The only diagnostic is the
  text-field warning below; it names the tag, the `id` and the `name`, never the value.
- **Text-field warning**: when an `input` that takes text, a `textarea`, a `select` or a `contenteditable` element
  exists outside the bar of a viewer page, the frame stays inert, the bar shows "Open the content in its own window",
  and, with the debug switch on, the script names the element once with `console.warn` (contract 4.4). Remove the field
  (a search box in your navigation, for example) from the viewer layout.
  The script asks the browser for the type (`<input type="foo">` is a text field) and looks into **open** shadow roots. It
  cannot see into a closed shadow root or another frame of your page: put no field there.
- **Web Profiler toolbar**: the toolbar itself has no text field and does not stop the viewer. An extension of it may: Twig
  Inspector's filter is one, so in development the frame then stays inert. The kit makes no exception for it. Take the
  toolbar off the viewer page, as the demo does (`demo/symfony8/src/Dev/ViewerToolbarSubscriber.php`).
- No other console output; no URL, ticket or user data is logged.
