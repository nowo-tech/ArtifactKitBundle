<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

/**
 * A display name for a person key (contract 5). Optional: without it the pages say "Unknown person". The kit cuts the
 * name to 80 characters, removes line breaks and direction marks, and shows it inside `<bdi>` (contract 6.1).
 */
interface ArtifactPersonDirectoryInterface
{
    /**
     * The name of a person, or null when unknown.
     */
    public function displayName(string $subjectKind, string $subjectKey): ?string;
}
