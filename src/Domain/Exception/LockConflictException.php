<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * A database lock conflict (REQ-RUNTIME-003): 409 with `X-Conflict-Code`. `CONFLICT_001`: the write did not happen
 * (lock timeout, deadlock after the replays); `CONFLICT_002`: its outcome is unknown (a lost savepoint or commit).
 */
final class LockConflictException extends RuntimeException implements ArtifactKitException
{
    /** The write did not happen; try again. */
    public const NOT_APPLIED = 'CONFLICT_001';

    /** The outcome is unknown; read before trying again. */
    public const UNKNOWN = 'CONFLICT_002';

    /**
     * @param string $conflictCode {@see self::NOT_APPLIED} or {@see self::UNKNOWN}
     */
    public function __construct(public readonly string $conflictCode, ?Throwable $previous = null)
    {
        parent::__construct($conflictCode, 0, $previous);
    }
}
