<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Kernel;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Nowo\ArtifactKitBundle\Application\ArtifactOperations;
use Nowo\ArtifactKitBundle\Application\ContentGateway;
use Nowo\ArtifactKitBundle\Domain\Artifact\PublishResult;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\HostDirectory;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\HostPolicy;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\MemoryStore;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;

use function file_put_contents;
use function glob;
use function is_dir;
use function mkdir;
use function strlen;
use function sys_get_temp_dir;
use function tempnam;

use const GLOB_ONLYDIR;

/**
 * Boots {@see TestKernel} with a fresh schema; helpers for the kit's services and the host fixtures.
 */
abstract class KernelTestCase extends TestCase
{
    protected ?TestKernel $kernel = null;

    public static function setUpBeforeClass(): void
    {
        $files = new Filesystem();
        foreach (glob(sys_get_temp_dir() . '/nowo-artifact-kit-kernel/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if ($dir !== TestKernel::cacheRoot()) {
                $files->remove($dir);
            }
        }
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, bool> $features
     * @param array<string, bool|string> $env
     * @param list<string> $drop
     */
    protected function boot(array $config = [], array $features = [], array $env = [], array $drop = [], bool $schema = true): ContainerInterface
    {
        $this->kernel?->shutdown();
        $this->kernel = new TestKernel($config, $features, $env, $drop);
        $this->kernel->boot();
        $pool = $this->container()->get('test.limiter_pool');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
        (new Filesystem())->remove(TestKernel::storeDir());
        if ($schema) {
            $manager = $this->container()->get('nowo_artifact_kit.entity_manager');
            self::assertInstanceOf(EntityManagerInterface::class, $manager);
            $tool    = new SchemaTool($manager);
            $classes = $manager->getMetadataFactory()->getAllMetadata();
            $tool->dropSchema($classes);
            $tool->createSchema($classes);
        }
        $this->policy()->reset();
        $this->policy()->roles          = ['s-team-a' => ['alice' => 'manager', 'bob' => 'viewer', 'erin' => 'editor'], 's-team-b' => ['bob' => 'manager']];
        $this->policy()->instanceAdmins = ['root'];

        return $this->container();
    }

    protected function container(): ContainerInterface
    {
        self::assertNotNull($this->kernel);
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $id, string $class): object
    {
        $service = $this->container()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    protected function connection(): Connection
    {
        return $this->service('nowo_artifact_kit.connection', Connection::class);
    }

    protected function operations(): ArtifactOperations
    {
        return $this->service(ArtifactOperations::class, ArtifactOperations::class);
    }

    protected function gateway(): ContentGateway
    {
        return $this->service(ContentGateway::class, ContentGateway::class);
    }

    protected function policy(): HostPolicy
    {
        return $this->service('test.policy', HostPolicy::class);
    }

    protected function directory(): HostDirectory
    {
        return $this->service('test.directory', HostDirectory::class);
    }

    protected function memoryStore(): MemoryStore
    {
        return $this->service('test.memory_store', MemoryStore::class);
    }

    protected function clock(): MockClock
    {
        return $this->service('test.mock_clock', MockClock::class);
    }

    protected static function actor(string $person, ?string $context = null): ArtifactActor
    {
        return ArtifactActor::web(ArtifactSubject::person($person), $context);
    }

    /**
     * A content source over a new local file.
     */
    protected static function source(string $bytes): ArtifactContentSource
    {
        $dir = sys_get_temp_dir() . '/nowo-artifact-kit-sources';
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }
        $path = (string) tempnam($dir, 'src');
        file_put_contents($path, $bytes);

        return new ArtifactContentSource($path, strlen($bytes));
    }

    protected function publish(string $bytes = '<!DOCTYPE html><p>Hello</p>', string $person = 'alice', string $scope = 's-team-a', string $title = 'Sales report'): PublishResult
    {
        return $this->operations()->publishNew(self::actor($person), $scope, $title, self::source($bytes));
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function command(string $name, array $input = []): CommandTester
    {
        self::assertNotNull($this->kernel);
        $tester = new CommandTester((new Application($this->kernel))->find($name));
        $tester->execute($input, ['interactive' => false]);

        return $tester;
    }
}
