<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * The content store or the access policy failed: 503 (contract 5.1, rule 2).
 */
final class StoreUnavailableException extends RuntimeException implements ArtifactKitException
{
    /**
     * Wraps the cause (never shown).
     */
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('unavailable', 0, $previous);
    }
}
