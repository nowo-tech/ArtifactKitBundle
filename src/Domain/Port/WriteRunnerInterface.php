<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

/**
 * Runs one write in a database transaction (REQ-RUNTIME-003): the work may run again after a deadlock or a lock wait
 * timeout (it re-reads everything it needs). It receives the attempt number.
 */
interface WriteRunnerInterface
{
    /**
     * Runs `$work` in a transaction and returns its result.
     *
     * @template T
     *
     * @param callable(int): T $work
     *
     * @return T
     */
    public function write(callable $work): mixed;
}
