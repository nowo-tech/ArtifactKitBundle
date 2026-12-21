<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Read-only mapping of `<prefix>artifact_kit_open_read` (contract 3.1, 4.6): one row per ticket (or download) with its
 * starts and its open place, kept until the ticket has ended (about three minutes). No log of who opened what.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'artifact_kit_open_read')]
#[ORM\UniqueConstraint(name: 'artifact_kit_open_read_ticket_uniq', columns: ['ticket_id'])]
#[ORM\Index(name: 'artifact_kit_open_read_subject_idx', columns: ['subject_kind', 'subject_key', 'open_until'])]
#[ORM\Index(name: 'artifact_kit_open_read_artifact_idx', columns: ['artifact', 'open_until'])]
#[ORM\Index(name: 'artifact_kit_open_read_forget_idx', columns: ['forget_at'])]
class ArtifactOpenRead
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\GeneratedValue]
        #[ORM\Column(name: 'id', type: 'integer')]
        public readonly int $id,
        #[ORM\Column(name: 'subject_kind', type: 'string', length: 16)]
        public readonly string $subjectKind,
        #[ORM\Column(name: 'subject_key', type: 'string', length: 190)]
        public readonly string $subjectKey,
        #[ORM\Column(name: 'artifact', type: 'string', length: 36)]
        public readonly string $artifact,
        #[ORM\Column(name: 'ticket_id', type: 'string', length: 32)]
        public readonly string $ticketId,
        #[ORM\Column(name: 'starts', type: 'integer')]
        public readonly int $starts,
        #[ORM\Column(name: 'open_until', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $openUntil,
        #[ORM\Column(name: 'forget_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $forgetAt,
    ) {
    }
}
