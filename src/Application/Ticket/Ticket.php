<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application\Ticket;

use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;

/**
 * What a ticket holds (contract 4.1): format number, random id, artifact, version number, scope, subject, view
 * context, purpose and time. Only the server can read it ({@see TicketCodec}).
 */
final readonly class Ticket
{
    /** The format of this release. */
    public const FORMAT = 1;

    /** A frame load of an artifact version. */
    public const PURPOSE_CONTENT = 'content';

    /** A load of the built-in check page of `nowo:artifact-kit:check-isolation` (no artifact, no data). */
    public const PURPOSE_CHECK = 'check';

    /**
     * @param string $id 32 lowercase hex characters (128 random bits)
     * @param string $artifactId the artifact's public id ('' for a check)
     * @param int $version the version number (0 for a check)
     * @param string $scopeKey the scope ('' for a check)
     * @param ArtifactSubject $subject who may load it
     * @param string|null $viewContext the host's view context, unchanged
     * @param string $purpose {@see self::PURPOSE_CONTENT} or {@see self::PURPOSE_CHECK}
     * @param int $issuedAt Unix time it was made
     */
    public function __construct(
        public string $id,
        public string $artifactId,
        public int $version,
        public string $scopeKey,
        public ArtifactSubject $subject,
        public ?string $viewContext,
        public string $purpose,
        public int $issuedAt,
    ) {
    }

    /**
     * Whether a load may still start at `$now` (life `$seconds`, 5 seconds for clock differences either way).
     */
    public function startsAt(int $now, int $seconds): bool
    {
        return $now <= $this->issuedAt + $seconds + 5 && $now >= $this->issuedAt - 5;
    }

    /**
     * Unix time after which the ticket can start nothing.
     */
    public function endsAt(int $seconds): int
    {
        return $this->issuedAt + $seconds + 5;
    }
}
