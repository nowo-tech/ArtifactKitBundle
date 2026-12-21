<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

/**
 * The full address of an artifact's page, `webUrl` (contract 5 and 7). Required: without it the container does not
 * build. The kit ships a router-based implementation of its own viewer page (`web.page_address: router`, the default).
 * No answer of the kit ever holds a ticket address.
 */
interface ArtifactPageAddressInterface
{
    /**
     * The absolute address of the artifact's page; `$version` adds `?version=N`.
     */
    public function webUrl(string $scopeKey, string $artifactId, ?int $version = null): string;
}
