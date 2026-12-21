<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\DriverException as DbalDriverException;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL84Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Nowo\ArtifactKitBundle\Domain\Artifact\DownloadClaim;
use Nowo\ArtifactKitBundle\Domain\Exception\DownloadRefusedException;
use Nowo\ArtifactKitBundle\Domain\Exception\LockConflictException;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\DbalDownloadGate;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\DbalSql;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\DbalWriteRunner;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity\Artifact;
use Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity\ArtifactOpenRead;
use Nowo\ArtifactKitBundle\Infrastructure\Doctrine\SchemaMetadataListener;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\RequiredPortsPass;
use Nowo\TransactionDoctrine\DoctrineTransactionRunner;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function dirname;

/**
 * The MySQL, MariaDB and PostgreSQL branches on a SQLite run, and the failure branches of the gate and the write
 * runner, with connections that answer what a busy server answers.
 */
final class PlatformBranchesTest extends TestCase
{
    #[Test]
    public function lockTimeoutsFollowThePlatformAndRestoreTheSession(): void
    {
        $statements = [];
        $mysql      = $this->connection(new MySQL84Platform(), $statements, '7');
        self::assertSame('done', DbalSql::withLockTimeout($mysql, 3, static fn (): string => 'done'));
        DbalSql::localLockTimeout($this->connection(new PostgreSQLPlatform(), $statements), 4);
        DbalSql::localLockTimeout($this->connection(new MariaDBPlatform(), $statements), 4);
        $other = $this->connection(new MariaDBPlatform(), $statements, false);
        DbalSql::withLockTimeout($other, 2, static fn (): int => 1);
        self::assertSame([
            'SET SESSION innodb_lock_wait_timeout = 3',
            'SET SESSION innodb_lock_wait_timeout = 7',
            "SET LOCAL lock_timeout = '4s'",
            'SET SESSION innodb_lock_wait_timeout = 2',
            'SET SESSION innodb_lock_wait_timeout = 50',
        ], $statements);
    }

    #[Test]
    public function mysqlAndMariadbGetBinaryIdentifiersOthersAreLeftAlone(): void
    {
        $artifact = $this->metadata(Artifact::class);
        $this->load($artifact, new MariaDBPlatform(), 'acme_');
        self::assertSame('acme_artifact_kit_artifact', $artifact->getTableName());
        self::assertSame('utf8mb4_nopad_bin', $artifact->fieldMappings['publicId']->options['collation'] ?? null);
        self::assertNull($artifact->fieldMappings['title']->options);
        $read = $this->metadata(ArtifactOpenRead::class);
        $this->load($read, new MySQL84Platform());
        self::assertSame('utf8mb4_0900_bin', $read->fieldMappings['ticketId']->options['collation'] ?? null);
        $postgres = $this->metadata(Artifact::class);
        $this->load($postgres, new PostgreSQLPlatform(), '');
        self::assertNull($postgres->fieldMappings['publicId']->options);
        $host = new ClassMetadata(stdClass::class);
        $host->setPrimaryTable(['name' => 'host_table']);
        $this->load($host, new MariaDBPlatform());
        self::assertSame('host_table', $host->getTableName());
    }

    #[Test]
    public function aPostgreSqlLockTimeoutIsBusyAndOtherFailuresPassThrough(): void
    {
        $now   = new DateTimeImmutable('2026-12-21 10:00:00');
        $claim = new DownloadClaim('person', 'bob', 'a', 't', 3, $now, $now, $now, 4, 2, 4);
        foreach (['55P03' => DownloadRefusedException::class, '42P01' => DbalDriverException::class] as $state => $expected) {
            $driver = $this->createStub(DriverException::class);
            $driver->method('getSQLState')->willReturn((string) $state);
            $connection = $this->createStub(Connection::class);
            $connection->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
            $connection->method('fetchOne')->willReturn(1);
            $connection->method('executeStatement')->willThrowException(new DbalDriverException($driver, null));
            try {
                (new DbalDownloadGate($connection, new TableNames()))->enter($claim);
                self::fail('a failure expected');
            } catch (DownloadRefusedException|DbalDriverException $failure) {
                self::assertSame($expected, $failure::class);
            }
        }
    }

    #[Test]
    public function theGateSaysBusyAndSurvivesARacingRowAndABrokenRollback(): void
    {
        $now        = new DateTimeImmutable('2026-12-21 10:00:00');
        $claim      = new DownloadClaim('person', 'bob', 'a', 't', 3, $now, $now, $now, 4, 2, 4);
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new SQLitePlatform());
        $connection->method('fetchOne')->willReturn(false);
        $connection->method('insert')->willThrowException(new RuntimeException('duplicate'));
        $connection->method('executeStatement')->willThrowException(new DeadlockException($this->createStub(DriverException::class), null));
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('rollBack')->willThrowException(new RuntimeException('gone'));
        $connection->expects(self::once())->method('close');
        try {
            (new DbalDownloadGate($connection, new TableNames()))->enter($claim);
            self::fail('busy expected');
        } catch (DownloadRefusedException $refused) {
            self::assertSame(DownloadRefusedException::BUSY, $refused->limit);
        }
    }

    #[Test]
    public function aDeadlockBecomesALockConflict(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new SQLitePlatform());
        $unit = new class implements WriteUnitInterface {
            public function run(callable $work): mixed
            {
                return $work(1, null);
            }
        };
        $runner   = new DbalWriteRunner($unit, DoctrineTransactionRunner::forConnection($connection, 1), $connection, 1);
        $deadlock = new DeadlockException($this->createStub(DriverException::class), null);
        $this->expectException(LockConflictException::class);
        $runner->write(static fn (int $attempt): mixed => throw $deadlock);
    }

    #[Test]
    public function thePortsPassWaitsForTheKit(): void
    {
        $builder = new ContainerBuilder();
        (new RequiredPortsPass())->process($builder);
        self::assertFalse($builder->has('Nowo\ArtifactKitBundle\Domain\Port\ArtifactPersonDirectoryInterface'));
    }

    /**
     * @param list<string> $statements
     */
    private function connection(AbstractPlatform $platform, array &$statements = [], string|false $previous = '5'): Connection
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $connection->method('fetchOne')->willReturn($previous);
        $connection->method('executeStatement')->willReturnCallback(static function (string $sql) use (&$statements): int {
            $statements[] = $sql;

            return 0;
        });

        return $connection;
    }

    /**
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    private function metadata(string $class): ClassMetadata
    {
        $metadata = new ClassMetadata($class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        (new AttributeDriver([dirname(__DIR__, 3) . '/src/Infrastructure/Doctrine/Entity']))->loadMetadataForClass($class, $metadata);

        return $metadata;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function load(ClassMetadata $metadata, AbstractPlatform $platform, string $prefix = 'nowo_'): void
    {
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($this->connection($platform));
        (new SchemaMetadataListener($prefix))->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, $manager));
    }
}
