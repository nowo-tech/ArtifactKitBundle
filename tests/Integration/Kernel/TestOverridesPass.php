<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Kernel;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function in_array;
use function str_starts_with;

/**
 * Test-only: the mock clock as `clock`, and the kit's services public.
 */
final class TestOverridesPass implements CompilerPassInterface
{
    private const PUBLIC = ['event_dispatcher', 'security.token_storage', 'translator', 'doctrine.dbal.default_connection', 'router', 'request_stack', 'security.csrf.token_manager'];

    public function process(ContainerBuilder $container): void
    {
        $container->setAlias('clock', 'test.mock_clock')->setPublic(true);
        foreach ($container->getDefinitions() as $id => $definition) {
            if ($this->exposed($id)) {
                $definition->setPublic(true);
            }
        }
        foreach ($container->getAliases() as $id => $alias) {
            if ($this->exposed($id)) {
                $alias->setPublic(true);
            }
        }
    }

    private function exposed(string $id): bool
    {
        return str_starts_with($id, 'nowo_artifact_kit.') || str_starts_with($id, 'Nowo\\ArtifactKitBundle\\') || in_array($id, self::PUBLIC, true);
    }
}
