<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Content;

/**
 * Who and what a stored object belongs to (contract 5.2, ZOG-M5): scope, artifact, the publishing person, byte count
 * and SHA-256 of the bytes.
 */
final readonly class ArtifactContentOwner
{
    /**
     * @param string $scopeKey the artifact's scope
     * @param string $artifactId the artifact's public id
     * @param string $personKey the publishing person's subject key
     * @param int $bytes byte count
     * @param string $sha256 lowercase hex SHA-256
     */
    public function __construct(
        public string $scopeKey,
        public string $artifactId,
        public string $personKey,
        public int $bytes,
        public string $sha256,
    ) {
    }
}
