<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Database;

use Nowo\ArtifactKitBundle\Application\Version\PruningRule;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactView;
use Nowo\ArtifactKitBundle\Domain\Artifact\PublishResult;
use Nowo\ArtifactKitBundle\Domain\Artifact\VersionRecord;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactBlocked;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactPublished;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactPurged;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactRenamed;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactRestoredFromTrash;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactTrashed;
use Nowo\ArtifactKitBundle\Domain\Event\ArtifactUnblocked;
use Nowo\ArtifactKitBundle\Domain\Exception\ActionForbiddenException;
use Nowo\ArtifactKitBundle\Domain\Exception\ArtifactNotFoundException;
use Nowo\ArtifactKitBundle\Domain\Exception\ContentRefusedException;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Exception\TitleChangedException;
use Nowo\ArtifactKitBundle\Domain\Exception\VersionConflictException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Model\Channel;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\RecordingLogger;
use Nowo\ArtifactKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function array_map;
use function count;
use function str_repeat;

/**
 * Contract 3.2-3.6 and test plan 9-11, 14: publishing, versions, conflicts, restore, trash, block, purge, pruning,
 * store failures and the events, on the database of the run (SQLite, or MySQL/MariaDB/PostgreSQL in CI).
 */
final class OperationsTest extends KernelTestCase
{
    /** @var list<object> */
    private array $events = [];

    #[Test]
    public function publishesViewsAndListsWithTheEvent(): void
    {
        $this->start();
        $result = $this->publish();
        self::assertSame(1, $result->version);
        $view = $this->operations()->view(self::actor('alice'), 's-team-a', $result->artifactId);
        self::assertSame(ArtifactKind::Html, $view->artifact->kind);
        self::assertTrue($view->isCurrent());
        self::assertSame(['edit' => true, 'restore' => true, 'delete' => true], $view->may);
        $bob = $this->operations()->view(self::actor('bob'), 's-team-a', $result->artifactId);
        self::assertSame(['edit' => false, 'restore' => false, 'delete' => false], $bob->may);
        $page = $this->operations()->list(self::actor('bob'), 's-team-a', 0);
        self::assertSame(1, $page->total);
        self::assertCount(1, $page->items);
        self::assertFalse($page->mayPublish);
        self::assertTrue($this->operations()->list(self::actor('alice'), 's-team-a', 1)->mayPublish);
        self::assertSame(['mem:0001'], $this->memoryStore()->kept);
        $event = $this->published(0);
        self::assertSame([1, null, 'web', 'alice', false, false], [$event->version, $event->replacedVersion, $event->channel, $event->actorKey, $event->replacedOtherAuthor, $event->kindChanged]);
    }

    #[Test]
    public function refusesBadTitlesSizesAndScopes(): void
    {
        $this->start();
        foreach (['', '   ', "a\x07b", str_repeat('x', 201)] as $title) {
            self::assertRefused(ContentRefusedException::TITLE, fn (): PublishResult => $this->publish(title: $title));
        }
        self::assertRefused(ContentRefusedException::EMPTY, fn (): PublishResult => $this->publish(''));
        self::assertRefused(ContentRefusedException::BINARY, fn (): PublishResult => $this->publish("\x00\x01\x02binary"));
        self::assertRefused(ContentRefusedException::MARKDOWN_OFF, fn (): PublishResult => $this->publish("# Title\n\nText"));
        self::assertRefused(ContentRefusedException::EMPTY, fn (): PublishResult => $this->operations()->publishNew(self::actor('alice'), 's-team-a', 'T', new ArtifactContentSource('/nowhere/at/all', 5)));
        self::assertRefused(ContentRefusedException::EMPTY, fn (): PublishResult => $this->operations()->publishNew(self::actor('alice'), 's-team-a', 'T', new ArtifactContentSource(self::source('<p>abc</p>')->path, 4)));
        self::assertRefused(ContentRefusedException::TOO_LARGE, fn (): PublishResult => $this->operations()->publishNew(self::actor('alice'), 's-team-a', 'T', new ArtifactContentSource('/proc/self/status', 0)));
        // Viewer: forbidden. Nobody: not found. Other scope: not found.
        $this->expectFailure(ActionForbiddenException::class, fn (): PublishResult => $this->publish(person: 'bob'));
        $this->expectFailure(ArtifactNotFoundException::class, fn (): PublishResult => $this->publish(person: 'carol'));
        $this->expectFailure(ArtifactNotFoundException::class, fn (): PublishResult => $this->publish(scope: 's-team-b'));
        self::assertSame([], $this->memoryStore()->objects);
    }

    #[Test]
    public function aLargeFileAndTheStoreLimitAreRefused(): void
    {
        $this->boot(['max_bytes' => 1024], ['memory_store' => true, 'directory' => true]);
        self::assertRefused(ContentRefusedException::TOO_LARGE, fn (): PublishResult => $this->publish('<p>' . str_repeat('a', 2000) . '</p>'));
        $this->directory()->left = ['s-team-a' => 5];
        self::assertRefused(ContentRefusedException::QUOTA, fn (): PublishResult => $this->publish());
        $this->directory()->left = [];
        $markdown                = $this->publish("# Notes\n\nText");
        self::assertSame(ArtifactKind::Markdown, $this->operations()->view(self::actor('alice'), 's-team-a', $markdown->artifactId)->artifact->kind);
    }

    #[Test]
    public function versionsConflictRestoreAndAuthors(): void
    {
        $this->start();
        $id           = $this->publish()->artifactId;
        $this->events = [];
        $v2           = $this->operations()->publishVersion(self::actor('erin'), 's-team-a', $id, 1, self::source('<svg xmlns="http://www.w3.org/2000/svg"><rect/></svg>'));
        self::assertSame(2, $v2->version);
        $event = $this->published(0);
        self::assertSame([2, 1, 'alice', 'alice', true, true], [$event->version, $event->replacedVersion, $event->previousAuthorKey, $event->contentAuthorKey, $event->replacedOtherAuthor, $event->kindChanged]);
        // The same base again: a conflict naming the current version, nothing stored is left.
        try {
            $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $id, 1, self::source('<p>late</p>'));
            self::fail('conflict expected');
        } catch (VersionConflictException $conflict) {
            self::assertSame(2, $conflict->currentVersion);
        }
        self::assertCount(2, $this->memoryStore()->objects);
        // Restore 1 over 2, then remove it with a new version: the content of 1 is still there.
        $this->events = [];
        $v3           = $this->operations()->restore(self::actor('alice'), 's-team-a', $id, 1, 2);
        self::assertSame(3, $v3->version);
        $restored = $this->published(0);
        self::assertSame([1, 'erin', 'erin', true], [$restored->restoredFrom, $restored->previousAuthorKey, $restored->contentAuthorKey, $restored->replacedOtherAuthor]);
        $view = $this->operations()->view(self::actor('bob'), 's-team-a', $id);
        self::assertSame(3, $view->artifact->currentVersion);
        self::assertSame(1, $view->selected->restoredFrom);
        self::assertSame($view->versions[0]->contentReference, $view->selected->contentReference);
        $this->expectFailure(VersionConflictException::class, fn (): PublishResult => $this->operations()->restore(self::actor('alice'), 's-team-a', $id, 1, 2));
        $this->expectFailure(ArtifactNotFoundException::class, fn (): PublishResult => $this->operations()->restore(self::actor('alice'), 's-team-a', $id, 9, 3));
        $this->expectFailure(ActionForbiddenException::class, fn (): PublishResult => $this->operations()->restore(self::actor('bob'), 's-team-a', $id, 1, 3));
        $this->expectFailure(ActionForbiddenException::class, fn (): PublishResult => $this->operations()->publishVersion(self::actor('bob'), 's-team-a', $id, 3, self::source('<p>x</p>')));
        // A restore of a restore: the content author is the first author of those bytes.
        $this->operations()->publishVersion(self::actor('erin'), 's-team-a', $id, 3, self::source('<p>four</p>'));
        $this->events = [];
        $this->operations()->restore(self::actor('erin'), 's-team-a', $id, 3, 4);
        $again = $this->published(0);
        self::assertSame(['erin', 'erin', false], [$again->previousAuthorKey, $again->contentAuthorKey, $again->replacedOtherAuthor]);
        $this->events = [];
        $this->operations()->restore(self::actor('erin'), 's-team-a', $id, 5, 5);
        $chain = $this->published(0);
        self::assertSame('alice', $chain->contentAuthorKey);
        // An old version selected.
        self::assertFalse($this->operations()->view(self::actor('bob'), 's-team-a', $id, 2)->isCurrent());
        $this->expectFailure(ArtifactNotFoundException::class, fn (): ArtifactView => $this->operations()->view(self::actor('bob'), 's-team-a', $id, 99));
    }

    #[Test]
    public function aFailedStoreOrWriteLeavesNothing(): void
    {
        $this->start();
        $this->memoryStore()->failPut = true;
        $this->expectFailure(StoreUnavailableException::class, fn (): PublishResult => $this->publish());
        $this->memoryStore()->failPut = false;
        // The right is lost between the check and the write: the stored bytes go (9.11).
        $this->policy()->allowCalls = 1;
        $this->expectFailure(ArtifactNotFoundException::class, fn (): PublishResult => $this->publish());
        self::assertSame([], $this->memoryStore()->objects);
        self::assertCount(1, $this->memoryStore()->expired);
        $this->policy()->allowCalls = null;
        $id                         = $this->publish()->artifactId;
        $this->policy()->allowCalls = 1;
        $this->expectFailure(ArtifactNotFoundException::class, fn (): PublishResult => $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $id, 1, self::source('<p>2</p>')));
        self::assertCount(1, $this->memoryStore()->objects);
        $this->policy()->allowCalls = null;
        // keep() and expire() failures are logged, not thrown.
        $this->memoryStore()->failKeep   = true;
        $this->memoryStore()->failExpire = true;
        $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $id, 1, self::source('<p>2</p>'));
        $this->operations()->trash(self::actor('alice'), 's-team-a', $id);
        $this->operations()->purge(self::actor('alice'), 's-team-a', $id);
        $logger = $this->service('logger', RecordingLogger::class);
        self::assertCount(2, $logger->messages('error'));
    }

    #[Test]
    public function renameTrashUntrashPurgeAndTheirEvents(): void
    {
        $this->start();
        $id = $this->publish()->artifactId;
        $this->operations()->publishVersion(self::actor('alice'), 's-team-a', $id, 1, self::source('<p>2</p>'));
        $this->events = [];
        $this->expectFailure(TitleChangedException::class, fn () => $this->operations()->rename(self::actor('alice'), 's-team-a', $id, 'Old', 'New'));
        $this->expectFailure(ActionForbiddenException::class, fn () => $this->operations()->rename(self::actor('bob'), 's-team-a', $id, 'Sales report', 'New'));
        $this->operations()->rename(self::actor('alice'), 's-team-a', $id, 'Sales report', ' Sales 2026 ');
        self::assertSame('Sales 2026', $this->operations()->view(self::actor('bob'), 's-team-a', $id)->artifact->title);
        // Erin is an editor: she may delete only what she created.
        $this->expectFailure(ActionForbiddenException::class, fn () => $this->operations()->trash(self::actor('erin'), 's-team-a', $id));
        $erins = $this->publish(person: 'erin')->artifactId;
        $this->operations()->trash(self::actor('erin'), 's-team-a', $erins);
        $this->operations()->trash(self::actor('alice'), 's-team-a', $id);
        $this->expectFailure(ArtifactNotFoundException::class, fn (): ArtifactView => $this->operations()->view(self::actor('alice'), 's-team-a', $id));
        $this->expectFailure(ArtifactNotFoundException::class, fn () => $this->operations()->trash(self::actor('alice'), 's-team-a', $id));
        self::assertCount(2, $this->operations()->trashList(self::actor('alice'), 's-team-a', 1)->items);
        self::assertCount(0, $this->operations()->trashList(self::actor('bob'), 's-team-a', 1)->items);
        self::assertCount(1, $this->operations()->trashList(self::actor('erin'), 's-team-a', 1)->items);
        $this->expectFailure(ArtifactNotFoundException::class, fn () => $this->operations()->untrash(self::actor('bob'), 's-team-a', $id));
        $this->operations()->untrash(self::actor('alice'), 's-team-a', $id);
        $this->expectFailure(ArtifactNotFoundException::class, fn () => $this->operations()->untrash(self::actor('alice'), 's-team-a', $id));
        $this->expectFailure(ArtifactNotFoundException::class, fn () => $this->operations()->purge(self::actor('alice'), 's-team-a', $id));
        $this->operations()->purge(self::actor('erin'), 's-team-a', $erins);
        self::assertSame([ArtifactRenamed::class, ArtifactPublished::class, ArtifactTrashed::class, ArtifactTrashed::class, ArtifactRestoredFromTrash::class, ArtifactPurged::class], array_map(static fn (object $e): string => $e::class, $this->events));
        self::assertContains('mem:0003', $this->memoryStore()->expired);
    }

    #[Test]
    public function blockHidesEverywhereAndOnlyInstanceAdministratorsMayDoIt(): void
    {
        $this->start();
        $id = $this->publish()->artifactId;
        $this->expectFailure(ActionForbiddenException::class, fn () => $this->operations()->block(self::actor('alice'), $id));
        $this->expectFailure(ArtifactNotFoundException::class, fn () => $this->operations()->block(self::actor('carol'), $id));
        $this->expectFailure(ArtifactNotFoundException::class, fn () => $this->operations()->block(self::actor('root'), 'no-such-id'));
        self::assertCount(1, $this->operations()->adminList(self::actor('root'), 0)->items);
        self::assertCount(0, $this->operations()->adminList(self::actor('alice'), 1)->items);
        $this->operations()->block(self::actor('root'), $id);
        $this->expectFailure(ArtifactNotFoundException::class, fn (): ArtifactView => $this->operations()->view(self::actor('alice'), 's-team-a', $id));
        self::assertCount(0, $this->operations()->list(self::actor('alice'), 's-team-a', 1)->items);
        // A blocked artifact in the trash is neither listed nor restored nor purged by the scope.
        $this->operations()->unblock(self::actor('root'), $id);
        $this->operations()->trash(self::actor('alice'), 's-team-a', $id);
        $this->operations()->block(self::actor('root'), $id);
        self::assertCount(0, $this->operations()->trashList(self::actor('alice'), 's-team-a', 1)->items);
        $this->expectFailure(ArtifactNotFoundException::class, fn () => $this->operations()->purge(self::actor('alice'), 's-team-a', $id));
        $this->clock()->modify('+40 days');
        self::assertSame(0, $this->operations()->purgeExpiredTrash());
        $this->operations()->unblock(self::actor('root'), $id);
        self::assertSame(1, $this->operations()->purgeExpiredTrash());
        self::assertSame([ArtifactPublished::class, ArtifactBlocked::class, ArtifactUnblocked::class, ArtifactTrashed::class, ArtifactBlocked::class, ArtifactUnblocked::class, ArtifactPurged::class], array_map(static fn (object $e): string => $e::class, $this->events));
    }

    #[Test]
    public function theTrashIsPurgedAfterItsDaysOnly(): void
    {
        $this->start();
        $id = $this->publish()->artifactId;
        $this->operations()->trash(self::actor('alice'), 's-team-a', $id);
        $this->clock()->modify('+29 days');
        self::assertSame(0, $this->operations()->purgeExpiredTrash());
        $this->clock()->modify('+2 days');
        self::assertSame(1, $this->operations()->purgeExpiredTrash());
        self::assertSame([], $this->memoryStore()->objects);
    }

    #[Test]
    public function pruningKeepsStableVersionsAndPrefersTokenVersions(): void
    {
        $this->start();
        $id   = $this->publish()->artifactId;
        $api  = new ArtifactActor(ArtifactSubject::person('alice'), Channel::API, 'tok-1');
        $base = 1;
        // A stable version (current for two days).
        $this->clock()->modify('+2 days');
        for ($i = 0; $i < 70; ++$i) {
            $actor = $i % 2 === 0 ? $api : self::actor('alice');
            $base  = $this->operations()->publishVersion($actor, 's-team-a', $id, $base, self::source('<p>' . $i . '</p>'))->version;
            $this->clock()->modify('+' . ($i + 1) . ' seconds');
        }
        $view    = $this->operations()->view(self::actor('alice'), 's-team-a', $id);
        $numbers = array_map(static fn (VersionRecord $v): int => $v->number, $view->versions);
        self::assertContains(1, $numbers, 'the stable version stays');
        self::assertCount(1 + PruningRule::KEEP_OTHERS + 1, $view->versions);
        self::assertContains(71, $numbers);
        // Restore after many versions, the plan full: allowed.
        self::assertSame(72, $this->operations()->restore(self::actor('alice'), 's-team-a', $id, 1, 71)->version);
        self::assertGreaterThan(10, count($this->memoryStore()->expired));
    }

    /**
     * The recorded event at `$index`, a publish.
     */
    private function published(int $index): ArtifactPublished
    {
        $event = $this->events[$index] ?? null;
        self::assertInstanceOf(ArtifactPublished::class, $event);

        return $event;
    }

    /**
     * Boots with the memory store and the directory, recording the kit's events.
     */
    private function start(): void
    {
        $this->boot([], ['memory_store' => true]);
        $this->events = [];
        $dispatcher   = $this->service('event_dispatcher', EventDispatcherInterface::class);
        foreach ([ArtifactPublished::class, ArtifactRenamed::class, ArtifactTrashed::class, ArtifactRestoredFromTrash::class, ArtifactPurged::class, ArtifactBlocked::class, ArtifactUnblocked::class] as $class) {
            $dispatcher->addListener($class, function (object $event): void {
                $this->events[] = $event;
            });
        }
    }

    /**
     * @param callable(): mixed $call
     */
    private static function assertRefused(string $reason, callable $call): void
    {
        try {
            $call();
            self::fail('refused expected: ' . $reason);
        } catch (ContentRefusedException $refused) {
            self::assertSame($reason, $refused->reason);
        }
    }

    /**
     * @param class-string<Throwable> $class
     * @param callable(): mixed $call
     */
    private function expectFailure(string $class, callable $call): void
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
