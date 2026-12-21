<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

use function is_numeric;
use function is_string;
use function sprintf;
use function substr;

/**
 * SQL helpers shared by the store and the gate: timestamps (UTC, second precision), row locks, and lock time limits
 * (REQ-RUNTIME-003 rule 9: every lock has a time limit). Stateless.
 */
final class DbalSql
{
    /** Timestamp format of the kit's columns (UTC, second precision). */
    public const FORMAT = 'Y-m-d H:i:s';

    /**
     * ` FOR UPDATE` on MySQL / MariaDB / PostgreSQL; nothing on SQLite (its write transactions are serialised).
     */
    public static function forUpdate(Connection $connection): string
    {
        $platform = $connection->getDatabasePlatform();

        return $platform instanceof AbstractMySQLPlatform || $platform instanceof PostgreSQLPlatform ? ' FOR UPDATE' : '';
    }

    /**
     * A timestamp as stored (UTC).
     */
    public static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    /**
     * A stored timestamp (UTC), or null.
     */
    public static function readTime(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat('!' . self::FORMAT, substr($value, 0, 19), new DateTimeZone('UTC'));

        return $time instanceof DateTimeImmutable ? $time : null;
    }

    /**
     * Runs `$work` with a lock wait limit of `$seconds` on this connection, and restores the previous limit after
     * (the connection is shared with the host and kept between requests in worker mode). MySQL / MariaDB: the session's
     * `innodb_lock_wait_timeout`; PostgreSQL: `SET LOCAL lock_timeout` inside the transaction `$work` opens (applied
     * by {@see self::localLockTimeout()}); SQLite: its own busy timeout.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public static function withLockTimeout(Connection $connection, int $seconds, callable $work): mixed
    {
        if (!$connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return $work();
        }
        $previous = $connection->fetchOne('SELECT @@SESSION.innodb_lock_wait_timeout');
        $connection->executeStatement(sprintf('SET SESSION innodb_lock_wait_timeout = %d', $seconds));
        try {
            return $work();
        } finally {
            $connection->executeStatement(sprintf('SET SESSION innodb_lock_wait_timeout = %d', is_numeric($previous) ? (int) $previous : 50));
        }
    }

    /**
     * Whether a driver failure is a lock wait given up or a deadlock: DBAL's retryable failures, and PostgreSQL's
     * `lock_timeout` (SQLSTATE 55P03, which DBAL does not map).
     */
    public static function isLockWait(DriverException $failure): bool
    {
        return $failure instanceof RetryableException || $failure->getSQLState() === '55P03';
    }

    /**
     * On PostgreSQL, inside an open transaction: `SET LOCAL lock_timeout` (ends with the transaction).
     */
    public static function localLockTimeout(Connection $connection, int $seconds): void
    {
        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            $connection->executeStatement(sprintf("SET LOCAL lock_timeout = '%ds'", $seconds));
        }
    }
}
