<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

/**
 * The full address of an artifact's page, `webUrl` (contract 5 and 7). Required: without it the container does not
 * build. The host answers the address of the page that shows the kit's viewer (often the kit's own viewer route).
 * No answer of the kit ever holds a ticket address.
 */
interface ArtifactPageAddressInterface
{
    /**
     * The absolute address of the artifact's page; `$version` adds `?version=N`.
     */
    public function webUrl(string $scopeKey, string $artifactId, ?int $version = null): string;
}
