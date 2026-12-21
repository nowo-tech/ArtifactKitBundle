<?php

declare(strict_types=1);

namespace App\Artifact;

use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPageAddressInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactScopeResolverInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function array_key_exists;

/**
 * Scope resolver and page address (contract 5): the route value of a team is its scope key; the page of an artifact is
 * the kit's own viewer page, as an absolute address (`webUrl`).
 */
final readonly class DemoScopes implements ArtifactScopeResolverInterface, ArtifactPageAddressInterface
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function scopeKey(string $routeValue): ?string
    {
        return array_key_exists($routeValue, Teams::TEAMS) ? $routeValue : null;
    }

    public function routeValue(string $scopeKey): string
    {
        return $scopeKey;
    }

    public function webUrl(string $scopeKey, string $artifactId, ?int $version = null): string
    {
        $params = ['scope' => $this->routeValue($scopeKey), 'id' => $artifactId] + ($version === null ? [] : ['version' => $version]);

        return $this->urls->generate('nowo_artifact_kit_view', $params, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
