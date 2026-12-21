<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPageAddressInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactScopeResolverInterface;

use function in_array;
use function substr;

/**
 * Scopes `team-a` and `team-b` (route value = scope key, prefixed `s-` in the key), and the page address of the kit.
 */
final class HostScopes implements ArtifactScopeResolverInterface, ArtifactPageAddressInterface
{
    public const SCOPES = ['team-a', 'team-b'];

    public function scopeKey(string $routeValue): ?string
    {
        return in_array($routeValue, self::SCOPES, true) ? 's-' . $routeValue : null;
    }

    public function routeValue(string $scopeKey): string
    {
        return substr($scopeKey, 2);
    }

    public function webUrl(string $scopeKey, string $artifactId, ?int $version = null): string
    {
        return 'https://app.test/artifacts/s/' . $this->routeValue($scopeKey) . '/a/' . $artifactId . ($version === null ? '' : '?version=' . $version);
    }
}
