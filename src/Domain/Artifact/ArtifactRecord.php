<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Artifact;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactTarget;

/**
 * One artifact row (contract 3.1), as read.
 */
final readonly class ArtifactRecord
{
    /**
     * @param int $id internal id (never in a URL)
     * @param string $publicId random UUID used in URLs
     * @param string $scopeKey the scope
     * @param string $title at most 200 characters
     * @param ArtifactKind $kind kind of the current version
     * @param int $currentVersion number of the current version
     * @param string|null $creatorKey creator (null after erasure)
     * @param DateTimeImmutable $createdAt creation
     * @param DateTimeImmutable $updatedAt last publish, restore, rename or state change
     * @param DateTimeImmutable|null $deletedAt in the trash since
     * @param string|null $deletedBy who moved it to the trash
     * @param DateTimeImmutable|null $blockedAt blocked since
     * @param string|null $blockedBy the administrator who blocked it
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public string $scopeKey,
        public string $title,
        public ArtifactKind $kind,
        public int $currentVersion,
        public ?string $creatorKey,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $deletedAt,
        public ?string $deletedBy,
        public ?DateTimeImmutable $blockedAt,
        public ?string $blockedBy,
    ) {
    }

    /**
     * The access-policy target of this artifact.
     */
    public function target(): ArtifactTarget
    {
        return new ArtifactTarget($this->scopeKey, $this->publicId, $this->creatorKey);
    }

    /**
     * Whether it is in the trash.
     */
    public function isDeleted(): bool
    {
        return $this->deletedAt instanceof DateTimeImmutable;
    }

    /**
     * Whether an administrator blocked it.
     */
    public function isBlocked(): bool
    {
        return $this->blockedAt instanceof DateTimeImmutable;
    }
}
