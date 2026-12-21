<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Artifact;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;

/**
 * A version to insert (contract 3.1).
 */
final readonly class NewVersion
{
    /**
     * @param int $number version number
     * @param ArtifactKind $kind kind of the bytes
     * @param string $contentReference the store's reference
     * @param int $bytes byte count
     * @param string $sha256 lowercase hex SHA-256
     * @param string $authorKey the publishing person
     * @param string $channel web, api or mcp
     * @param string|null $tokenId the token (0.2.0)
     * @param string|null $tokenLabel the token's label (0.2.0)
     * @param int|null $restoredFrom the version whose bytes a restore reused
     * @param DateTimeImmutable $createdAt now
     */
    public function __construct(
        public int $number,
        public ArtifactKind $kind,
        public string $contentReference,
        public int $bytes,
        public string $sha256,
        public string $authorKey,
        public string $channel,
        public ?string $tokenId,
        public ?string $tokenLabel,
        public ?int $restoredFrom,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
