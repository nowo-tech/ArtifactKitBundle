<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Store;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentOwner;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Infrastructure\Store\FileContentStream;
use Nowo\ArtifactKitBundle\Infrastructure\Store\FilesystemContentStore;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

use function file_put_contents;
use function fopen;
use function getmypid;
use function hash;
use function mkdir;
use function str_repeat;
use function strlen;
use function symlink;
use function sys_get_temp_dir;
use function time;
use function touch;

/**
 * The filesystem store (contract 5.2): writes whole files only, checks size and hash, refuses other owners, links and
 * directories, and lists old objects by page.
 */
final class FilesystemContentStoreTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/nowo-artifact-kit-fs/' . getmypid();
        (new Filesystem())->remove($this->dir);
        mkdir($this->dir, 0o777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(sys_get_temp_dir() . '/nowo-artifact-kit-fs');
    }

    #[Test]
    public function putOpenReadExpireAndList(): void
    {
        $store     = new FilesystemContentStore($this->dir . '/objects');
        $reference = $store->put($this->source('<p>hi</p>'), self::owner('<p>hi</p>'));
        self::assertMatchesRegularExpression('/^fs1:[0-9a-f]{64}:[0-9a-f]{32}$/', $reference);
        $store->keep([$reference]);
        $stream = $store->open($reference, 's', 'a');
        self::assertSame(9, $stream->size());
        self::assertSame('<p>hi</p>', $stream->read(100));
        self::assertSame('', $stream->read(100));
        $stream->close();
        self::assertSame('', $stream->read(1), 'closed');
        $stream->close();
        self::assertSame([], $store->olderThan(new DateTimeImmutable('-1 hour'), null));
        $later = new DateTimeImmutable('+1 hour');
        self::assertSame([$reference], $store->olderThan($later, null));
        self::assertSame([], $store->olderThan($later, $reference));
        // Another owner, a bad reference, a gone file: unavailable.
        foreach ([[$reference, 's', 'b'], ['fs1:zz', 's', 'a']] as [$ref, $scope, $artifact]) {
            self::assertUnavailable(static fn (): ArtifactContentStream => $store->open($ref, $scope, $artifact));
        }
        $store->expire([$reference, 'not-mine', 'fs1:' . str_repeat('0', 64) . ':' . str_repeat('0', 32)]);
        self::assertUnavailable(static fn (): ArtifactContentStream => $store->open($reference, 's', 'a'));
        self::assertSame([], (new FilesystemContentStore($this->dir . '/none'))->olderThan($later, null));
    }

    #[Test]
    public function aWalkRemovesOldPartialFilesAndEmptyDirectories(): void
    {
        $store   = new FilesystemContentStore($this->dir . '/objects');
        $used    = $store->put($this->source('abc'), self::owner('abc'));
        $dir     = $this->dir . '/objects/';
        $context = hash('sha256', "s\0a");
        $old     = time() - 100_000;
        mkdir($dir . str_repeat('1', 64));                                          // empty and old
        mkdir($dir . str_repeat('2', 64));                                          // empty and new
        mkdir($dir . str_repeat('3', 64));                                          // a crash long ago
        mkdir($dir . 'other');                                                      // not the kit's
        touch($dir . str_repeat('3', 64) . '/' . str_repeat('a', 32) . '.part', $old);
        touch($dir . $context . '/' . str_repeat('b', 32) . '.part', $old);         // a crash next to a used object
        touch($dir . $context . '/' . str_repeat('c', 32) . '.part');               // being written now
        foreach ([str_repeat('1', 64), str_repeat('3', 64), $context, 'other'] as $name) {
            touch($dir . $name, $old);
        }
        $before = new DateTimeImmutable('-24 hours');
        // Only the start of a walk cleans.
        $store->olderThan($before, 'fs1:');
        self::assertDirectoryExists($dir . str_repeat('1', 64));
        self::assertSame([], $store->olderThan($before, null));
        self::assertDirectoryDoesNotExist($dir . str_repeat('1', 64));
        self::assertDirectoryExists($dir . str_repeat('2', 64));
        self::assertDirectoryDoesNotExist($dir . str_repeat('3', 64));
        self::assertDirectoryExists($dir . 'other');
        self::assertFileDoesNotExist($dir . $context . '/' . str_repeat('b', 32) . '.part');
        self::assertFileExists($dir . $context . '/' . str_repeat('c', 32) . '.part');
        self::assertSame('abc', $store->open($used, 's', 'a')->read(10));
    }

    #[Test]
    public function linksDirectoriesAndBadWritesAreRefused(): void
    {
        $store   = new FilesystemContentStore($this->dir . '/objects');
        $context = hash('sha256', "s\0a");
        mkdir($this->dir . '/objects/' . $context, 0o777, true);
        file_put_contents($this->dir . '/target', 'x');
        symlink($this->dir . '/target', $this->dir . '/objects/' . $context . '/' . str_repeat('1', 32));
        mkdir($this->dir . '/objects/' . $context . '/' . str_repeat('2', 32));
        touch($this->dir . '/objects/' . $context . '/README');
        self::assertUnavailable(static fn (): ArtifactContentStream => $store->open('fs1:' . $context . ':' . str_repeat('1', 32), 's', 'a'));
        self::assertUnavailable(static fn (): ArtifactContentStream => $store->open('fs1:' . $context . ':' . str_repeat('2', 32), 's', 'a'));
        // The wrong hash: the partial file goes.
        self::assertUnavailable(fn (): string => $store->put($this->source('<p>x</p>'), new ArtifactContentOwner('s', 'a', 'p', 8, str_repeat('0', 64))));
        // The source is gone.
        self::assertUnavailable(fn (): string => $store->put(new ArtifactContentSource($this->dir . '/gone', 3), self::owner('abc')));
        // The directory cannot be made (a file is in the way).
        file_put_contents($this->dir . '/blocked', 'x');
        self::assertUnavailable(fn (): string => (new FilesystemContentStore($this->dir . '/blocked'))->put($this->source('abc'), self::owner('abc')));
        // The partial file cannot be made (its path is too long).
        $long = $this->dir;
        while (strlen($long) < 4000) {
            $long .= '/' . str_repeat('d', min(250, 4000 - strlen($long) - 1));
        }
        self::assertUnavailable(fn (): string => (new FilesystemContentStore($long))->put($this->source('abc'), self::owner('abc')));
    }

    #[Test]
    public function aStreamThatCannotReadIsUnavailable(): void
    {
        $handle = fopen($this->dir, 'r');
        self::assertIsResource($handle);
        $stream = new FileContentStream($handle, 1);
        self::assertUnavailable(static fn (): string => @$stream->read(10));
        $stream->close();
    }

    private function source(string $bytes): ArtifactContentSource
    {
        $path = $this->dir . '/src-' . hash('crc32b', $bytes);
        file_put_contents($path, $bytes);

        return new ArtifactContentSource($path, strlen($bytes));
    }

    private static function owner(string $bytes): ArtifactContentOwner
    {
        return new ArtifactContentOwner('s', 'a', 'p', strlen($bytes), hash('sha256', $bytes));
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
