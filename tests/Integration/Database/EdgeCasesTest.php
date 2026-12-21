<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Database;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Application\Ticket\Ticket;
use Nowo\ArtifactKitBundle\Application\Ticket\TicketCodec;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactPage;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactView;
use Nowo\ArtifactKitBundle\Domain\Artifact\ContentDelivery;
use Nowo\ArtifactKitBundle\Domain\Artifact\NewVersion;
use Nowo\ArtifactKitBundle\Domain\Artifact\PublishResult;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactPublished;
use Nowo\ArtifactKitBundle\Domain\Exception\ArtifactNotFoundException;
use Nowo\ArtifactKitBundle\Domain\Exception\DownloadRefusedException;
use Nowo\ArtifactKitBundle\Domain\Exception\LockConflictException;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactRepositoryInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\SwitchableWriteRunner;
use Nowo\ArtifactKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function base64_encode;
use function chr;
use function random_bytes;
use function rtrim;
use function sodium_crypto_aead_xchacha20poly1305_ietf_encrypt;
use function str_repeat;
use function strtr;

use const SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

/**
 * The rare paths: a broken policy or store, lock conflicts around a stored file, races with the daily purge, damaged
 * rows, forged and stale tickets, the request rate.
 */
final class EdgeCasesTest extends KernelTestCase
{
    #[Test]
    public function aBrokenPolicyRefusesAndAnUnavailableOneIs503(): void
    {
        $this->boot([], ['memory_store' => true]);
        $id                   = $this->publish()->artifactId;
        $this->policy()->mode = 'throw';
        self::assertFailure(ArtifactNotFoundException::class, fn (): ArtifactView => $this->operations()->view(self::actor('bob'), 's-team-a', $id));
        $this->policy()->mode = 'visible_throw';
        self::assertSame([], $this->operations()->list(self::actor('bob'), 's-team-a', 1)->items);
        $this->policy()->mode = 'visible_unavailable';
        self::assertFailure(StoreUnavailableException::class, fn (): ArtifactPage => $this->operations()->list(self::actor('bob'), 's-team-a', 1));
    }

    #[Test]
    public function lockConflictsAroundAStoredFile(): void
    {
        $this->boot([], ['memory_store' => true]);
        $writes = $this->service('test.writes', SwitchableWriteRunner::class);
        // Not applied: the bytes go. Unknown: they stay (the write may have happened; the daily command decides).
        $writes->conflict = LockConflictException::NOT_APPLIED;
        self::assertFailure(LockConflictException::class, fn (): PublishResult => $this->publish());
        self::assertSame(['mem:0001'], $this->memoryStore()->expired);
        $writes->conflict = LockConflictException::UNKNOWN;
        self::assertFailure(LockConflictException::class, fn (): PublishResult => $this->publish());
        self::assertSame(['mem:0001'], $this->memoryStore()->expired);
        $writes->conflict = null;
        // A store that answers no reference.
        $this->memoryStore()->emptyReference = true;
        self::assertFailure(StoreUnavailableException::class, fn (): PublishResult => $this->publish());
    }

    #[Test]
    public function theDailyPurgeLosesARaceWithUntrash(): void
    {
        $this->boot([], ['memory_store' => true]);
        $id = $this->publish()->artifactId;
        $this->operations()->trash(self::actor('alice'), 's-team-a', $id);
        $this->clock()->modify('+31 days');
        $tables                                                             = $this->service(TableNames::class, TableNames::class);
        $this->service('test.writes', SwitchableWriteRunner::class)->before = function () use ($tables, $id): void {
            $this->connection()->executeStatement('UPDATE ' . $tables->artifact() . ' SET deleted_at = NULL, deleted_by = NULL WHERE public_id = ?', [$id]);
        };
        self::assertSame(0, $this->operations()->purgeExpiredTrash());
        self::assertSame('Sales report', $this->operations()->view(self::actor('bob'), 's-team-a', $id)->artifact->title);
    }

    #[Test]
    public function theContentAuthorSurvivesAPrunedRestoreChain(): void
    {
        $this->boot([], ['memory_store' => true]);
        $events = [];
        $this->service('event_dispatcher', EventDispatcherInterface::class)->addListener(ArtifactPublished::class, static function (ArtifactPublished $event) use (&$events): void {
            $events[] = $event;
        });
        $id   = $this->publish()->artifactId;
        $repo = $this->service(ArtifactRepositoryInterface::class, ArtifactRepositoryInterface::class);
        $row  = $repo->find($id);
        self::assertNotNull($row);
        $now = new DateTimeImmutable('2026-12-21 10:00:00');
        // Version 2 says it restored version 7, which was pruned; version 1 holds the same bytes.
        $repo->markReplaced($row->id, 1, $now);
        $repo->addVersion($row->id, new NewVersion(2, ArtifactKind::Html, 'mem:0001', 27, str_repeat('0', 64), 'erin', 'web', null, null, 7, $now));
        $repo->setCurrent($row->id, 2, ArtifactKind::Html, $now);
        $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $id, 2, self::source('<p>x</p>'));
        self::assertSame(['erin', 'alice'], [$events[1]->previousAuthorKey, $events[1]->contentAuthorKey]);
        // The same with no original left: the content author is the restoring person.
        $repo->addVersion($row->id, new NewVersion(4, ArtifactKind::Html, 'mem:0099', 27, str_repeat('0', 64), 'zoe', 'web', null, null, 8, $now));
        $repo->markReplaced($row->id, 3, $now);
        $repo->setCurrent($row->id, 4, ArtifactKind::Html, $now);
        $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $id, 4, self::source('<p>y</p>'));
        self::assertSame(['zoe', 'zoe'], [$events[2]->previousAuthorKey, $events[2]->contentAuthorKey]);
    }

    #[Test]
    public function damagedRowsAreSkippedAndEmptyListsAskNothing(): void
    {
        $this->boot([], ['memory_store' => true]);
        $id     = $this->publish()->artifactId;
        $tables = $this->service(TableNames::class, TableNames::class);
        $repo   = $this->service(ArtifactRepositoryInterface::class, ArtifactRepositoryInterface::class);
        $repo->deleteVersions([]);
        self::assertSame([], $repo->referencesInUse([]));
        $this->connection()->executeStatement('UPDATE ' . $tables->version() . " SET kind = 'bogus'");
        $row = $repo->find($id);
        self::assertNotNull($row);
        self::assertSame([], $repo->versions($row->id));
        $this->connection()->executeStatement('UPDATE ' . $tables->artifact() . " SET kind = 'bogus'");
        self::assertNull($repo->find($id));
    }

    #[Test]
    public function forgedStaleAndRateLimitedTickets(): void
    {
        $key = base64_encode(random_bytes(32));
        $this->boot(['content_requests_per_minute' => 4], ['memory_store' => true], ['ARTIFACT_KIT_TICKET_KEY' => $key]);
        $id    = $this->publish()->artifactId;
        $codec = $this->service(TicketCodec::class, TicketCodec::class);
        $now   = $this->clock()->now()->getTimestamp();
        // A version that does not exist.
        self::assertFailure(ArtifactNotFoundException::class, fn (): ContentDelivery => $this->gateway()->open($codec->issue($id, 9, 's-team-a', ArtifactSubject::person('bob'), null, Ticket::PURPOSE_CONTENT, $now)));
        // A view context longer than a real one can be (only a forged ticket has it).
        $forged = '[1,"' . str_repeat('a', 32) . '","' . $id . '",1,"s-team-a","person","bob","' . str_repeat('c', 300) . '","content",' . $now . ']';
        self::assertFailure(ArtifactNotFoundException::class, fn (): ContentDelivery => $this->gateway()->open(self::seal($key, $forged)));
        // The rate: four loads a minute for bob (the two refused above count), then 429, on the content and on downloads.
        $view = $this->operations()->view(self::actor('bob'), 's-team-a', $id);
        $this->gateway()->finish($this->gateway()->open((string) $this->gateway()->issue(self::actor('bob'), $view->artifact, 1)));
        $this->gateway()->finish($this->gateway()->download(self::actor('bob'), 's-team-a', $id, 1));
        self::assertFailure(DownloadRefusedException::class, fn (): ContentDelivery => $this->gateway()->open((string) $this->gateway()->issue(self::actor('bob'), $view->artifact, 1)));
        self::assertFailure(DownloadRefusedException::class, fn (): ContentDelivery => $this->gateway()->download(self::actor('bob'), 's-team-a', $id, 1));
        // No right on the content channel: no ticket at all.
        $this->policy()->denyContent = true;
        self::assertNull($this->gateway()->issue(self::actor('bob'), $view->artifact, 1));
    }

    private static function seal(string $key, string $json): string
    {
        $nonce  = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($json, 'nowo-artifact-kit/ticket' . chr(1), $nonce, (string) base64_decode($key, true));

        return rtrim(strtr(base64_encode(chr(1) . $nonce . $cipher), '+/', '-_'), '=');
    }

    /**
     * @param class-string<Throwable> $class
     * @param callable(): mixed $call
     */
    private static function assertFailure(string $class, callable $call): void
    {
        try {
            $call();
        } catch (Throwable $failure) {
            self::assertInstanceOf($class, $failure, $failure->getMessage());

            return;
        }
        self::fail($class . ' expected');
    }
}
