<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\DbalArtifactRepository;

/**
 * Read-only mapping of `<prefix>artifact_kit_artifact` (contract 3.1), for schema tools and migrations. Rows are
 * written through DBAL only ({@see DbalArtifactRepository}).
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'artifact_kit_artifact')]
#[ORM\UniqueConstraint(name: 'artifact_kit_artifact_public_uniq', columns: ['public_id'])]
#[ORM\Index(name: 'artifact_kit_artifact_scope_idx', columns: ['scope_key', 'deleted_at', 'updated_at'])]
#[ORM\Index(name: 'artifact_kit_artifact_trash_idx', columns: ['deleted_at', 'blocked_at'])]
class Artifact
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\GeneratedValue]
        #[ORM\Column(name: 'id', type: 'integer')]
        public readonly int $id,
        #[ORM\Column(name: 'public_id', type: 'string', length: 36)]
        public readonly string $publicId,
        #[ORM\Column(name: 'scope_key', type: 'string', length: 190)]
        public readonly string $scopeKey,
        #[ORM\Column(name: 'title', type: 'string', length: 200)]
        public readonly string $title,
        #[ORM\Column(name: 'kind', type: 'string', length: 16)]
        public readonly string $kind,
        #[ORM\Column(name: 'current_version', type: 'integer')]
        public readonly int $currentVersion,
        #[ORM\Column(name: 'creator_key', type: 'string', length: 190, nullable: true)]
        public readonly ?string $creatorKey,
        #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $updatedAt,
        #[ORM\Column(name: 'deleted_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $deletedAt,
        #[ORM\Column(name: 'deleted_by', type: 'string', length: 190, nullable: true)]
        public readonly ?string $deletedBy,
        #[ORM\Column(name: 'blocked_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $blockedAt,
        #[ORM\Column(name: 'blocked_by', type: 'string', length: 190, nullable: true)]
        public readonly ?string $blockedBy,
    ) {
    }
}
