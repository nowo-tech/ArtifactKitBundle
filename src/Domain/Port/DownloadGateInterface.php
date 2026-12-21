<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Artifact\DownloadClaim;
use Nowo\ArtifactKitBundle\Domain\Exception\DownloadRefusedException;

/**
 * The exact download limits of 4.6, kept in the database (`open_read`, and the one `gate` row as their lock).
 */
interface DownloadGateInterface
{
    /**
     * Plain read, before the gate: whether the ticket has no loads left (contract 4.6, ZOG-v-L4). Only a shortcut;
     * {@see self::enter()} counts again under the lock.
     */
    public function exhausted(string $ticketId, int $maxStarts): bool;

    /**
     * One short transaction: takes the gate row (waits 1 second at most), counts, writes. Returns the place.
     *
     * @throws DownloadRefusedException
     */
    public function enter(DownloadClaim $claim): int;

    /**
     * Frees the place when the download ended (the row stays until its ticket has ended).
     */
    public function leave(int $place, DateTimeImmutable $now): void;

    /**
     * Removes rows whose ticket ended. Returns how many.
     */
    public function forget(DateTimeImmutable $now): int;

    /**
     * Removes the rows of a subject (erasure). Returns how many.
     */
    public function forgetSubject(string $subjectKind, string $subjectKey): int;

    /**
     * Whether the last load of a ticket has freed its place (`nowo:artifact-kit:check-isolation` reads it after a
     * stalled reader). False while the place is held, and when the ticket is unknown.
     */
    public function released(string $ticketId): bool;
}
