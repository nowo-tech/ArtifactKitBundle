<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\DependencyInjection;

use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface;
use Nowo\ArtifactKitBundle\Bridge\StorageKit\ArtifactFileContext;
use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection\SettingsFactory;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Security\UserIdentifierSubjectKeyResolver;
use Nowo\ArtifactKitBundle\NowoArtifactKitBundle;
use Nowo\ArtifactKitBundle\Tests\Fixtures\StorageKit\FakeStorageKit;
use Nowo\ArtifactKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Throwable;

use function getmypid;
use function is_dir;
use function mkdir;
use function sys_get_temp_dir;

/**
 * The wiring of contract 5: required ports, the shipped stores, the environment-only settings, the mapping prepend.
 */
final class WiringTest extends KernelTestCase
{
    #[Test]
    public function theStorageKitAdapterStoresThroughItsOwnContext(): void
    {
        $this->boot([], ['storage_kit' => true]);
        $id    = $this->publish('<!DOCTYPE html><p>kit</p>')->artifactId;
        $files = $this->service('test.storage_kit', FakeStorageKit::class);
        self::assertCount(1, $files->files);
        self::assertSame(['sync 00000000-0000-4000-8000-000000000001'], $files->calls);
        $view     = $this->operations()->view(self::actor('bob'), 's-team-a', $id);
        $delivery = $this->gateway()->open((string) $this->gateway()->issue(self::actor('bob'), $view->artifact, 1));
        self::assertSame('<!DOCTYPE html><p>kit</p>', $delivery->stream?->read(100));
        $this->gateway()->finish($delivery);
        $context = $this->service(ArtifactFileContext::class, ArtifactFileContext::class);
        self::assertSame(1048576, $context->maxBytes());
    }

    #[Test]
    public function theFilesystemAdapterIsTheDefaultOfTheTestHost(): void
    {
        $this->boot();
        $id       = $this->publish('<!DOCTYPE html><p>disk</p>')->artifactId;
        $view     = $this->operations()->view(self::actor('bob'), 's-team-a', $id);
        $delivery = $this->gateway()->open((string) $this->gateway()->issue(self::actor('bob'), $view->artifact, 1));
        self::assertSame('<!DOCTYPE html><p>disk</p>', $delivery->stream?->read(100));
        $this->gateway()->finish($delivery);
    }

    #[Test]
    public function aMissingRequiredPortOrStoreSettingStopsTheContainer(): void
    {
        foreach ([
            [[], [], ['policy']],
            [[], [], ['store']],
            [['store' => ['adapter' => 'storage_kit']], [], []],
        ] as [$config, $features, $drop]) {
            try {
                $this->boot($config, $features, [], $drop, false);
                self::fail('the container must not build');
            } catch (Throwable $failure) {
                self::assertStringContainsString('nowo_artifact_kit', $failure->getMessage());
            }
        }
    }

    #[Test]
    public function environmentSettingsAreCheckedWhenRead(): void
    {
        foreach ([
            ['ARTIFACT_KIT_DOWNLOADS_TOTAL' => '5'],
            ['ARTIFACT_KIT_DOWNLOADS_WORKERS' => 'many'],
            ['ARTIFACT_KIT_SCRIPTS' => 'maybe'],
        ] as $env) {
            $this->boot([], ['memory_store' => true], $env, [], false);
            try {
                $this->service(ArtifactKitSettingsProviderInterface::class, ArtifactKitSettingsProviderInterface::class)->settings();
                self::fail('refused expected');
            } catch (InvalidValueException) {
                self::addToAssertionCount(1);
            }
        }
        $this->boot([], ['memory_store' => true], ['ARTIFACT_KIT_SCRIPTS' => 'yes', 'ARTIFACT_KIT_REQUIRE_FETCH_METADATA' => 'off'], [], false);
        $settings = $this->service(ArtifactKitSettingsProviderInterface::class, ArtifactKitSettingsProviderInterface::class)->settings();
        self::assertTrue($settings->scripts);
        self::assertFalse($settings->requireFetchMetadata);
        // A host that resolves the variable to a boolean (an env processor).
        $config = ['max_bytes' => 10, 'trash_days' => 1, 'ticket_seconds' => 60, 'downloads' => ['seconds' => 1, 'per_person' => 1], 'content_requests_per_minute' => 1, 'mcp' => ['max_content_bytes' => 1]];
        self::assertTrue(SettingsFactory::create($config, true, null, null, '1', '4', false)->scripts);
    }

    #[Test]
    public function theDefaultSubjectResolverOnlyTakesUsersWithAKey(): void
    {
        $resolver = new UserIdentifierSubjectKeyResolver();
        self::assertNull($resolver->personKey(new stdClass()));
        self::assertNull($resolver->personKey(new InMemoryUser("bad\nkey", null)));
        self::assertSame('alice', $resolver->personKey(new InMemoryUser('alice', null)));
        self::assertTrue(ArtifactSubject::isKey('alice'));
    }

    #[Test]
    public function thePrependFollowsTheHostDoctrineAndTwig(): void
    {
        $bundle = new NowoArtifactKitBundle();
        // No Doctrine, no Twig, no FormKit: nothing to prepend but nothing fails.
        $bare = new ContainerBuilder();
        $bundle->prependExtension(self::configurator($bare), $bare);
        self::assertSame([], $bare->getExtensionConfig('doctrine'));

        // Doctrine with a declared default manager, an explicit kit manager, a host template directory.
        $project = sys_get_temp_dir() . '/nowo-artifact-kit-project/' . getmypid();
        if (!is_dir($project . '/templates/bundles/NowoArtifactKitBundle')) {
            mkdir($project . '/templates/bundles/NowoArtifactKitBundle', 0o777, true);
        }
        foreach ([[['default_entity_manager' => 'main'], [], 'main'], [[], ['doctrine' => ['entity_manager' => 'kit']], 'kit'], [['entity_managers' => ['first' => []]], ['doctrine' => ['entity_manager' => '']], 'first']] as [$orm, $kit, $expected]) {
            $builder = self::builder($project);
            $builder->prependExtensionConfig('doctrine', ['orm' => $orm]);
            $builder->prependExtensionConfig('nowo_artifact_kit', $kit);
            $bundle->prependExtension(self::configurator($builder), $builder);
            $first = $builder->getExtensionConfig('doctrine')[0] ?? null;
            self::assertIsArray($first);
            self::assertIsArray($first['orm'] ?? null);
            self::assertIsArray($first['orm']['entity_managers'] ?? null);
            self::assertArrayHasKey($expected, $first['orm']['entity_managers']);
            $twig = $builder->getExtensionConfig('twig')[0] ?? null;
            self::assertIsArray($twig);
            self::assertIsArray($twig['paths'] ?? null);
            self::assertContains('NowoArtifactKitBundle', $twig['paths']);
            self::assertArrayHasKey($project . '/templates/bundles/NowoArtifactKitBundle', $twig['paths']);
        }
    }

    private static function builder(string $project): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.project_dir', $project);
        foreach (['doctrine', 'twig', 'framework', 'nowo_form_kit', 'nowo_artifact_kit'] as $alias) {
            $builder->registerExtension(new class($alias) extends Extension {
                public function __construct(private readonly string $alias)
                {
                }

                public function load(array $configs, ContainerBuilder $container): void
                {
                }

                public function getAlias(): string
                {
                    return $this->alias;
                }
            });
        }

        return $builder;
    }

    private static function configurator(ContainerBuilder $builder): ContainerConfigurator
    {
        $loader     = new PhpFileLoader($builder, new FileLocator(__DIR__));
        $instanceof = [];

        return new ContainerConfigurator($builder, $loader, $instanceof, __FILE__, __FILE__);
    }
}
