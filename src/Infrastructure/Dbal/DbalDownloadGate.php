<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\ParameterType;
use Nowo\ArtifactKitBundle\Domain\Artifact\DownloadClaim;
use Nowo\ArtifactKitBundle\Domain\Exception\DownloadRefusedException;
use Nowo\ArtifactKitBundle\Domain\Port\DownloadGateInterface;
use Throwable;

use function is_array;
use function is_numeric;
use function sprintf;

/**
 * The exact limits of 4.6 in the database. One short transaction per load: it takes the one gate row (an `UPDATE`,
 * which locks the row on MySQL, MariaDB and PostgreSQL and takes SQLite's write lock), waits at most 1 second for it,
 * counts the ticket's starts again under the lock, the person's, the artifact's and all open loads, and writes. The
 * gate row is created on first use by a duplicate-safe insert. Stateless.
 */
final readonly class DbalDownloadGate implements DownloadGateInterface
{
    /** Seconds to wait for the gate row. */
    private const WAIT = 1;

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
    public function exhausted(string $ticketId, int $maxStarts): bool
    {
        $starts = $this->connection->fetchOne(sprintf('SELECT starts FROM %s WHERE ticket_id = ?', $this->tables->openRead()), [$ticketId]);

        return is_numeric($starts) && (int) $starts >= $maxStarts;
    }

    /**
     * {@inheritDoc}
     */
    public function enter(DownloadClaim $claim): int
    {
        $this->ensureGateRow();
        try {
            return DbalSql::withLockTimeout($this->connection, self::WAIT, function () use ($claim): int {
                $this->connection->beginTransaction();
                try {
                    DbalSql::localLockTimeout($this->connection, self::WAIT);
                    $place = $this->count($claim);
                    $this->connection->commit();

                    return $place;
                } catch (Throwable $failure) {
                    $this->rollBack();

                    throw $failure;
                }
            });
        } catch (DriverException $failure) {
            throw DbalSql::isLockWait($failure) ? new DownloadRefusedException(DownloadRefusedException::BUSY) : $failure;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function leave(int $place, DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(sprintf('UPDATE %s SET open_until = NULL WHERE id = ?', $this->tables->openRead()), [$place], [ParameterType::INTEGER]);
    }

    /**
     * {@inheritDoc}
     */
    public function released(string $ticketId): bool
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT open_until FROM %s WHERE ticket_id = ?', $this->tables->openRead()), [$ticketId]);

        return is_array($row) && $row['open_until'] === null;
    }

    /**
     * {@inheritDoc}
     */
    public function forget(DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE forget_at < ?', $this->tables->openRead()), [DbalSql::time($now)]);
    }

    /**
     * {@inheritDoc}
     */
    public function forgetSubject(string $subjectKind, string $subjectKey): int
    {
        return (int) $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE subject_kind = ? AND subject_key = ?', $this->tables->openRead()), [$subjectKind, $subjectKey]);
    }

    /**
     * Under the gate row: the counts and the write. Returns the place (the row id).
     *
     * @throws DownloadRefusedException
     */
    private function count(DownloadClaim $claim): int
    {
        $table = $this->tables->openRead();
        $now   = DbalSql::time($claim->now);
        // The lock: every load of every server goes through this row.
        $this->connection->executeStatement(sprintf('UPDATE %s SET touched = 1 - touched WHERE id = 1', $this->tables->gate()));
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE forget_at < ?', $table), [$now]);

        $row = $this->connection->fetchAssociative(sprintf('SELECT id, starts, open_until FROM %s WHERE ticket_id = ?', $table), [$claim->ticketId]);
        if (is_array($row) && (!is_numeric($row['starts']) || (int) $row['starts'] >= $claim->maxStarts || ($row['open_until'] !== null && DbalSql::readTime($row['open_until']) > $claim->now))) {
            throw new DownloadRefusedException(DownloadRefusedException::TICKET);
        }
        if ($this->open('subject_kind = ? AND subject_key = ?', [$claim->subjectKind, $claim->subjectKey], $now) >= $claim->perPerson) {
            throw new DownloadRefusedException(DownloadRefusedException::PERSON);
        }
        if ($this->open('artifact = ?', [$claim->artifact], $now) >= $claim->perArtifact) {
            throw new DownloadRefusedException(DownloadRefusedException::ARTIFACT);
        }
        if ($this->open('1 = 1', [], $now) >= $claim->total) {
            throw new DownloadRefusedException(DownloadRefusedException::TOTAL);
        }
        if (is_array($row) && is_numeric($row['id'])) {
            $this->connection->executeStatement(sprintf('UPDATE %s SET starts = starts + 1, open_until = ? WHERE id = ?', $table), [DbalSql::time($claim->placeUntil), (int) $row['id']], [ParameterType::STRING, ParameterType::INTEGER]);

            return (int) $row['id'];
        }
        $this->connection->insert($table, [
            'subject_kind' => $claim->subjectKind,
            'subject_key'  => $claim->subjectKey,
            'artifact'     => $claim->artifact,
            'ticket_id'    => $claim->ticketId,
            'starts'       => 1,
            'open_until'   => DbalSql::time($claim->placeUntil),
            'forget_at'    => DbalSql::time($claim->forgetAt),
        ]);
        $id = $this->connection->fetchOne(sprintf('SELECT id FROM %s WHERE ticket_id = ?', $table), [$claim->ticketId]);

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * Open loads matching a condition.
     *
     * @param list<string> $params
     */
    private function open(string $condition, array $params, string $now): int
    {
        $count = $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s AND open_until IS NOT NULL AND open_until > ?', $this->tables->openRead(), $condition), [...$params, $now]);

        return is_numeric($count) ? (int) $count : 0;
    }

    /**
     * The one gate row, created on first use (duplicate-safe on every platform).
     */
    private function ensureGateRow(): void
    {
        $gate = $this->tables->gate();
        if ($this->connection->fetchOne(sprintf('SELECT id FROM %s WHERE id = 1', $gate)) !== false) {
            return;
        }
        try {
            $this->connection->insert($gate, ['id' => 1, 'touched' => 0]);
        } catch (Throwable) {
            // Another load created it at the same moment.
        }
    }

    /**
     * Rolls back what is open; if that fails, closes the connection (the lost-savepoint pattern of REQ-RUNTIME-003).
     */
    private function rollBack(): void
    {
        try {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        } catch (Throwable) {
            $this->connection->close();
        }
    }
}
