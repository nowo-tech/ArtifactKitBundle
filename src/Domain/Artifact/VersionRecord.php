<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Artifact;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;

/**
 * One version row (contract 3.1), as read. Never changed, except `replacedAt`.
 */
final readonly class VersionRecord
{
    /**
     * @param int $id internal id
     * @param int $number version number, unique per artifact
     * @param ArtifactKind $kind kind of these bytes
     * @param string $contentReference the store's reference (several versions of one artifact may share it)
     * @param int $bytes byte count
     * @param string $sha256 lowercase hex SHA-256
     * @param string|null $authorKey who published it (null after erasure)
     * @param string $channel web, api or mcp
     * @param string|null $tokenId the token (0.2.0)
     * @param string|null $tokenLabel the token's label at publishing (0.2.0; erased with the person)
     * @param int|null $restoredFrom the version whose bytes a restore reused
     * @param DateTimeImmutable $createdAt when it was made (and became current)
     * @param DateTimeImmutable|null $replacedAt when it stopped being current (null: the current one)
     */
    public function __construct(
        public int $id,
        public int $number,
        public ArtifactKind $kind,
        public string $contentReference,
        public int $bytes,
        public string $sha256,
        public ?string $authorKey,
        public string $channel,
        public ?string $tokenId,
        public ?string $tokenLabel,
        public ?int $restoredFrom,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $replacedAt,
    ) {
    }

    /**
     * Seconds it was (or has been until `$now`) the current version.
     */
    public function secondsCurrent(DateTimeImmutable $now): int
    {
        return ($this->replacedAt ?? $now)->getTimestamp() - $this->createdAt->getTimestamp();
    }

    /**
     * Whether a client token made it.
     */
    public function byToken(): bool
    {
        return $this->tokenId !== null;
    }
}
