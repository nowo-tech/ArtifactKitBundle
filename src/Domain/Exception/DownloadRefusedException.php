<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Exception;

use RuntimeException;

/**
 * A load was refused by the limits of 4.6: per person or per ticket (429), per artifact, in total or the gate was busy
 * (503).
 */
final class DownloadRefusedException extends RuntimeException implements ArtifactKitException
{
    /** The person has the most loads open (429, "You have several artifacts loading."). */
    public const PERSON = 'person';

    /** The ticket has a load open or no loads left (429). */
    public const TICKET = 'ticket';

    /** Half of the total is loading this artifact (503). */
    public const ARTIFACT = 'artifact';

    /** `downloads.total` reached (503, "Many people are opening artifacts now."). */
    public const TOTAL = 'total';

    /** The gate row was not obtained within 1 second (503). */
    public const BUSY = 'busy';

    /** The person's request rate (429). */
    public const RATE = 'rate';

    /**
     * @param string $limit one of the constants
     */
    public function __construct(public readonly string $limit)
    {
        parent::__construct($limit);
    }

    /**
     * 429 for the person's own limits, 503 for the shared ones.
     */
    public function status(): int
    {
        return match ($this->limit) {
            self::PERSON, self::TICKET, self::RATE => 429,
            default                                => 503,
        };
    }
}
