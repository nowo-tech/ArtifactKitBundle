<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Artifact;

/**
 * What a publish or a restore made: the artifact and its new current version.
 */
final readonly class PublishResult
{
    /**
     * @param string $artifactId the artifact's public id
     * @param int $version the new current version
     */
    public function __construct(public string $artifactId, public int $version)
    {
    }
}
