<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Unit\Bridge;

use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use Nowo\ArtifactKitBundle\Bridge\Monolog\RedactTicketsProcessor;
use Nowo\ArtifactKitBundle\Bridge\StorageKit\ArtifactFileContext;
use Nowo\ArtifactKitBundle\Bridge\StorageKit\StorageKitContentStore;
use Nowo\ArtifactKitBundle\Bridge\StorageKit\StorageKitUserResolverInterface;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentOwner;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\StorageKitBundle\Context\FileContextTarget;
use Nowo\StorageKitBundle\Download\FileNotDeliverable;
use Nowo\StorageKitBundle\Download\FileReaderInterface;
use Nowo\StorageKitBundle\Download\FileStream;
use Nowo\StorageKitBundle\Lifecycle\FileRemoverInterface;
use Nowo\StorageKitBundle\Lifecycle\RemovedFile;
use Nowo\StorageKitBundle\Reference\FileReferencesInterface;
use Nowo\StorageKitBundle\Reference\FileUris;
use Nowo\StorageKitBundle\Upload\FileUploaderInterface;
use Nowo\StorageKitBundle\Upload\StoredFileSource;
use Nowo\StorageKitBundle\Upload\StoredFileView;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Throwable;

use function file_put_contents;
use function hash;
use function str_repeat;
use function strlen;
use function sys_get_temp_dir;
use function tempnam;

/**
 * The StorageKit store (contract 5.2) with StorageKit's ports faked, its file context, and the log redaction.
 */
final class BridgesTest extends TestCase
{
    /** @var list<string> */
    private array $calls = [];

    private string $writable = '';

    #[Test]
    public function theStorageKitStorePutsKeepsOpensAndExpires(): void
    {
        $context = new ArtifactFileContext(1000);
        $store   = $this->store($context, 'ok');
        $bytes   = '<p>hello</p>';
        $ref     = $store->put(self::source($bytes), new ArtifactContentOwner('s', 'a', 'alice', strlen($bytes), hash('sha256', $bytes)));
        $ctx     = StorageKitContentStore::contextId('s', 'a');
        self::assertSame('sk1:' . $ctx . ':00000000-0000-4000-8000-000000000001', $ref);
        self::assertSame($ctx, $this->writable, 'the context was writable only during the upload');
        self::assertNull($context->writableTarget(new stdClass(), $ctx));
        $store->keep([$ref, 'other']);
        self::assertContains('sync artifact_kit 00000000-0000-4000-8000-000000000001 storage-file:00000000-0000-4000-8000-000000000001', $this->calls);
        $stream = $store->open($ref, 's', 'a');
        self::assertSame(5, $stream->size());
        self::assertSame('hello', $stream->read(10));
        $stream->close();
        $store->expire([$ref, 'other']);
        self::assertContains('forget 00000000-0000-4000-8000-000000000001', $this->calls);
        self::assertSame([], $store->olderThan(new DateTimeImmutable(), null));
        foreach ([['sk1:bad', 's', 'a'], [$ref, 's', 'b']] as [$reference, $scope, $artifact]) {
            self::assertUnavailable(static fn (): ArtifactContentStream => $store->open($reference, $scope, $artifact));
        }
        self::assertUnavailable(fn (): ArtifactContentStream => $this->store($context, 'gone')->open($ref, 's', 'a'));
        // A size or hash that does not match: the upload is expired.
        $this->calls = [];
        self::assertUnavailable(static fn (): string => $store->put(self::source($bytes), new ArtifactContentOwner('s', 'a', 'alice', strlen($bytes), hash('sha256', 'x'))));
        self::assertContains('expire 00000000-0000-4000-8000-000000000001', $this->calls);
        // No StorageKit user for the person.
        self::assertUnavailable(fn (): string => $this->store($context, 'nobody')->put(self::source($bytes), new ArtifactContentOwner('s', 'a', 'alice', 1, 'x')));
    }

    #[Test]
    public function theFileContextAnswersNobodyAndResets(): void
    {
        $context = new ArtifactFileContext(5);
        self::assertSame('artifact_kit', $context->type());
        self::assertSame([], $context->readable(new stdClass(), ['x']));
        self::assertSame(['x'], $context->existing(['x']));
        self::assertSame(['application/octet-stream'], $context->acceptedTypes());
        self::assertSame(5, $context->maxBytes());
        $context->open('x');
        self::assertNotNull($context->writableTarget(new stdClass(), 'x'));
        self::assertNull($context->writableTarget(new stdClass(), 'y'));
        $context->reset();
        self::assertNull($context->writableTarget(new stdClass(), 'x'));
    }

    #[Test]
    public function ticketAddressesAreRedactedFromLogs(): void
    {
        $record = new LogRecord(new DateTimeImmutable(), 'app', Level::Info, 'GET /artifacts/r/AAAAAAAAAAAAAAAAAAAA', ['uri' => '/artifacts/r/BBBBBBBBBBBBBBBBBBBB', 'nested' => ['x' => '/r/CCCCCCCCCCCCCCCCCCCC'], 'n' => 1], ['short' => '/r/abc']);
        $clean  = (new RedactTicketsProcessor())($record);
        self::assertSame('GET /artifacts/r/[redacted]', $clean->message);
        self::assertSame(['uri' => '/artifacts/r/[redacted]', 'nested' => ['x' => '/r/[redacted]'], 'n' => 1], $clean->context);
        self::assertSame(['short' => '/r/abc'], $clean->extra);
        $ticket = str_repeat('Az09_-', 25);
        $record = new LogRecord(new DateTimeImmutable(), 'app', Level::Info, 'moved to /artifacts/%72/' . $ticket . '?x=1', ['ticket' => 'short', 'route_parameters' => ['ticket' => $ticket], 'token' => $ticket, 'below' => str_repeat('a', 119)]);
        $clean  = (new RedactTicketsProcessor())($record);
        self::assertSame('moved to /artifacts/%72/[redacted]?x=1', $clean->message);
        self::assertSame(['ticket' => '[redacted]', 'route_parameters' => ['ticket' => '[redacted]'], 'token' => '[redacted]', 'below' => str_repeat('a', 119)], $clean->context);
    }

    private function store(ArtifactFileContext $context, string $mode): StorageKitContentStore
    {
        $test     = $this;
        $uploader = new class($test, $context) implements FileUploaderInterface {
            public function __construct(private readonly BridgesTest $test, private readonly ArtifactFileContext $context)
            {
            }

            public function uploadFile(object $user, string $contextType, string $contextId, StoredFileSource $source, string $originalName, string $mediaType): StoredFileView
            {
                $this->test->wrote($this->context->writableTarget($user, $contextId) instanceof FileContextTarget ? $contextId : '');
                $bytes = (string) file_get_contents($source->path);

                return new StoredFileView('00000000-0000-4000-8000-000000000001', null, $contextType, $contextId, $originalName, $mediaType, strlen($bytes), 0, 0, hash('sha256', $bytes), strlen($bytes), [], null, null, new DateTimeImmutable());
            }

            public function afterCommit(StoredFileView ...$uploaded): void
            {
            }
        };
        $reader = new class($mode) implements FileReaderInterface {
            public function __construct(private readonly string $mode)
            {
            }

            public function open(string $uuid, string $contextType, string $contextId, string $variant, ?int $length = null): FileStream
            {
                if ($this->mode === 'gone') {
                    throw new FileNotDeliverable('No such file.');
                }

                return new FileStream(['hello'], 5, 'application/octet-stream');
            }
        };
        $references = new class($test) implements FileReferencesInterface {
            public function __construct(private readonly BridgesTest $test)
            {
            }

            public function sync(string $type, string $id, string $text, ?array $context): void
            {
                $this->test->call('sync ' . $type . ' ' . $id . ' ' . $text);
            }

            public function forget(string $type, array $ids): void
            {
                $this->test->call('forget ' . implode(',', $ids));
            }
        };
        $remover = new class($test) implements FileRemoverInterface {
            public function __construct(private readonly BridgesTest $test)
            {
            }

            public function remove(string $uuid, string $contextType, string $contextId): ?RemovedFile
            {
                return null;
            }

            public function expire(string $uuid, string $contextType, string $contextId): ?RemovedFile
            {
                $this->test->call('expire ' . $uuid);

                return null;
            }

            public function afterCommit(RemovedFile ...$removed): void
            {
            }
        };
        $users = new class($mode) implements StorageKitUserResolverInterface {
            public function __construct(private readonly string $mode)
            {
            }

            public function user(string $personKey): ?object
            {
                return $this->mode === 'nobody' ? null : new stdClass();
            }
        };

        return new StorageKitContentStore($uploader, $reader, $references, $remover, new FileUris(), $context, $users);
    }

    /**
     * Records a call of a fake port.
     */
    public function call(string $call): void
    {
        $this->calls[] = $call;
    }

    /**
     * Records the context that was writable during an upload.
     */
    public function wrote(string $contextId): void
    {
        $this->writable = $contextId;
    }

    private static function source(string $bytes): ArtifactContentSource
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'ak');
        file_put_contents($path, $bytes);

        return new ArtifactContentSource($path, strlen($bytes));
    }

    /**
     * @param callable(): mixed $call
     */
    private static function assertUnavailable(callable $call): void
    {
        try {
            $call();
            self::fail('unavailable expected');
        } catch (Throwable $failure) {
            self::assertInstanceOf(StoreUnavailableException::class, $failure);
        }
    }
}
