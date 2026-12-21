<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

/**
 * The host's plan limits (contract 5). Optional: without it only the kit's own limits apply. A restore stores nothing
 * and is never asked (contract 3.3).
 */
interface ArtifactStorageLimitsInterface
{
    /**
     * Whether the scope may store `$bytes` more bytes.
     */
    public function mayStore(string $scopeKey, int $bytes): bool;
}
