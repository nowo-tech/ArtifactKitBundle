<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactRecord;
use Nowo\ArtifactKitBundle\Domain\Artifact\NewVersion;
use Nowo\ArtifactKitBundle\Domain\Artifact\VersionRecord;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;

/**
 * The kit's own tables (contract 3.1). Every key is compared byte for byte (binary NO PAD columns and `===` again in
 * PHP). Writes run inside {@see WriteRunnerInterface}; `find(…, true)` takes the artifact's row lock.
 */
interface ArtifactRepositoryInterface
{
    /**
     * An artifact by public id (null when unknown); `$forUpdate` locks its row until the transaction ends.
     */
    public function find(string $publicId, bool $forUpdate = false): ?ArtifactRecord;

    /**
     * Inserts an artifact whose current version is 1 and returns its internal id.
     */
    public function create(string $publicId, string $scopeKey, string $title, ArtifactKind $kind, string $creatorKey, DateTimeImmutable $at): int;

    /**
     * Sets the current version and its kind.
     */
    public function setCurrent(int $artifactId, int $version, ArtifactKind $kind, DateTimeImmutable $at): void;

    /**
     * Changes the title.
     */
    public function rename(int $artifactId, string $title, DateTimeImmutable $at): void;

    /**
     * Moves to the trash (`$at` set) or takes back out of it (null).
     */
    public function setDeleted(int $artifactId, ?DateTimeImmutable $at, ?string $by): void;

    /**
     * Blocks (`$at` set) or unblocks (null). `blocked_by` is kept on unblock (contract 3.4).
     */
    public function setBlocked(int $artifactId, ?DateTimeImmutable $at, ?string $by): void;

    /**
     * Every version of an artifact, newest first.
     *
     * @return list<VersionRecord>
     */
    public function versions(int $artifactId): array;

    /**
     * Inserts a version.
     */
    public function addVersion(int $artifactId, NewVersion $version): void;

    /**
     * Sets `replaced_at` of a version (the only change a version ever gets).
     */
    public function markReplaced(int $artifactId, int $number, DateTimeImmutable $at): void;

    /**
     * Deletes versions by internal id.
     *
     * @param list<int> $versionIds
     */
    public function deleteVersions(array $versionIds): void;

    /**
     * Deletes an artifact and its versions.
     */
    public function delete(int $artifactId): void;

    /**
     * Which of `$references` a version of any artifact still uses.
     *
     * @param list<string> $references
     *
     * @return list<string>
     */
    public function referencesInUse(array $references): array;

    /**
     * Artifacts of a scope (null: every scope), live or in the trash, newest change first.
     *
     * @return list<ArtifactRecord>
     */
    public function page(?string $scopeKey, bool $trash, int $offset, int $limit): array;

    /**
     * How many artifacts {@see self::page()} walks.
     */
    public function count(?string $scopeKey, bool $trash): int;

    /**
     * Artifacts in the trash since before `$before` that are not blocked (the trash timer).
     *
     * @return list<ArtifactRecord>
     */
    public function trashedBefore(DateTimeImmutable $before, int $limit): array;

    /**
     * References in use, by version id after `$afterVersionId`, at most `$limit` (the daily `keep()`).
     *
     * @return array<int, string> version id => reference
     */
    public function referencesAfter(int $afterVersionId, int $limit): array;

    /**
     * Versions a person published, by version id after `$afterVersionId` (the export).
     *
     * @return list<array{artifact: ArtifactRecord, version: VersionRecord}>
     */
    public function authoredBy(string $personKey, int $afterVersionId, int $limit): array;

    /**
     * Erasure (contract 3.5): the person's author, creator, deleted-by, blocked-by and token-label values are removed.
     * Returns the rows changed.
     */
    public function erase(string $personKey): int;
}
