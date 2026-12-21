<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application\Settings;

use Nowo\ArtifactKitBundle\Application\Ticket\TicketKeyring;
use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;

use function intdiv;
use function max;
use function parse_url;
use function preg_match;
use function preg_replace;
use function rtrim;

use const PHP_URL_HOST;

/**
 * The runtime settings (contract 5.2, "Configuration"; REQ-RUNTIME-004). `scripts`, `contentBaseUrl`,
 * `downloadsTotal`, `downloadsWorkers` and `requireFetchMetadata` come only from the environment; the ticket key is not
 * here ({@see TicketKeyring}). The `sandbox` value is not a setting.
 */
final readonly class ArtifactKitSettings
{
    /** Default and largest page sizes (contract 4.6, "Size"). */
    public const DEFAULT_MAX_BYTES = 1048576;

    /** Largest `max_bytes` (10 MB, only after `check-isolation` passes at that size). */
    public const LIMIT_MAX_BYTES = 10485760;

    /** Largest MCP content (contract 7; 0.2.0). */
    public const MCP_BASE64_MAX = 737280;

    /**
     * @param bool $scripts HTML runs its scripts (env only; off by default, owner decision O2)
     * @param string|null $contentBaseUrl separate content origin (`https://content.example`), on another host than `$appOrigin`; null = same host (env only)
     * @param int $maxBytes largest page (1 MB default, at most 10 MB)
     * @param int $trashDays days in the trash before the daily command purges
     * @param int $ticketSeconds time to start a load (10 to 120)
     * @param int $downloadsSeconds longest download (the web server's write limit must hold no worker longer)
     * @param int $downloadsTotal loads at once over all servers (env only, required)
     * @param int $downloadsWorkers PHP workers over all servers (env only, required; the check wants total ≤ workers / 4)
     * @param int $downloadsPerPerson loads at once per person (4)
     * @param int $contentRequestsPerMinute content route requests per person and minute (120)
     * @param int $mcpMaxContentBytes MCP content limit (0.2.0; can only lower the fixed limits)
     * @param bool $requireFetchMetadata refuse a missing `Sec-Fetch-Dest` (env only; on by default)
     * @param string|null $appOrigin the host application's origin, for `frame-ancestors` when the content has its own site (env only)
     *
     * @throws InvalidValueException on a value out of range
     */
    public function __construct(
        public bool $scripts = false,
        public ?string $contentBaseUrl = null,
        public int $maxBytes = self::DEFAULT_MAX_BYTES,
        public int $trashDays = 30,
        public int $ticketSeconds = 60,
        public int $downloadsSeconds = 60,
        public int $downloadsTotal = 4,
        public int $downloadsWorkers = 16,
        public int $downloadsPerPerson = 4,
        public int $contentRequestsPerMinute = 120,
        public int $mcpMaxContentBytes = self::MCP_BASE64_MAX,
        public bool $requireFetchMetadata = true,
        public ?string $appOrigin = null,
    ) {
        if ($maxBytes < 1 || $maxBytes > self::LIMIT_MAX_BYTES) {
            throw new InvalidValueException('max_bytes');
        }
        if ($ticketSeconds < 10 || $ticketSeconds > 120) {
            throw new InvalidValueException('ticket_seconds');
        }
        if ($trashDays < 1 || $downloadsSeconds < 1 || $downloadsTotal < 1 || $downloadsWorkers < 1 || $downloadsPerPerson < 1 || $contentRequestsPerMinute < 1 || $mcpMaxContentBytes < 1) {
            throw new InvalidValueException('limits');
        }
        if ($contentBaseUrl !== null && preg_match('#^https://[a-z0-9.-]+(?::\d{1,5})?$#D', $contentBaseUrl) !== 1) {
            throw new InvalidValueException('content_base_url');
        }
        if ($appOrigin !== null && preg_match('#^https?://[a-z0-9.-]+(?::\d{1,5})?$#D', $appOrigin) !== 1) {
            throw new InvalidValueException('app_origin');
        }
        if ($contentBaseUrl !== null && $appOrigin === null) {
            throw new InvalidValueException('app_origin');
        }
        // Cookies ignore the port: a content site on the application's own host separates nothing.
        if ($contentBaseUrl !== null && self::host($contentBaseUrl) === self::host((string) $appOrigin)) {
            throw new InvalidValueException('content_base_url');
        }
    }

    /**
     * The content site's origin as a request shows it (no default port), or null when it is the application's.
     */
    public function contentOrigin(): ?string
    {
        return $this->contentBaseUrl === null ? null : preg_replace('/:0*443$/D', '', $this->contentBaseUrl);
    }

    /**
     * The host of an origin, without a final dot.
     */
    private static function host(string $origin): string
    {
        return rtrim((string) parse_url($origin, PHP_URL_HOST), '.');
    }

    /**
     * Loads of one artifact at once: half of the total, at least 1 (contract 4.6).
     */
    public function perArtifact(): int
    {
        return max(1, intdiv($this->downloadsTotal, 2));
    }

    /**
     * Seconds after the start of a load at which its place is free again after a crash: 30 after `downloads.seconds`.
     */
    public function placeSeconds(): int
    {
        return $this->downloadsSeconds + 30;
    }
}
