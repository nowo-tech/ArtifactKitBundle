<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Event;

/**
 * Sent after the commit when an artifact was purged (rows deleted; bytes expired after the commit) (contract 5.1, rule 5). No title and no content.
 */
final readonly class ArtifactPurged
{
    /**
     * @param string $artifactId the artifact's public id
     * @param string $scopeKey its scope
     * @param string $channel the actor's channel
     * @param string $actorKey the actor's subject key
     */
    public function __construct(
        public string $artifactId,
        public string $scopeKey,
        public string $channel,
        public string $actorKey,
    ) {
    }
}
