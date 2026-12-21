<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Artifact;

use DateTimeImmutable;

/**
 * One load asking for a place (contract 4.6): who, which artifact, which ticket, and the limits in force.
 */
final readonly class DownloadClaim
{
    /**
     * @param string $subjectKind subject kind
     * @param string $subjectKey subject key
     * @param string $artifact the artifact's public id (or a fixed name for the check page)
     * @param string $ticketId the ticket's random id (a download gets one of its own)
     * @param int $maxStarts loads the ticket may start in all (3; 1 for a download)
     * @param DateTimeImmutable $now now
     * @param DateTimeImmutable $placeUntil the place is free after this, also after a crash (`downloads.seconds` + 30)
     * @param DateTimeImmutable $forgetAt the row goes after this (the ticket has ended and the place is free)
     * @param int $perPerson loads at once per person
     * @param int $perArtifact loads at once per artifact
     * @param int $total loads at once in all
     */
    public function __construct(
        public string $subjectKind,
        public string $subjectKey,
        public string $artifact,
        public string $ticketId,
        public int $maxStarts,
        public DateTimeImmutable $now,
        public DateTimeImmutable $placeUntil,
        public DateTimeImmutable $forgetAt,
        public int $perPerson,
        public int $perArtifact,
        public int $total,
    ) {
    }
}
