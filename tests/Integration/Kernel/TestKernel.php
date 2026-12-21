<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Kernel;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactAccessPolicyInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactMarkdownRendererInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPageAddressInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPersonDirectoryInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactScopeResolverInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactStorageLimitsInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactViewContextProviderInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\DbalWriteRunner;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe\HttpProbeInterface;
use Nowo\ArtifactKitBundle\NowoArtifactKitBundle;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\HostAccessChecker;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\HostDirectory;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\HostPolicy;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\HostScopes;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\KernelProbe;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\MemoryStore;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\MisbehavingHost;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\RecordingLogger;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\SwitchableWriteRunner;
use Nowo\ArtifactKitBundle\Tests\Fixtures\StorageKit\FakeRemover;
use Nowo\ArtifactKitBundle\Tests\Fixtures\StorageKit\FakeStorageKit;
use Nowo\ArtifactKitBundle\Tests\Support\TestDatabase;
use Nowo\FormKitBundle\NowoFormKitBundle;
use Nowo\UiKitBundle\NowoUiKitBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

use function array_replace_recursive;
use function base64_encode;
use function dirname;
use function getmypid;
use function in_array;
use function md5;
use function random_bytes;
use function serialize;
use function sys_get_temp_dir;

/**
 * The test host: Framework, Doctrine (SQLite or `NOWO_TEST_DATABASE_URL`), Security (memory users, a stateless
 * firewall for the content path), Twig, UiKit, FormKit and the kit, with the host fixtures. The ticket key is made at
 * runtime. `$features`: `memory_store`, `directory`, `content_in_firewall`, `no_ports` (`policy`, `scopes`,
 * `store`, `pages` to drop one), `quiet`, `no_debug`, `profiler` (the real Web Profiler with its toolbar),
 * `route_prefix` (the routes imported under a prefix, against the documentation). `$env`: environment values.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $bundleConfig
     * @param array<string, bool> $features
     * @param array<string, bool|string> $env
     * @param list<string> $drop ports not registered
     */
    public function __construct(
        private readonly array $bundleConfig = [],
        private readonly array $features = [],
        private readonly array $env = [],
        private readonly array $drop = [],
    ) {
        parent::__construct('test', !($features['no_debug'] ?? false));
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new TwigExtraBundle();
        yield new NowoUiKitBundle();
        yield new NowoFormKitBundle();
        yield new NowoArtifactKitBundle();
        if ($this->feature('profiler')) {
            yield new WebProfilerBundle();
        }
    }

    public function getProjectDir(): string
    {
        return dirname(__DIR__, 3);
    }

    public function getCacheDir(): string
    {
        return self::cacheRoot() . '/' . $this->id() . '/cache';
    }

    public function getLogDir(): string
    {
        return self::cacheRoot() . '/' . $this->id() . '/log';
    }

    public static function cacheRoot(): string
    {
        return sys_get_temp_dir() . '/nowo-artifact-kit-kernel/' . getmypid();
    }

    public static function storeDir(): string
    {
        return sys_get_temp_dir() . '/nowo-artifact-kit-store/' . getmypid();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $import = $routes->import('.', 'nowo_artifact_kit');
        if ($this->feature('route_prefix')) {
            $import->prefix('/{_locale}');
        }
        if ($this->feature('profiler')) {
            $routes->import('@WebProfilerBundle/Resources/config/routing/wdt.php')->prefix('/_wdt');
            $routes->import('@WebProfilerBundle/Resources/config/routing/profiler.php')->prefix('/_profiler');
        }
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->register('test.mock_clock', MockClock::class)->setArguments(['2026-12-21 10:00:00', 'UTC'])->setPublic(true);
        $container->register('logger', $this->feature('quiet') ? NullLogger::class : RecordingLogger::class)->setPublic(true);
        $container->register('test.policy', HostPolicy::class)
            ->setArguments([new Reference('request_stack'), new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->setPublic(true);
        $container->register('test.scopes', HostScopes::class)->setPublic(true);
        $container->register('test.directory', HostDirectory::class)->setPublic(true);
        $container->register('test.memory_store', MemoryStore::class)->setPublic(true);
        $ports = [
            'policy' => [ArtifactAccessPolicyInterface::class, 'test.policy'],
            'scopes' => [ArtifactScopeResolverInterface::class, 'test.scopes'],
            'pages'  => [ArtifactPageAddressInterface::class, 'test.scopes'],
        ];
        if ($this->feature('memory_store')) {
            $ports['store'] = [ArtifactContentStoreInterface::class, 'test.memory_store'];
        }
        if ($this->feature('directory')) {
            $ports['names']    = [ArtifactPersonDirectoryInterface::class, 'test.directory'];
            $ports['limits']   = [ArtifactStorageLimitsInterface::class, 'test.directory'];
            $ports['markdown'] = [ArtifactMarkdownRendererInterface::class, 'test.directory'];
            $ports['contexts'] = [ArtifactViewContextProviderInterface::class, 'test.directory'];
        }
        foreach ($ports as $name => [$port, $service]) {
            if (!in_array($name, $this->drop, true)) {
                $container->setAlias($port, $service)->setPublic(true);
            }
        }
        $env = $this->env + [
            'ARTIFACT_KIT_TICKET_KEY'        => base64_encode(random_bytes(32)),
            'ARTIFACT_KIT_DOWNLOADS_TOTAL'   => '4',
            'ARTIFACT_KIT_DOWNLOADS_WORKERS' => '16',
        ];
        foreach ($env as $name => $value) {
            $container->setParameter('env(' . $name . ')', $value);
        }
        if ($this->feature('storage_kit')) {
            $container->register('test.storage_kit', FakeStorageKit::class)->setArguments([new TaggedIteratorArgument('nowo_storage_kit.file_context')])->setPublic(true);
            foreach (['Nowo\StorageKitBundle\Upload\FileUploaderInterface', 'Nowo\StorageKitBundle\Download\FileReaderInterface', 'Nowo\StorageKitBundle\Reference\FileReferencesInterface'] as $port) {
                $container->setAlias($port, 'test.storage_kit');
            }
            $container->register('Nowo\StorageKitBundle\Lifecycle\FileRemoverInterface', FakeRemover::class)->setArguments([new Reference('test.storage_kit')]);
            $container->register('Nowo\StorageKitBundle\Reference\FileUris', 'Nowo\StorageKitBundle\Reference\FileUris');
        }
        $container->register('test.access_checker', HostAccessChecker::class);
        $container->register('test.host', MisbehavingHost::class)->addTag('kernel.event_subscriber')->setPublic(true);
        $container->register('test.probe', KernelProbe::class)->setArguments([new Reference('http_kernel')])->setPublic(true);
        $container->setAlias(HttpProbeInterface::class, 'test.probe')->setPublic(true);
        $container->register('test.writes', SwitchableWriteRunner::class)
            ->setDecoratedService(DbalWriteRunner::class)
            ->setArguments([new Reference('test.writes.inner')])
            ->setPublic(true);
        $container->addCompilerPass(new TestOverridesPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -1000);
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test'                  => true,
            'secret'                => 'artifact-kit-test',
            'http_method_override'  => false,
            'handle_all_throwables' => true,
            'php_errors'            => ['log' => true],
            'translator'            => ['fallbacks' => ['en']],
            'cache'                 => ['app' => 'cache.adapter.array', 'pools' => ['test.limiter_pool' => ['adapter' => 'cache.adapter.filesystem', 'public' => true]]],
            'router'                => ['utf8' => true],
            'session'               => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection'       => true,
            'form'                  => true,
            'validation'            => true,
            'property_access'       => true,
        ]);
        if ($this->feature('profiler')) {
            $container->extension('framework', ['profiler' => ['enabled' => true, 'collect' => true]]);
            $container->extension('web_profiler', ['toolbar' => true]);
        }
        $url = TestDatabase::url();
        $container->extension('doctrine', ['dbal' => ['url' => $url], 'orm' => ['entity_managers' => ['default' => ['connection' => 'default']]]]);
        $firewalls = $this->feature('content_in_firewall') ? [] : ['artifact_content' => ['pattern' => '^/artifacts/r/', 'security' => false]];
        $container->extension('security', [
            'providers' => ['memory' => ['memory' => ['users' => [
                'alice'     => ['password' => 'x', 'roles' => ['ROLE_USER']],
                'bob'       => ['password' => 'x', 'roles' => ['ROLE_USER']],
                'carol'     => ['password' => 'x', 'roles' => ['ROLE_USER']],
                'erin'      => ['password' => 'x', 'roles' => ['ROLE_USER']],
                'root'      => ['password' => 'x', 'roles' => ['ROLE_USER', 'ROLE_OPS']],
                "bad\tname" => ['password' => 'x', 'roles' => ['ROLE_USER']],
            ]]]],
            // The kit's default `security.access_roles` is ROLE_ADMIN; root reaches it through the hierarchy.
            'role_hierarchy' => ['ROLE_OPS' => ['ROLE_ADMIN']],
            'firewalls'      => $firewalls + ['main' => ['lazy' => true, 'provider' => 'memory', 'http_basic' => null]],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $defaults = ['rate_limiter_pool' => 'test.limiter_pool', 'doctrine' => ['mapping' => 'attribute']];
        if ($this->feature('storage_kit')) {
            $defaults['store'] = ['adapter' => 'storage_kit', 'user_resolver' => 'test.storage_kit'];
        } elseif (!$this->feature('memory_store') && !in_array('store', $this->drop, true)) {
            $defaults['store'] = ['adapter' => 'filesystem', 'directory' => self::storeDir()];
        }
        $container->extension('nowo_artifact_kit', array_replace_recursive($defaults, $this->bundleConfig));
    }

    private function feature(string $name): bool
    {
        return $this->features[$name] ?? false;
    }

    private function id(): string
    {
        return md5(serialize([$this->bundleConfig, $this->features, $this->env, $this->drop, TestDatabase::url()]));
    }
}
