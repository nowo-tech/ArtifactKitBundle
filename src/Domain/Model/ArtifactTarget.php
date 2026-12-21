<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Model;

/**
 * What an action is about (contract 5.1): the scope, and the artifact (null: the scope itself, to list or to publish a
 * new artifact) with its creator.
 */
final readonly class ArtifactTarget
{
    /**
     * @param string $scopeKey the host's scope key (project, tenant)
     * @param string|null $artifactId the artifact's public id; null = about the scope
     * @param string|null $creatorKey the creator's subject key (null after an erasure, or for a scope)
     */
    public function __construct(
        public string $scopeKey,
        public ?string $artifactId = null,
        public ?string $creatorKey = null,
    ) {
    }
}
