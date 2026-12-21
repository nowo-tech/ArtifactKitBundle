<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Exception;

use RuntimeException;

/**
 * `baseVersion` is not the current version: 409 `version_conflict` with the current number, and nothing saved
 * (contract 3.3). Never carries `X-Conflict-Code`.
 */
final class VersionConflictException extends RuntimeException implements ArtifactKitException
{
    /**
     * @param int $currentVersion the current version number
     */
    public function __construct(public readonly int $currentVersion)
    {
        parent::__construct('version_conflict');
    }
}
