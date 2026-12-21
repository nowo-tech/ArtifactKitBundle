<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Artifact;

/**
 * The viewer's data: the artifact, its versions (newest first), the version shown, and what the actor may do.
 */
final readonly class ArtifactView
{
    /**
     * @param list<VersionRecord> $versions
     * @param array{edit: bool, restore: bool, delete: bool} $may
     */
    public function __construct(
        public ArtifactRecord $artifact,
        public array $versions,
        public VersionRecord $selected,
        public array $may,
    ) {
    }

    /**
     * The version this view shows, as a record of the current version or an older one.
     */
    public function isCurrent(): bool
    {
        return $this->selected->number === $this->artifact->currentVersion;
    }
}
