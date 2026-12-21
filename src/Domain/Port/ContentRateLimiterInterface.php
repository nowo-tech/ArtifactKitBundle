<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

/**
 * The content route's request rate per person (contract 7, "content route 120/min"). A load refused because its
 * ticket is used up is not counted (contract 4.6).
 */
interface ContentRateLimiterInterface
{
    /**
     * Counts one request of the subject; false when over the limit.
     */
    public function consume(string $subjectKind, string $subjectKey, int $perMinute): bool;
}
