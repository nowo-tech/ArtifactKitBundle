<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactRecord;
use Nowo\ArtifactKitBundle\Domain\Artifact\NewVersion;
use Nowo\ArtifactKitBundle\Domain\Artifact\VersionRecord;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactRepositoryInterface;

use function array_values;
use function in_array;
use function is_numeric;
use function is_string;
use function sprintf;
use function str_replace;

/**
 * The kit's tables through DBAL (contract 3.1): no entity manager is flushed. Keys are matched by binary NO PAD columns
 * and checked again with `===` (REQ-SEC-006). Stateless.
 */
final readonly class DbalArtifactRepository implements ArtifactRepositoryInterface
{
    /** Columns of an artifact row. */
    private const ARTIFACT_COLUMNS = 'id, public_id, scope_key, title, kind, current_version, creator_key, created_at, updated_at, deleted_at, deleted_by, blocked_at, blocked_by';

    /** Columns of a version row. */
    private const VERSION_COLUMNS = 'id, number, kind, content_reference, bytes, sha256, author_key, channel, token_id, token_label, restored_from, created_at, replaced_at';

    /**
     * @param Connection $connection the kit's connection
     * @param TableNames $tables the table names
     */
    public function __construct(private Connection $connection, private TableNames $tables)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function find(string $publicId, bool $forUpdate = false): ?ArtifactRecord
    {
        $row = $this->connection->fetchAssociative(
            sprintf('SELECT %s FROM %s WHERE public_id = ?%s', self::ARTIFACT_COLUMNS, $this->tables->artifact(), $forUpdate ? DbalSql::forUpdate($this->connection) : ''),
            [$publicId],
        );
        if ($row === false) {
            return null;
        }
        $artifact = self::artifact($row);

        return $artifact instanceof ArtifactRecord && $artifact->publicId === $publicId ? $artifact : null;
    }

    /**
     * {@inheritDoc}
     */
    public function create(string $publicId, string $scopeKey, string $title, ArtifactKind $kind, string $creatorKey, DateTimeImmutable $at): int
    {
        $this->connection->insert($this->tables->artifact(), [
            'public_id'       => $publicId,
            'scope_key'       => $scopeKey,
            'title'           => $title,
            'kind'            => $kind->value,
            'current_version' => 1,
            'creator_key'     => $creatorKey,
            'created_at'      => DbalSql::time($at),
            'updated_at'      => DbalSql::time($at),
        ]);
        $id = $this->connection->fetchOne(sprintf('SELECT id FROM %s WHERE public_id = ?', $this->tables->artifact()), [$publicId]);

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * {@inheritDoc}
     */
    public function setCurrent(int $artifactId, int $version, ArtifactKind $kind, DateTimeImmutable $at): void
    {
        $this->connection->update($this->tables->artifact(), ['current_version' => $version, 'kind' => $kind->value, 'updated_at' => DbalSql::time($at)], ['id' => $artifactId]);
    }

    /**
     * {@inheritDoc}
     */
    public function rename(int $artifactId, string $title, DateTimeImmutable $at): void
    {
        $this->connection->update($this->tables->artifact(), ['title' => $title, 'updated_at' => DbalSql::time($at)], ['id' => $artifactId]);
    }

    /**
     * {@inheritDoc}
     */
    public function setDeleted(int $artifactId, ?DateTimeImmutable $at, ?string $by): void
    {
        $this->connection->update($this->tables->artifact(), ['deleted_at' => $at instanceof DateTimeImmutable ? DbalSql::time($at) : null, 'deleted_by' => $by], ['id' => $artifactId]);
    }

    /**
     * {@inheritDoc}
     */
    public function setBlocked(int $artifactId, ?DateTimeImmutable $at, ?string $by): void
    {
        $values = ['blocked_at' => $at instanceof DateTimeImmutable ? DbalSql::time($at) : null];
        if ($at instanceof DateTimeImmutable) {
            $values['blocked_by'] = $by;
        }
        $this->connection->update($this->tables->artifact(), $values, ['id' => $artifactId]);
    }

    /**
     * {@inheritDoc}
     */
    public function versions(int $artifactId): array
    {
        $versions = [];
        foreach ($this->connection->fetchAllAssociative(sprintf('SELECT %s FROM %s WHERE artifact_id = ? ORDER BY number DESC', self::VERSION_COLUMNS, $this->tables->version()), [$artifactId], [ParameterType::INTEGER]) as $row) {
            $version = self::version($row);
            if ($version instanceof VersionRecord) {
                $versions[] = $version;
            }
        }

        return $versions;
    }

    /**
     * {@inheritDoc}
     */
    public function addVersion(int $artifactId, NewVersion $version): void
    {
        $this->connection->insert($this->tables->version(), [
            'artifact_id'       => $artifactId,
            'number'            => $version->number,
            'kind'              => $version->kind->value,
            'content_reference' => $version->contentReference,
            'bytes'             => $version->bytes,
            'sha256'            => $version->sha256,
            'author_key'        => $version->authorKey,
            'channel'           => $version->channel,
            'token_id'          => $version->tokenId,
            'token_label'       => $version->tokenLabel,
            'restored_from'     => $version->restoredFrom,
            'created_at'        => DbalSql::time($version->createdAt),
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function markReplaced(int $artifactId, int $number, DateTimeImmutable $at): void
    {
        $this->connection->update($this->tables->version(), ['replaced_at' => DbalSql::time($at)], ['artifact_id' => $artifactId, 'number' => $number]);
    }

    /**
     * {@inheritDoc}
     */
    public function deleteVersions(array $versionIds): void
    {
        if ($versionIds === []) {
            return;
        }
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE id IN (?)', $this->tables->version()), [$versionIds], [ArrayParameterType::INTEGER]);
    }

    /**
     * {@inheritDoc}
     */
    public function delete(int $artifactId): void
    {
        $this->connection->delete($this->tables->version(), ['artifact_id' => $artifactId]);
        $this->connection->delete($this->tables->artifact(), ['id' => $artifactId]);
    }

    /**
     * {@inheritDoc}
     */
    public function referencesInUse(array $references): array
    {
        if ($references === []) {
            return [];
        }
        $used = [];
        foreach ($this->connection->fetchFirstColumn(sprintf('SELECT DISTINCT content_reference FROM %s WHERE content_reference IN (?)', $this->tables->version()), [array_values($references)], [ArrayParameterType::STRING]) as $reference) {
            if (is_string($reference) && in_array($reference, $references, true)) {
                $used[] = $reference;
            }
        }

        return $used;
    }

    /**
     * {@inheritDoc}
     */
    public function page(?string $scopeKey, bool $trash, int $offset, int $limit): array
    {
        [$where, $params] = $this->listFilter($scopeKey, $trash);
        $rows             = $this->connection->fetchAllAssociative(
            sprintf('SELECT %s FROM %s WHERE %s ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d', self::ARTIFACT_COLUMNS, $this->tables->artifact(), $where, $limit, $offset),
            $params,
        );

        return $this->artifacts($rows, $scopeKey);
    }

    /**
     * {@inheritDoc}
     */
    public function count(?string $scopeKey, bool $trash): int
    {
        [$where, $params] = $this->listFilter($scopeKey, $trash);
        $count            = $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s', $this->tables->artifact(), $where), $params);

        return is_numeric($count) ? (int) $count : 0;
    }

    /**
     * {@inheritDoc}
     */
    public function trashedBefore(DateTimeImmutable $before, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            sprintf('SELECT %s FROM %s WHERE deleted_at IS NOT NULL AND deleted_at <= ? AND blocked_at IS NULL ORDER BY deleted_at ASC, id ASC LIMIT %d', self::ARTIFACT_COLUMNS, $this->tables->artifact(), $limit),
            [DbalSql::time($before)],
        );

        return $this->artifacts($rows, null);
    }

    /**
     * {@inheritDoc}
     */
    public function referencesAfter(int $afterVersionId, int $limit): array
    {
        $references = [];
        foreach ($this->connection->fetchAllAssociative(sprintf('SELECT id, content_reference FROM %s WHERE id > ? ORDER BY id ASC LIMIT %d', $this->tables->version(), $limit), [$afterVersionId], [ParameterType::INTEGER]) as $row) {
            if (is_numeric($row['id']) && is_string($row['content_reference'])) {
                $references[(int) $row['id']] = $row['content_reference'];
            }
        }

        return $references;
    }

    /**
     * {@inheritDoc}
     */
    public function authoredBy(string $personKey, int $afterVersionId, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            sprintf('SELECT v.id AS v_id, v.number, v.kind AS v_kind, v.content_reference, v.bytes, v.sha256, v.author_key, v.channel, v.token_id, v.token_label, v.restored_from, v.created_at AS v_created_at, v.replaced_at, a.%s FROM %s v INNER JOIN %s a ON a.id = v.artifact_id WHERE v.author_key = ? AND v.id > ? ORDER BY v.id ASC LIMIT %d', self::aliased(), $this->tables->version(), $this->tables->artifact(), $limit),
            [$personKey, $afterVersionId],
            [ParameterType::STRING, ParameterType::INTEGER],
        );
        $result = [];
        foreach ($rows as $row) {
            $artifact = self::artifact($row);
            $version  = self::version(['id' => $row['v_id'], 'kind' => $row['v_kind'], 'created_at' => $row['v_created_at']] + $row);
            if ($artifact instanceof ArtifactRecord && $version instanceof VersionRecord && $version->authorKey === $personKey) {
                $result[] = ['artifact' => $artifact, 'version' => $version];
            }
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function erase(string $personKey): int
    {
        $changed = $this->connection->executeStatement(sprintf('UPDATE %s SET author_key = NULL, token_label = NULL WHERE author_key = ?', $this->tables->version()), [$personKey]);
        foreach (['creator_key', 'deleted_by', 'blocked_by'] as $column) {
            $changed += $this->connection->executeStatement(sprintf('UPDATE %s SET %s = NULL WHERE %s = ?', $this->tables->artifact(), $column, $column), [$personKey]);
        }

        return (int) $changed;
    }

    /**
     * The WHERE of a list.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function listFilter(?string $scopeKey, bool $trash): array
    {
        // The instance list (no scope) shows everything, blocked and in the trash: it is where blocks are lifted.
        if ($scopeKey === null) {
            return ['1 = 1', []];
        }
        // A scope never sees a blocked artifact, in its list or in its trash (contract 3.4).
        $where = ($trash ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL') . ' AND blocked_at IS NULL AND scope_key = ?';

        return [$where, [$scopeKey]];
    }

    /**
     * The artifact columns with the `a.` alias (after the first, which the query prefixes).
     */
    private static function aliased(): string
    {
        return str_replace(', ', ', a.', self::ARTIFACT_COLUMNS);
    }

    /**
     * Artifacts of rows, the scope checked again byte for byte.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<ArtifactRecord>
     */
    private function artifacts(array $rows, ?string $scopeKey): array
    {
        $artifacts = [];
        foreach ($rows as $row) {
            $artifact = self::artifact($row);
            if ($artifact instanceof ArtifactRecord && ($scopeKey === null || $artifact->scopeKey === $scopeKey)) {
                $artifacts[] = $artifact;
            }
        }

        return $artifacts;
    }

    /**
     * An artifact of a row, or null when the row is damaged.
     *
     * @param array<string, mixed> $row
     */
    private static function artifact(array $row): ?ArtifactRecord
    {
        $kind    = is_string($row['kind'] ?? null) ? ArtifactKind::tryFrom($row['kind']) : null;
        $created = DbalSql::readTime($row['created_at'] ?? null);
        $updated = DbalSql::readTime($row['updated_at'] ?? null);
        if (!is_numeric($row['id'] ?? null) || !is_string($row['public_id'] ?? null) || !is_string($row['scope_key'] ?? null) || !is_string($row['title'] ?? null)
            || $kind === null || !is_numeric($row['current_version'] ?? null) || !$created instanceof DateTimeImmutable || !$updated instanceof DateTimeImmutable) {
            return null;
        }

        return new ArtifactRecord(
            (int) $row['id'],
            $row['public_id'],
            $row['scope_key'],
            $row['title'],
            $kind,
            (int) $row['current_version'],
            self::text($row['creator_key'] ?? null),
            $created,
            $updated,
            DbalSql::readTime($row['deleted_at'] ?? null),
            self::text($row['deleted_by'] ?? null),
            DbalSql::readTime($row['blocked_at'] ?? null),
            self::text($row['blocked_by'] ?? null),
        );
    }

    /**
     * A version of a row, or null when the row is damaged.
     *
     * @param array<string, mixed> $row
     */
    private static function version(array $row): ?VersionRecord
    {
        $kind    = is_string($row['kind'] ?? null) ? ArtifactKind::tryFrom($row['kind']) : null;
        $created = DbalSql::readTime($row['created_at'] ?? null);
        if (!is_numeric($row['id'] ?? null) || !is_numeric($row['number'] ?? null) || $kind === null || !is_string($row['content_reference'] ?? null)
            || !is_numeric($row['bytes'] ?? null) || !is_string($row['sha256'] ?? null) || !is_string($row['channel'] ?? null) || !$created instanceof DateTimeImmutable) {
            return null;
        }

        return new VersionRecord(
            (int) $row['id'],
            (int) $row['number'],
            $kind,
            $row['content_reference'],
            (int) $row['bytes'],
            $row['sha256'],
            self::text($row['author_key'] ?? null),
            $row['channel'],
            self::text($row['token_id'] ?? null),
            self::text($row['token_label'] ?? null),
            is_numeric($row['restored_from'] ?? null) ? (int) $row['restored_from'] : null,
            $created,
            DbalSql::readTime($row['replaced_at'] ?? null),
        );
    }

    /**
     * A nullable text column.
     */
    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
