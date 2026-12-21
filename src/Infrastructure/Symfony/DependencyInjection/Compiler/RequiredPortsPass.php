<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler;

use Nowo\ArtifactKitBundle\Domain\Port\ArtifactAccessPolicyInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactMarkdownRendererInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPageAddressInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPersonDirectoryInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactScopeResolverInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactStorageLimitsInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactSubjectKeyResolverInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactViewContextProviderInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Support\NullViewContextProvider;
use Nowo\ArtifactKitBundle\Infrastructure\Support\UnknownPersonDirectory;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Security\UserIdentifierSubjectKeyResolver;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

use function sprintf;

/**
 * The host ports of contract 5. **Required** ones (scope resolver, access policy, content store, page address): the
 * container does not build without them. Optional ones get the kit's default: view context null (own rights only),
 * "Unknown person", no store limits, no Markdown (refused). The kit never ships a policy that says yes.
 */
final class RequiredPortsPass implements CompilerPassInterface
{
    /** Parameter set by the extension (the pass does nothing in a container without the kit's services). */
    public const LOADED = 'nowo_artifact_kit.loaded';

    /** Required ports. */
    public const REQUIRED = [
        ArtifactScopeResolverInterface::class => 'the scope resolver (which scope a page is about)',
        ArtifactAccessPolicyInterface::class  => 'the access policy (may this person do this, here?)',
        ArtifactContentStoreInterface::class  => 'the content store (set nowo_artifact_kit.store.adapter, or alias the interface)',
        ArtifactPageAddressInterface::class   => 'the page address (full address of an artifact page)',
    ];

    /** Optional ports and their defaults. */
    public const DEFAULTS = [
        ArtifactViewContextProviderInterface::class => NullViewContextProvider::class,
        ArtifactPersonDirectoryInterface::class     => UnknownPersonDirectory::class,
        ArtifactSubjectKeyResolverInterface::class  => UserIdentifierSubjectKeyResolver::class,
    ];

    /** Optional ports that stay absent (null in the services). */
    public const NULLABLE = [ArtifactStorageLimitsInterface::class, ArtifactMarkdownRendererInterface::class];

    /**
     * Checks the required ports and aliases the defaults.
     *
     * @throws InvalidArgumentException when a required port is missing
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(self::LOADED)) {
            return;
        }
        foreach (self::REQUIRED as $port => $what) {
            if (!$container->has($port)) {
                throw new InvalidArgumentException(sprintf('nowo_artifact_kit needs %s: register a service for %s (contract 5).', $what, $port));
            }
        }
        foreach (self::DEFAULTS as $port => $default) {
            if (!$container->has($port)) {
                $container->setAlias($port, $default);
            }
        }
    }
}
