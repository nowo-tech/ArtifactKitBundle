<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Application\Access\AccessGuard;
use Nowo\ArtifactKitBundle\Application\Content\KindDetector;
use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface;
use Nowo\ArtifactKitBundle\Application\Version\PruningRule;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactPage;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactRecord;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactView;
use Nowo\ArtifactKitBundle\Domain\Artifact\NewVersion;
use Nowo\ArtifactKitBundle\Domain\Artifact\PublishResult;
use Nowo\ArtifactKitBundle\Domain\Artifact\VersionRecord;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentOwner;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactBlocked;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactPublished;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactPurged;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactRenamed;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactRestoredFromTrash;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactTrashed;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactUnblocked;
use Nowo\ArtifactKitBundle\Domain\Exception\ActionForbiddenException;
use Nowo\ArtifactKitBundle\Domain\Exception\ArtifactNotFoundException;
use Nowo\ArtifactKitBundle\Domain\Exception\ContentRefusedException;
use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;
use Nowo\ArtifactKitBundle\Domain\Exception\LockConflictException;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Exception\TitleChangedException;
use Nowo\ArtifactKitBundle\Domain\Exception\VersionConflictException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactAction;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactTarget;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactMarkdownRendererInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactRepositoryInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactStorageLimitsInterface;
use Nowo\ArtifactKitBundle\Domain\Port\IdGeneratorInterface;
use Nowo\ArtifactKitBundle\Domain\Port\WriteRunnerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

use function array_diff;
use function array_reverse;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function fclose;
use function hash;
use function max;
use function mb_strlen;
use function preg_match;
use function stream_get_contents;
use function strlen;
use function trim;

/**
 * The kit's writes and reads (contract 3 and 5): publish, restore, rename, trash, take out of the trash, purge, block,
 * unblock, the list, the trash and the viewer. Every write checks scope, deleted, blocked and permission again under
 * the artifact's row lock (contract 3.4); bytes are stored before the transaction and expired only after it, and only
 * when no version uses them (3.2, 3.3). Events follow the commit. Stateless (FrankenPHP worker mode).
 */
final readonly class ArtifactOperations
{
    /** Longest title, in characters. */
    public const TITLE_MAX = 200;

    /** Rows per list page (REQ-PERF-001). */
    public const PAGE_SIZE = 50;

    /**
     * Dependencies.
     */
    public function __construct(
        private ArtifactRepositoryInterface $artifacts,
        private WriteRunnerInterface $writes,
        private AccessGuard $access,
        private ArtifactContentStoreInterface $store,
        private KindDetector $detector,
        private PruningRule $pruning,
        private ArtifactKitSettingsProviderInterface $settings,
        private ClockInterface $clock,
        private IdGeneratorInterface $ids,
        private ?ArtifactStorageLimitsInterface $limits = null,
        private ?ArtifactMarkdownRendererInterface $markdown = null,
        private ?EventDispatcherInterface $events = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Publishes a new artifact into a scope.
     *
     * @throws ContentRefusedException
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws StoreUnavailableException
     * @throws LockConflictException
     */
    public function publishNew(ArtifactActor $actor, string $scopeKey, string $title, ArtifactContentSource $source): PublishResult
    {
        $title = self::title($title);
        $this->access->requireScope($actor, ArtifactAction::Publish, $scopeKey);
        $artifactId           = $this->ids->newId();
        [$kind, $bytes, $sha] = $this->prepare($scopeKey, $source);
        $reference            = $this->put($source, new ArtifactContentOwner($scopeKey, $artifactId, $actor->subject->key, $bytes, $sha));

        $this->writeAfterPut($reference, function () use ($actor, $scopeKey, $title, $artifactId, $kind, $reference, $bytes, $sha): void {
            $this->access->requireScope($actor, ArtifactAction::Publish, $scopeKey);
            $now = $this->clock->now();
            $id  = $this->artifacts->create($artifactId, $scopeKey, $title, $kind, $actor->subject->key, $now);
            // @igor-ignore - a database write through the repository or the gate; neither keeps state between requests.
            $this->artifacts->addVersion($id, new NewVersion(1, $kind, $reference, $bytes, $sha, $actor->subject->key, $actor->channel, $actor->tokenId, null, null, $now));
        });
        $this->keep([$reference]);
        $this->dispatch(new ArtifactPublished($artifactId, $scopeKey, 1, null, $actor->channel, $actor->subject->key, $actor->tokenId, false, null, null, false, false));

        return new PublishResult($artifactId, 1);
    }

    /**
     * Publishes a new version over an artifact. `$baseVersion` must be the current number, or nothing is saved.
     *
     * @throws ContentRefusedException
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws VersionConflictException
     * @throws StoreUnavailableException
     * @throws LockConflictException
     */
    public function publishVersion(ArtifactActor $actor, string $scopeKey, string $artifactId, int $baseVersion, ArtifactContentSource $source): PublishResult
    {
        $artifact = $this->live($scopeKey, $artifactId, false);
        $this->access->require($actor, ArtifactAction::Edit, $artifact);
        if ($artifact->currentVersion !== $baseVersion) {
            throw new VersionConflictException($artifact->currentVersion);
        }
        [$kind, $bytes, $sha] = $this->prepare($scopeKey, $source);
        $reference            = $this->put($source, new ArtifactContentOwner($scopeKey, $artifactId, $actor->subject->key, $bytes, $sha));

        /** @var array{0: ArtifactPublished, 1: list<string>} $done */
        $done = $this->writeAfterPut($reference, fn (): array => $this->replace($actor, $scopeKey, $artifactId, $baseVersion, ArtifactAction::Edit, static fn (int $number, DateTimeImmutable $now, array $versions): NewVersion => new NewVersion($number, $kind, $reference, $bytes, $sha, $actor->subject->key, $actor->channel, $actor->tokenId, null, null, $now)));
        $this->afterReplace([$reference], $done);

        return new PublishResult($artifactId, $done[0]->version);
    }

    /**
     * Restores an older version as a new version with the same content reference (contract 3.3). Stores nothing, so
     * no size, plan or token limit refuses it.
     *
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws VersionConflictException
     * @throws StoreUnavailableException
     * @throws LockConflictException
     */
    public function restore(ArtifactActor $actor, string $scopeKey, string $artifactId, int $number, int $baseVersion): PublishResult
    {
        /** @var array{0: ArtifactPublished, 1: list<string>, 2: string} $done */
        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $done = $this->writes->write(function () use ($actor, $scopeKey, $artifactId, $number, $baseVersion): array {
            $reference = '';
            // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
            $result = $this->replace($actor, $scopeKey, $artifactId, $baseVersion, ArtifactAction::Restore, static function (int $next, DateTimeImmutable $now, array $versions) use ($actor, $number, &$reference): NewVersion {
                $source    = self::version($versions, $number) ?? throw new ArtifactNotFoundException();
                $reference = $source->contentReference;

                return new NewVersion($next, $source->kind, $source->contentReference, $source->bytes, $source->sha256, $actor->subject->key, $actor->channel, $actor->tokenId, null, $number, $now);
            });

            return [$result[0], $result[1], $reference];
        });
        $this->afterReplace([$done[2]], [$done[0], $done[1]]);

        return new PublishResult($artifactId, $done[0]->version);
    }

    /**
     * Renames an artifact. `$readTitle` is the title the person read; if it changed meanwhile: 409 `title_changed`.
     *
     * @throws ContentRefusedException
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws TitleChangedException
     * @throws LockConflictException
     */
    public function rename(ArtifactActor $actor, string $scopeKey, string $artifactId, string $readTitle, string $title): void
    {
        $title = self::title($title);
        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $this->writes->write(function () use ($actor, $scopeKey, $artifactId, $readTitle, $title): void {
            $artifact = $this->live($scopeKey, $artifactId, true);
            $this->access->require($actor, ArtifactAction::Edit, $artifact);
            if ($artifact->title !== $readTitle) {
                throw new TitleChangedException();
            }
            $this->artifacts->rename($artifact->id, $title, $this->clock->now());
        });
        $this->dispatch(new ArtifactRenamed($artifactId, $scopeKey, $actor->channel, $actor->subject->key));
    }

    /**
     * Moves an artifact to the trash.
     *
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws LockConflictException
     */
    public function trash(ArtifactActor $actor, string $scopeKey, string $artifactId): void
    {
        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $this->writes->write(function () use ($actor, $scopeKey, $artifactId): void {
            $artifact = $this->live($scopeKey, $artifactId, true);
            $this->access->require($actor, ArtifactAction::Delete, $artifact);
            // @igor-ignore - a database write through the repository or the gate; neither keeps state between requests.
            $this->artifacts->setDeleted($artifact->id, $this->clock->now(), $actor->subject->key);
        });
        $this->dispatch(new ArtifactTrashed($artifactId, $scopeKey, $actor->channel, $actor->subject->key));
    }

    /**
     * Takes an artifact back out of the trash.
     *
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws LockConflictException
     */
    public function untrash(ArtifactActor $actor, string $scopeKey, string $artifactId): void
    {
        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $this->writes->write(function () use ($actor, $scopeKey, $artifactId): void {
            $artifact = $this->trashed($scopeKey, $artifactId, true);
            $this->requireTrash($actor, $artifact);
            // @igor-ignore - a database write through the repository or the gate; neither keeps state between requests.
            $this->artifacts->setDeleted($artifact->id, null, null);
        });
        $this->dispatch(new ArtifactRestoredFromTrash($artifactId, $scopeKey, $actor->channel, $actor->subject->key));
    }

    /**
     * Purges an artifact from the trash: the rows go, then the bytes (after the commit). A blocked artifact is
     * evidence and is never purged.
     *
     * @throws ArtifactNotFoundException
     * @throws LockConflictException
     */
    public function purge(ArtifactActor $actor, string $scopeKey, string $artifactId): void
    {
        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $references = $this->writes->write(function () use ($actor, $scopeKey, $artifactId): array {
            $artifact = $this->trashed($scopeKey, $artifactId, true);
            $this->requireTrash($actor, $artifact);

            return $this->deleteArtifact($artifact);
        });
        $this->expire($references);
        $this->dispatch(new ArtifactPurged($artifactId, $scopeKey, $actor->channel, $actor->subject->key));
    }

    /**
     * Blocks an artifact everywhere, trash and links included, without opening it (an instance administrator).
     *
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws LockConflictException
     */
    public function block(ArtifactActor $actor, string $artifactId): void
    {
        $this->setBlocked($actor, $artifactId, true);
    }

    /**
     * Unblocks an artifact (`blocked by` is kept).
     *
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws LockConflictException
     */
    public function unblock(ArtifactActor $actor, string $artifactId): void
    {
        $this->setBlocked($actor, $artifactId, false);
    }

    /**
     * The viewer's data: the artifact, its versions and the chosen version (null: the current one).
     *
     * @throws ArtifactNotFoundException
     * @throws StoreUnavailableException
     */
    public function view(ArtifactActor $actor, string $scopeKey, string $artifactId, ?int $version = null): ArtifactView
    {
        $artifact = $this->live($scopeKey, $artifactId, false);
        $this->access->require($actor, ArtifactAction::View, $artifact);
        $versions = $this->artifacts->versions($artifact->id);
        $selected = self::version($versions, $version ?? $artifact->currentVersion) ?? throw new ArtifactNotFoundException();

        return new ArtifactView($artifact, $versions, $selected, [
            'edit'    => $this->access->allows($actor, ArtifactAction::Edit, $artifact->target()),
            'restore' => $this->access->allows($actor, ArtifactAction::Restore, $artifact->target()),
            'delete'  => $this->access->allows($actor, ArtifactAction::Delete, $artifact->target()),
        ]);
    }

    /**
     * A page of the scope's list (live artifacts the actor may view; blocked ones are left out), and whether the
     * actor may publish.
     *
     * @throws ArtifactNotFoundException
     * @throws StoreUnavailableException
     */
    public function list(ArtifactActor $actor, string $scopeKey, int $page): ArtifactPage
    {
        $this->access->requireScope($actor, ArtifactAction::View, $scopeKey);
        $page              = max(1, $page);
        [$found, $hasNext] = $this->page($scopeKey, false, $page);
        $rows              = $this->access->visible($actor, $found);

        return new ArtifactPage($rows, $page, self::PAGE_SIZE, $hasNext, $this->access->allows($actor, ArtifactAction::Publish, new ArtifactTarget($scopeKey)));
    }

    /**
     * A page of the scope's trash: only what the actor may restore (contract 3.4). Blocked artifacts are not shown.
     *
     * @throws ArtifactNotFoundException
     * @throws StoreUnavailableException
     */
    public function trashList(ArtifactActor $actor, string $scopeKey, int $page): ArtifactPage
    {
        $this->access->requireScope($actor, ArtifactAction::View, $scopeKey);
        $page              = max(1, $page);
        $rows              = [];
        [$found, $hasNext] = $this->page($scopeKey, true, $page);
        foreach ($found as $artifact) {
            if ($this->access->allows($actor, ArtifactAction::Delete, $artifact->target())) {
                $rows[] = $artifact;
            }
        }

        return new ArtifactPage($rows, $page, self::PAGE_SIZE, $hasNext, false);
    }

    /**
     * A page of every artifact the actor may block (the administrator's list, contract 3.4): title and state only,
     * the content is never opened.
     *
     * @throws StoreUnavailableException
     */
    public function adminList(ArtifactActor $actor, int $page): ArtifactPage
    {
        $page              = max(1, $page);
        $rows              = [];
        [$found, $hasNext] = $this->page(null, false, $page);
        foreach ($found as $artifact) {
            if ($this->access->allows($actor, ArtifactAction::Block, $artifact->target())) {
                $rows[] = $artifact;
            }
        }

        return new ArtifactPage($rows, $page, self::PAGE_SIZE, $hasNext, false);
    }

    /**
     * The artifacts of a page and whether another page follows (one more row is read).
     *
     * @return array{0: list<ArtifactRecord>, 1: bool}
     */
    private function page(?string $scopeKey, bool $trash, int $page): array
    {
        $rows = $this->artifacts->page($scopeKey, $trash, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE + 1);

        return [array_slice($rows, 0, self::PAGE_SIZE), count($rows) > self::PAGE_SIZE];
    }

    /**
     * Purges what the trash timer allows (the daily command): artifacts in the trash for `trash_days`, never blocked
     * ones. Returns how many.
     *
     * @throws LockConflictException
     */
    public function purgeExpiredTrash(int $limit = 100): int
    {
        $before = $this->clock->now()->modify('-' . $this->settings->settings()->trashDays . ' days');
        $count  = 0;
        foreach ($this->artifacts->trashedBefore($before, $limit) as $candidate) {
            // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
            $references = $this->writes->write(function () use ($candidate, $before): array {
                $artifact = $this->artifacts->find($candidate->publicId, true);
                // Read again under the lock: taken out of the trash, or blocked, meanwhile.
                if (!$artifact instanceof ArtifactRecord || $artifact->isBlocked() || !$artifact->deletedAt instanceof DateTimeImmutable || $artifact->deletedAt > $before) {
                    return [];
                }

                return $this->deleteArtifact($artifact);
            });
            if ($references !== []) {
                $this->expire($references);
                $this->dispatch(new ArtifactPurged($candidate->publicId, $candidate->scopeKey, 'system', ''));
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Replaces the current version under the row lock: checks, inserts the new version, marks the old one replaced,
     * prunes, builds the event. Returns the event and the references of pruned versions no version uses any more.
     *
     * @param callable(int, DateTimeImmutable, list<VersionRecord>): NewVersion $make
     *
     * @return array{0: ArtifactPublished, 1: list<string>}
     */
    private function replace(ArtifactActor $actor, string $scopeKey, string $artifactId, int $baseVersion, ArtifactAction $action, callable $make): array
    {
        $artifact = $this->live($scopeKey, $artifactId, true);
        $this->access->require($actor, $action, $artifact);
        if ($artifact->currentVersion !== $baseVersion) {
            throw new VersionConflictException($artifact->currentVersion);
        }
        $now      = $this->clock->now();
        $versions = $this->artifacts->versions($artifact->id);
        $previous = self::version($versions, $artifact->currentVersion) ?? throw new ArtifactNotFoundException();
        $next     = $this->nextNumber($versions);
        $new      = $make($next, $now, $versions);

        $this->artifacts->markReplaced($artifact->id, $previous->number, $now);
        // @igor-ignore - a database write through the repository or the gate; neither keeps state between requests.
        $this->artifacts->addVersion($artifact->id, $new);
        // @igor-ignore - a database write through the repository or the gate; neither keeps state between requests.
        $this->artifacts->setCurrent($artifact->id, $next, $new->kind, $now);

        $after  = $this->artifacts->versions($artifact->id);
        $pruned = $this->pruning->prune($after, $previous->number, $now);
        $gone   = [];
        $ids    = [];
        foreach ($pruned as $version) {
            $ids[]  = $version->id;
            $gone[] = $version->contentReference;
        }
        $unused = [];
        if ($ids !== []) {
            $this->artifacts->deleteVersions($ids);
            $gone   = array_values(array_unique($gone));
            $unused = array_values(array_diff($gone, $this->artifacts->referencesInUse($gone)));
        }
        $contentAuthor = self::contentAuthor($versions, $previous);
        $actorKey      = $actor->subject->key;

        return [new ArtifactPublished(
            $artifactId,
            $scopeKey,
            $next,
            $previous->number,
            $actor->channel,
            $actorKey,
            $actor->tokenId,
            false,
            $previous->authorKey,
            $contentAuthor,
            $previous->authorKey !== $actorKey || $contentAuthor !== $actorKey,
            $previous->kind !== $new->kind,
            $new->restoredFrom,
        ), $unused];
    }

    /**
     * After a replace committed: keep the new reference, expire the pruned ones, send the event.
     *
     * @param list<string> $kept
     * @param array{0: ArtifactPublished, 1: list<string>} $done
     */
    private function afterReplace(array $kept, array $done): void
    {
        $this->keep($kept);
        $this->expire($done[1]);
        $this->dispatch($done[0]);
    }

    /**
     * Runs a write after `put()`: if it fails, only what this request stored is expired; an unknown outcome
     * (`CONFLICT_002`) expires nothing (the daily command removes it if no version uses it).
     *
     * @template T
     *
     * @param callable(int): T $work
     *
     * @return T
     */
    private function writeAfterPut(string $reference, callable $work): mixed
    {
        try {
            return $this->writes->write($work);
        } catch (LockConflictException $conflict) {
            if ($conflict->conflictCode === LockConflictException::NOT_APPLIED) {
                $this->expire([$reference]);
            }

            throw $conflict;
        } catch (Throwable $failure) {
            $this->expire([$reference]);

            throw $failure;
        }
    }

    /**
     * Checks size, plan and kind, and reads the bytes once (bounded by `max_bytes`).
     *
     * @throws ContentRefusedException
     *
     * @return array{0: ArtifactKind, 1: int, 2: string} kind, size, SHA-256
     */
    private function prepare(string $scopeKey, ArtifactContentSource $source): array
    {
        $max = $this->settings->settings()->maxBytes;
        if ($source->size > $max) {
            throw new ContentRefusedException(ContentRefusedException::TOO_LARGE);
        }
        if ($this->limits instanceof ArtifactStorageLimitsInterface && !$this->limits->mayStore($scopeKey, $source->size)) {
            throw new ContentRefusedException(ContentRefusedException::QUOTA);
        }
        try {
            $handle = $source->open();
        } catch (InvalidValueException) {
            throw new ContentRefusedException(ContentRefusedException::EMPTY);
        }
        try {
            $bytes = stream_get_contents($handle, $max + 1);
        } finally {
            fclose($handle);
        }
        // The file changed after it was checked (or says 0 bytes and has more): refused, never stored half.
        if ($bytes === false || strlen($bytes) !== $source->size) {
            throw new ContentRefusedException(ContentRefusedException::TOO_LARGE);
        }
        if ($bytes === '') {
            throw new ContentRefusedException(ContentRefusedException::EMPTY);
        }
        $kind = $this->detector->detect($bytes, $this->markdown instanceof ArtifactMarkdownRendererInterface);

        return [$kind, $source->size, hash('sha256', $bytes)];
    }

    /**
     * Stores the bytes, outside any transaction and lock.
     *
     * @throws StoreUnavailableException
     */
    private function put(ArtifactContentSource $source, ArtifactContentOwner $owner): string
    {
        try {
            $reference = $this->store->put($source, $owner);
        } catch (Throwable $failure) {
            throw new StoreUnavailableException($failure);
        }
        if ($reference === '' || strlen($reference) > 255) {
            throw new StoreUnavailableException();
        }

        return $reference;
    }

    /**
     * `keep()` after a commit; a failure is logged (the daily command repeats it).
     *
     * @param list<string> $references
     */
    private function keep(array $references): void
    {
        try {
            $this->store->keep($references);
        } catch (Throwable $failure) {
            $this->logger?->error('Artifact kit: keep() failed with {class}; the daily command repeats it.', ['class' => $failure::class]);
        }
    }

    /**
     * `expire()` after a commit; a failure is logged (the bytes are unreferenced; the daily command expires them).
     *
     * @param list<string> $references
     */
    private function expire(array $references): void
    {
        if ($references === []) {
            return;
        }
        try {
            $this->store->expire($references);
        } catch (Throwable $failure) {
            $this->logger?->error('Artifact kit: expire() failed with {class}; the daily command repeats it.', ['class' => $failure::class]);
        }
    }

    /**
     * Sends an event after the commit.
     */
    private function dispatch(object $event): void
    {
        $this->events?->dispatch($event);
    }

    /**
     * A live artifact of the scope (not deleted, not blocked), compared byte for byte; else 404.
     *
     * @throws ArtifactNotFoundException
     */
    private function live(string $scopeKey, string $artifactId, bool $forUpdate): ArtifactRecord
    {
        $artifact = $this->artifacts->find($artifactId, $forUpdate);
        if (!$artifact instanceof ArtifactRecord || $artifact->publicId !== $artifactId || $artifact->scopeKey !== $scopeKey || $artifact->isDeleted() || $artifact->isBlocked()) {
            throw new ArtifactNotFoundException();
        }

        return $artifact;
    }

    /**
     * An artifact of the scope in the trash, not blocked; else 404.
     *
     * @throws ArtifactNotFoundException
     */
    private function trashed(string $scopeKey, string $artifactId, bool $forUpdate): ArtifactRecord
    {
        $artifact = $this->artifacts->find($artifactId, $forUpdate);
        if (!$artifact instanceof ArtifactRecord || $artifact->publicId !== $artifactId || $artifact->scopeKey !== $scopeKey || !$artifact->isDeleted() || $artifact->isBlocked()) {
            throw new ArtifactNotFoundException();
        }

        return $artifact;
    }

    /**
     * Who may restore it from the trash may see it there (contract 3.4); everyone else gets 404.
     *
     * @throws ArtifactNotFoundException
     */
    private function requireTrash(ArtifactActor $actor, ArtifactRecord $artifact): void
    {
        if (!$this->access->allows($actor, ArtifactAction::Delete, $artifact->target())) {
            throw new ArtifactNotFoundException();
        }
    }

    /**
     * Block or unblock under the row lock.
     *
     * @throws ArtifactNotFoundException
     * @throws ActionForbiddenException
     * @throws LockConflictException
     */
    private function setBlocked(ArtifactActor $actor, string $artifactId, bool $blocked): void
    {
        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $artifact = $this->writes->write(function () use ($actor, $artifactId, $blocked): ArtifactRecord {
            $artifact = $this->artifacts->find($artifactId, true);
            if (!$artifact instanceof ArtifactRecord || $artifact->publicId !== $artifactId) {
                throw new ArtifactNotFoundException();
            }
            $this->access->require($actor, ArtifactAction::Block, $artifact);
            if ($blocked) {
                // @igor-ignore - a database write through the repository or the gate; neither keeps state between requests.
                $this->artifacts->setBlocked($artifact->id, $this->clock->now(), $actor->subject->key);
            } else {
                // @igor-ignore - a database write through the repository or the gate; neither keeps state between requests.
                $this->artifacts->setBlocked($artifact->id, null, null);
            }

            return $artifact;
        });
        $event = $blocked
            ? new ArtifactBlocked($artifactId, $artifact->scopeKey, $actor->channel, $actor->subject->key)
            : new ArtifactUnblocked($artifactId, $artifact->scopeKey, $actor->channel, $actor->subject->key);
        $this->dispatch($event);
    }

    /**
     * Deletes the rows of an artifact (inside the transaction) and returns its references, all unused now.
     *
     * @return list<string>
     */
    private function deleteArtifact(ArtifactRecord $artifact): array
    {
        $references = [];
        foreach ($this->artifacts->versions($artifact->id) as $version) {
            $references[] = $version->contentReference;
        }
        $this->artifacts->delete($artifact->id);

        return array_values(array_unique($references));
    }

    /**
     * The next number: one more than the highest ever kept (numbers of pruned versions are never reused because the
     * highest version is never pruned).
     *
     * @param list<VersionRecord> $versions
     */
    private function nextNumber(array $versions): int
    {
        $highest = 0;
        foreach ($versions as $version) {
            $highest = max($highest, $version->number);
        }

        return $highest + 1;
    }

    /**
     * The version of a number, or null.
     *
     * @param list<VersionRecord> $versions
     */
    private static function version(array $versions, int $number): ?VersionRecord
    {
        foreach ($versions as $version) {
            if ($version->number === $number) {
                return $version;
            }
        }

        return null;
    }

    /**
     * Who made the bytes of `$version` (contract 3.6): followed through `restored from`; when the chain is broken by
     * pruning, the oldest kept version with the same reference that is not a restore.
     *
     * @param list<VersionRecord> $versions
     */
    private static function contentAuthor(array $versions, VersionRecord $version): ?string
    {
        $current = $version;
        // Bounded: a chain is never longer than the versions it walks.
        for ($i = 0, $n = count($versions); $i < $n && $current->restoredFrom !== null; ++$i) {
            $next = self::version($versions, $current->restoredFrom);
            if (!$next instanceof VersionRecord) {
                foreach (array_reverse($versions) as $candidate) {
                    if ($candidate->contentReference === $current->contentReference && $candidate->restoredFrom === null) {
                        return $candidate->authorKey;
                    }
                }

                return $current->authorKey;
            }
            $current = $next;
        }

        return $current->authorKey;
    }

    /**
     * A usable title: trimmed, 1–200 characters, no control characters.
     *
     * @throws ContentRefusedException
     */
    private static function title(string $title): string
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > self::TITLE_MAX || preg_match('/^[^\p{Cc}]+$/Du', $title) !== 1) {
            throw new ContentRefusedException(ContentRefusedException::TITLE);
        }

        return $title;
    }
}
