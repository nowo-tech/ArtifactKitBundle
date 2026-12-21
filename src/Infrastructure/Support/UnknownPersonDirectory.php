<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Support;

use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPersonDirectoryInterface;

/**
 * The default directory: every name is unknown, so the pages say "Unknown person" (contract 5).
 */
final readonly class UnknownPersonDirectory implements ArtifactPersonDirectoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function displayName(string $subjectKind, string $subjectKey): ?string
    {
        return null;
    }
}
