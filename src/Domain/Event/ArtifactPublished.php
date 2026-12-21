<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Event;

/**
 * Sent after the commit of a publish or a restore (contract 3.6). Every value was read under the artifact's row lock.
 * No title and no content. The host sends the messages of the table of 3.6; nobody is told about an artifact they may
 * no longer view.
 */
final readonly class ArtifactPublished
{
    /**
     * @param string $artifactId the artifact's public id
     * @param string $scopeKey its scope
     * @param int $version the new current version
     * @param int|null $replacedVersion the version it replaced; null for a new artifact
     * @param string $channel web, api or mcp
     * @param string $actorKey the person (with a token: the token's owner)
     * @param string|null $tokenId the token (0.2.0); null on the web
     * @param bool $firstByThisToken the token's first publish in this scope (always false on the web)
     * @param string|null $previousAuthorKey author of the replaced version (null: none, or erased)
     * @param string|null $contentAuthorKey who made the replaced bytes, followed through `restored from`
     * @param bool $replacedOtherAuthor either of the two is another person
     * @param bool $kindChanged the kind differs from the replaced version's
     * @param int|null $restoredFrom the version whose bytes a restore reused; null for a publish
     */
    public function __construct(
        public string $artifactId,
        public string $scopeKey,
        public int $version,
        public ?int $replacedVersion,
        public string $channel,
        public string $actorKey,
        public ?string $tokenId,
        public bool $firstByThisToken,
        public ?string $previousAuthorKey,
        public ?string $contentAuthorKey,
        public bool $replacedOtherAuthor,
        public bool $kindChanged,
        public ?int $restoredFrom = null,
    ) {
    }
}
