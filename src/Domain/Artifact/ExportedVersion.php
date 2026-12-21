<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Artifact;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;

/**
 * One version of a person's export (contract 3.5).
 */
final readonly class ExportedVersion
{
    /**
     * @param string $artifactId the artifact's public id
     * @param string $title its current title
     * @param int $number the version number
     * @param ArtifactKind $kind the kind
     * @param DateTimeImmutable $createdAt when it was published
     * @param string $bytes the bytes
     */
    public function __construct(
        public string $artifactId,
        public string $title,
        public int $number,
        public ArtifactKind $kind,
        public DateTimeImmutable $createdAt,
        public string $bytes,
    ) {
    }
}
