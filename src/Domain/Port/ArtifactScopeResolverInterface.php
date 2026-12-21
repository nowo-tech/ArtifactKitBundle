<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

/**
 * Which scope a page is about (contract 5). Required: without it the container does not build. The pages carry the
 * scope in their path (`{prefix}/s/{scope}/…`); the resolver turns that value into the host's scope key, or null when
 * there is no such scope (answered 404 like any other refusal).
 */
interface ArtifactScopeResolverInterface
{
    /**
     * The scope key of a route value, or null.
     */
    public function scopeKey(string $routeValue): ?string;

    /**
     * The route value of a scope key (the inverse of {@see self::scopeKey()}).
     */
    public function routeValue(string $scopeKey): string;
}
