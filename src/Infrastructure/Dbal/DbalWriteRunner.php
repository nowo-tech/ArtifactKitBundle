<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Exception\RetryableException;
use Nowo\ArtifactKitBundle\Domain\Exception\ArtifactKitException;
use Nowo\ArtifactKitBundle\Domain\Exception\LockConflictException;
use Nowo\ArtifactKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\TransactionContract\LockConflictExceptionInterface;
use Nowo\TransactionContract\TransactionRunnerInterface;
use Nowo\TransactionContract\TransientStorageFailure;
use Nowo\TransactionDoctrine\ConflictCodeResolver;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitInterface;

/**
 * A transaction-doctrine write unit (replay after a deadlock or lock wait timeout; full jitter) around one DBAL
 * transaction on the kit's connection (`DoctrineTransactionRunner::forConnection()`: savepoint-aware nesting, the
 * lost-savepoint pattern of REQ-RUNTIME-003). Every row lock waits at most `$lockSeconds`. A conflict that survives the
 * replays becomes {@see LockConflictException}: `CONFLICT_001` when nothing was committed, `CONFLICT_002` when the
 * outcome is unknown. The kit's own exceptions pass unchanged.
 */
final readonly class DbalWriteRunner implements WriteRunnerInterface
{
    /**
     * @param WriteUnitInterface $writeUnit the kit's write unit
     * @param TransactionRunnerInterface $transactions `DoctrineTransactionRunner::forConnection()` on the same connection
     * @param Connection $connection the kit's connection
     * @param int $lockSeconds longest wait for a row lock
     */
    public function __construct(
        private WriteUnitInterface $writeUnit,
        private TransactionRunnerInterface $transactions,
        private Connection $connection,
        private int $lockSeconds = 5,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function write(callable $work): mixed
    {
        try {
            return DbalSql::withLockTimeout($this->connection, $this->lockSeconds, function () use ($work): mixed {
                $attempt = 0;

                // @igor-ignore - the write unit runs the closure once per attempt and keeps nothing.
                return $this->writeUnit->run(function () use (&$attempt, $work): mixed {
                    $current = ++$attempt;

                    // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
                    return $this->transactions->run(function () use ($work, $current): mixed {
                        DbalSql::localLockTimeout($this->connection, $this->lockSeconds);

                        return $work($current);
                    });
                });
            });
        } catch (ArtifactKitException $own) {
            throw $own;
        } catch (LockConflictExceptionInterface|TransientStorageFailure|RetryableException|ConnectionLost $conflict) {
            throw new LockConflictException(ConflictCodeResolver::forFailure($conflict)->value, $conflict);
        }
    }
}
