<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Read-only mapping of `<prefix>artifact_kit_version` (contract 3.1): unique (artifact, number); never changed except
 * `replaced_at`. Rows are written through DBAL only.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'artifact_kit_version')]
#[ORM\UniqueConstraint(name: 'artifact_kit_version_number_uniq', columns: ['artifact_id', 'number'])]
#[ORM\Index(name: 'artifact_kit_version_reference_idx', columns: ['content_reference'])]
#[ORM\Index(name: 'artifact_kit_version_author_idx', columns: ['author_key'])]
#[ORM\Index(name: 'artifact_kit_version_token_idx', columns: ['token_id'])]
class ArtifactVersion
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\GeneratedValue]
        #[ORM\Column(name: 'id', type: 'integer')]
        public readonly int $id,
        #[ORM\ManyToOne(targetEntity: Artifact::class)]
        #[ORM\JoinColumn(name: 'artifact_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        public readonly Artifact $artifact,
        #[ORM\Column(name: 'number', type: 'integer')]
        public readonly int $number,
        #[ORM\Column(name: 'kind', type: 'string', length: 16)]
        public readonly string $kind,
        #[ORM\Column(name: 'content_reference', type: 'string', length: 255)]
        public readonly string $contentReference,
        #[ORM\Column(name: 'bytes', type: 'integer')]
        public readonly int $bytes,
        #[ORM\Column(name: 'sha256', type: 'string', length: 64)]
        public readonly string $sha256,
        #[ORM\Column(name: 'author_key', type: 'string', length: 190, nullable: true)]
        public readonly ?string $authorKey,
        #[ORM\Column(name: 'channel', type: 'string', length: 16)]
        public readonly string $channel,
        #[ORM\Column(name: 'token_id', type: 'string', length: 64, nullable: true)]
        public readonly ?string $tokenId,
        #[ORM\Column(name: 'token_label', type: 'string', length: 100, nullable: true)]
        public readonly ?string $tokenLabel,
        #[ORM\Column(name: 'restored_from', type: 'integer', nullable: true)]
        public readonly ?int $restoredFrom,
        #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'replaced_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $replacedAt,
    ) {
    }
}
