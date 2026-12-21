<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Database;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nowo\ArtifactKitBundle\Domain\Artifact\DownloadClaim;
use Nowo\ArtifactKitBundle\Domain\Artifact\PublishResult;
use Nowo\ArtifactKitBundle\Domain\Exception\ArtifactNotFoundException;
use Nowo\ArtifactKitBundle\Domain\Exception\DownloadRefusedException;
use Nowo\ArtifactKitBundle\Domain\Exception\LockConflictException;
use Nowo\ArtifactKitBundle\Domain\Exception\VersionConflictException;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\DbalDownloadGate;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\SwitchableWriteRunner;
use Nowo\ArtifactKitBundle\Tests\Integration\Kernel\KernelTestCase;
use Nowo\ArtifactKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;
use Throwable;

use function sprintf;

/**
 * REQ-RUNTIME-003 on a real database (MySQL 8.4 / 9.7, MariaDB 11.4, PostgreSQL 17; skipped on SQLite, whose write
 * transaction locks the whole file). Two requests on one artifact: a version committed by another request between
 * our read and our write gives one version and one 409, and the bytes we stored are expired; a row held by another
 * connection gives a lock conflict with nothing committed and the connection still usable; a trash or a block
 * committed by another request wins over a publish in flight; the gate row serialises loads (busy, not a double
 * place).
 */
final class ConcurrencyTest extends KernelTestCase
{
    private ?Connection $other = null;

    protected function setUp(): void
    {
        if (!TestDatabase::isServer()) {
            self::markTestSkipped('Two-connection race tests need MySQL, MariaDB or PostgreSQL (CI "Databases" job).');
        }
        $this->boot(['transaction' => ['max_replays' => 1, 'lock_seconds' => 1]], ['memory_store' => true]);
        $this->other = TestDatabase::connection();
        TestDatabase::shortLockWait($this->other);
    }

    protected function tearDown(): void
    {
        if ($this->other instanceof Connection) {
            if ($this->other->isTransactionActive()) {
                $this->other->rollBack();
            }
            $this->other->close();
        }
        parent::tearDown();
    }

    #[Test]
    public function aVersionCommittedByAnotherRequestGivesOneVersionAndOne409(): void
    {
        $artifact               = $this->publish()->artifactId;
        $this->writes()->before = function () use ($artifact): void {
            // erin publishes version 2 from the same base and commits first.
            self::assertSame(2, $this->operations()->publishVersion(self::actor('erin'), 's-team-a', $artifact, 1, self::source('<p>erin</p>'))->version);
        };
        try {
            $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $artifact, 1, self::source('<p>alice</p>'));
            self::fail('two versions from one base');
        } catch (VersionConflictException $conflict) {
            self::assertSame(2, $conflict->currentVersion);
        }
        self::assertSame(2, $this->versionCount($artifact));
        self::assertSame(2, $this->current($artifact));
        // alice stored mem:0002 before erin's request stored and committed mem:0003.
        self::assertContains('mem:0002', $this->memoryStore()->expired, 'the bytes of the losing request are expired');
        self::assertNotContains('mem:0003', $this->memoryStore()->expired);
    }

    #[Test]
    public function aHeldArtifactRowGivesALockConflictAndNothingIsCommitted(): void
    {
        $artifact = $this->publish()->artifactId;
        $this->hold($artifact);
        $this->assertLockConflict(fn (): PublishResult => $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $artifact, 1, self::source('<p>two</p>')));
        $this->assertLockConflict(function () use ($artifact): void {
            $this->operations()->trash(self::actor('alice'), 's-team-a', $artifact);
        });
        $this->assertLockConflict(function () use ($artifact): void {
            $this->operations()->rename(self::actor('alice'), 's-team-a', $artifact, 'Sales report', 'Other');
        });
        $this->assertLockConflict(function () use ($artifact): void {
            $this->operations()->block(self::actor('root'), $artifact);
        });
        $this->release();
        self::assertSame(0, $this->connection()->getTransactionNestingLevel());
        self::assertSame(1, $this->versionCount($artifact));
        self::assertNull($this->column($artifact, 'deleted_at'));
        self::assertNull($this->column($artifact, 'blocked_at'));
        self::assertSame('Sales report', $this->column($artifact, 'title'));
        self::assertContains('mem:0002', $this->memoryStore()->expired, 'the stored bytes of the failed publish are expired');
        self::assertSame(2, $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $artifact, 1, self::source('<p>two</p>'))->version, 'the connection is usable');
    }

    #[Test]
    public function aTrashOrABlockCommittedFirstWinsOverAPublishInFlight(): void
    {
        foreach (['trash', 'block'] as $rival) {
            $artifact               = $this->publish()->artifactId;
            $this->writes()->before = function () use ($artifact, $rival): void {
                $rival === 'trash'
                    ? $this->operations()->trash(self::actor('alice'), 's-team-a', $artifact)
                    : $this->operations()->block(self::actor('root'), $artifact);
            };
            try {
                $this->operations()->publishVersion(self::actor('erin'), 's-team-a', $artifact, 1, self::source('<p>late</p>'));
                self::fail('published into a ' . $rival . 'ed artifact');
            } catch (ArtifactNotFoundException) {
            }
            self::assertSame(1, $this->versionCount($artifact));
        }
    }

    #[Test]
    public function aPurgeAndARestoreFromTrashDoNotBothWin(): void
    {
        $artifact = $this->publish()->artifactId;
        $this->operations()->trash(self::actor('alice'), 's-team-a', $artifact);
        $this->writes()->before = function () use ($artifact): void {
            $this->operations()->purge(self::actor('alice'), 's-team-a', $artifact);
        };
        try {
            $this->operations()->untrash(self::actor('alice'), 's-team-a', $artifact);
            self::fail('restored a purged artifact');
        } catch (ArtifactNotFoundException) {
        }
        self::assertSame(0, $this->versionCount($artifact));
        self::assertFalse($this->connection()->fetchOne(sprintf('SELECT id FROM %s WHERE public_id = ?', (new TableNames())->artifact()), [$artifact]));
    }

    #[Test]
    public function theGateRowSerialisesLoads(): void
    {
        $gate  = $this->service(DbalDownloadGate::class, DbalDownloadGate::class);
        $now   = new DateTimeImmutable();
        $until = $now->modify('+90 seconds');
        $claim = static fn (string $ticket): DownloadClaim => new DownloadClaim('person', 'bob', 'a1', $ticket, 3, $now, $until, $until, 4, 4, 8);
        $place = $gate->enter($claim('t1'));
        $gate->leave($place, $now);
        self::assertNotNull($this->other);
        $this->other->beginTransaction();
        $this->other->executeStatement(sprintf('UPDATE %s SET touched = 1 - touched WHERE id = 1', (new TableNames())->gate()));
        try {
            $gate->enter($claim('t2'));
            self::fail('entered while another load held the gate');
        } catch (DownloadRefusedException $busy) {
            self::assertSame(DownloadRefusedException::BUSY, $busy->limit);
        }
        $this->other->rollBack();
        self::assertGreaterThan(0, $gate->enter($claim('t2')), 'the gate works again once the other load commits');
        self::assertSame(1, TestDatabase::int($this->connection()->fetchOne(sprintf("SELECT COUNT(*) FROM %s WHERE ticket_id = 't2'", (new TableNames())->openRead()))));
    }

    private function writes(): SwitchableWriteRunner
    {
        return $this->service('test.writes', SwitchableWriteRunner::class);
    }

    private function hold(string $artifact): void
    {
        self::assertNotNull($this->other);
        $this->other->beginTransaction();
        $this->other->executeStatement(sprintf('UPDATE %s SET updated_at = updated_at WHERE public_id = ?', (new TableNames())->artifact()), [$artifact]);
    }

    private function release(): void
    {
        self::assertNotNull($this->other);
        $this->other->rollBack();
    }

    /**
     * @param callable(): mixed $call
     */
    private function assertLockConflict(callable $call): void
    {
        try {
            $call();
            self::fail('no lock conflict');
        } catch (LockConflictException $conflict) {
            self::assertSame(LockConflictException::NOT_APPLIED, $conflict->conflictCode);
        } catch (Throwable $other) {
            self::fail('expected a lock conflict, got ' . $other::class . ': ' . $other->getMessage());
        }
    }

    private function versionCount(string $artifact): int
    {
        $tables = new TableNames();

        return TestDatabase::int($this->connection()->fetchOne(sprintf('SELECT COUNT(*) FROM %s v JOIN %s a ON a.id = v.artifact_id WHERE a.public_id = ?', $tables->version(), $tables->artifact()), [$artifact]));
    }

    private function current(string $artifact): int
    {
        return TestDatabase::int($this->column($artifact, 'current_version'));
    }

    private function column(string $artifact, string $column): mixed
    {
        return $this->connection()->fetchOne(sprintf('SELECT %s FROM %s WHERE public_id = ?', $column, (new TableNames())->artifact()), [$artifact]);
    }
}
