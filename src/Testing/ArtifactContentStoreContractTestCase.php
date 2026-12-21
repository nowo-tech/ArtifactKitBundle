<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Testing;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentOwner;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

use function array_unique;
use function count;
use function file_put_contents;
use function hash;
use function in_array;
use function mkdir;
use function random_bytes;
use function strlen;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * The rules every content store adapter must keep (contract 5.2). Extend it in the adapter's tests and return a fresh
 * store from {@see self::createStore()}:
 *
 * ```php
 * final class MyStoreTest extends ArtifactContentStoreContractTestCase
 * {
 *     protected function createStore(): ArtifactContentStoreInterface { return new MyStore(...); }
 * }
 * ```
 *
 * A store that cannot list what it wrote (it cleans unreferenced objects itself after at least 48 hours) answers
 * false from {@see self::listsOwnObjects()}.
 */
abstract class ArtifactContentStoreContractTestCase extends TestCase
{
    /** @var list<string> local source files to remove */
    private array $sources = [];

    /**
     * A new, empty store.
     */
    abstract protected function createStore(): ArtifactContentStoreInterface;

    /**
     * Whether `olderThan()` lists the objects this store wrote (false: it always answers an empty list).
     */
    protected function listsOwnObjects(): bool
    {
        return true;
    }

    /**
     * Removes the source files the test wrote.
     */
    protected function tearDown(): void
    {
        foreach ($this->sources as $path) {
            @unlink($path);
        }
        $this->sources = [];
        parent::tearDown();
    }

    /**
     * The bytes come back whole, in reads never larger than asked; a reference holds at most 255 characters; keep() may be repeated.
     */
    #[Test]
    public function storedBytesComeBackWholeInBoundedReads(): void
    {
        $store     = $this->createStore();
        $bytes     = random_bytes(70_000) . '<p>end</p>';
        $reference = $store->put($this->source($bytes), self::owner('scope-1', 'artifact-1', $bytes));
        self::assertNotSame('', $reference);
        self::assertLessThanOrEqual(255, strlen($reference), 'a reference holds at most 255 characters');
        $store->keep([$reference]);
        $store->keep([$reference]);
        $stream = $store->open($reference, 'scope-1', 'artifact-1');
        self::assertSame(strlen($bytes), $stream->size());
        $read = '';
        while (($chunk = $stream->read(8192)) !== '') {
            self::assertLessThanOrEqual(8192, strlen($chunk), 'read() never answers more than asked');
            $read .= $chunk;
        }
        $stream->close();
        self::assertSame($bytes, $read);
    }

    /**
     * The same bytes stored twice give two references.
     */
    #[Test]
    public function everyPutHasItsOwnReference(): void
    {
        $store      = $this->createStore();
        $references = [];
        for ($i = 0; $i < 3; ++$i) {
            $references[] = $store->put($this->source('<p>same</p>'), self::owner('scope-1', 'artifact-1', '<p>same</p>'));
        }
        self::assertCount(3, array_unique($references), 'the same bytes stored twice give two references');
    }

    /**
     * A reference opens nothing for another scope or artifact, and an unknown reference opens nothing.
     */
    #[Test]
    public function aReferenceOpensOnlyForItsScopeAndArtifact(): void
    {
        $store     = $this->createStore();
        $reference = $store->put($this->source('<p>mine</p>'), self::owner('scope-1', 'artifact-1', '<p>mine</p>'));
        $store->keep([$reference]);
        self::assertRefused($store, $reference, 'scope-2', 'artifact-1');
        self::assertRefused($store, $reference, 'scope-1', 'artifact-2');
        self::assertRefused($store, $reference . 'x', 'scope-1', 'artifact-1');
        self::assertRefused($store, 'unknown-reference', 'scope-1', 'artifact-1');
    }

    /**
     * expire() takes effect at once for open(), may be repeated and leaves other references alone.
     */
    #[Test]
    public function expiredReferencesAreGoneAtOnce(): void
    {
        $store     = $this->createStore();
        $reference = $store->put($this->source('<p>old</p>'), self::owner('scope-1', 'artifact-1', '<p>old</p>'));
        $other     = $store->put($this->source('<p>new</p>'), self::owner('scope-1', 'artifact-1', '<p>new</p>'));
        $store->keep([$reference, $other]);
        $store->expire([$reference]);
        $store->expire([$reference, 'unknown-reference']);
        self::assertRefused($store, $reference, 'scope-1', 'artifact-1');
        $stream = $store->open($other, 'scope-1', 'artifact-1');
        self::assertSame('<p>new</p>', $stream->read(100));
        $stream->close();
    }

    /**
     * olderThan() lists each object written before the date once, in pages that end with an empty one.
     */
    #[Test]
    public function oldObjectsAreListedInStablePages(): void
    {
        $store   = $this->createStore();
        $written = [];
        for ($i = 0; $i < 3; ++$i) {
            $written[] = $store->put($this->source('<p>' . $i . '</p>'), self::owner('scope-1', 'artifact-1', '<p>' . $i . '</p>'));
        }
        $listed = [];
        $after  = null;
        $before = new DateTimeImmutable('+1 day');
        for ($pages = 0; $pages < 1000; ++$pages) {
            $page = $store->olderThan($before, $after);
            if ($page === []) {
                break;
            }
            foreach ($page as $reference) {
                self::assertNotContains($reference, $listed, 'a reference is listed once');
                $listed[] = $reference;
                $after    = $reference;
            }
        }
        self::assertLessThan(1000, $pages, 'an empty page ends the walk');
        if (!$this->listsOwnObjects()) {
            self::assertSame([], $listed);

            return;
        }
        foreach ($written as $reference) {
            self::assertTrue(in_array($reference, $listed, true), 'every object written before the date is listed');
        }
        self::assertSame([], $store->olderThan(new DateTimeImmutable('-1 day'), null), 'nothing was written before');
        self::assertGreaterThanOrEqual(count($written), count($listed));
    }

    /**
     * A local source file holding `$bytes`.
     */
    protected function source(string $bytes): ArtifactContentSource
    {
        $dir = sys_get_temp_dir() . '/nowo-artifact-kit-contract';
        @mkdir($dir, 0o700, true);
        $path = tempnam($dir, 'src');
        self::assertIsString($path);
        file_put_contents($path, $bytes);
        $this->sources[] = $path;

        return new ArtifactContentSource($path, strlen($bytes));
    }

    /**
     * The owner of `$bytes` in a scope and an artifact.
     */
    protected static function owner(string $scopeKey, string $artifactId, string $bytes): ArtifactContentOwner
    {
        return new ArtifactContentOwner($scopeKey, $artifactId, 'person-1', strlen($bytes), hash('sha256', $bytes));
    }

    /**
     * `open()` must answer StoreUnavailableException.
     */
    protected static function assertRefused(ArtifactContentStoreInterface $store, string $reference, string $scopeKey, string $artifactId): void
    {
        $failure = null;
        try {
            $store->open($reference, $scopeKey, $artifactId)->close();
        } catch (Throwable $thrown) {
            $failure = $thrown;
        }
        self::assertNotNull($failure, 'open() must refuse ' . $scopeKey . '/' . $artifactId);
        self::assertInstanceOf(StoreUnavailableException::class, $failure, 'open() must throw StoreUnavailableException, not ' . $failure::class);
    }
}
