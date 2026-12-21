<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use Closure;
use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentOwner;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use RuntimeException;

use function array_keys;
use function array_slice;
use function count;
use function fclose;
use function sort;
use function sprintf;
use function strcmp;
use function stream_get_contents;
use function strlen;
use function substr;

/**
 * An in-memory content store with failure switches, recording every call.
 */
final class MemoryStore implements ArtifactContentStoreInterface
{
    /** @var array<string, array{0: string, 1: string, 2: string, 3: DateTimeImmutable}> ref => [bytes, scope, artifact, time] */
    public array $objects = [];

    /** @var list<string> */
    public array $kept = [];

    /** @var list<string> */
    public array $expired = [];

    public bool $failPut = false;

    /** put() answers an empty reference (a broken store). */
    public bool $emptyReference = false;

    public bool $failOpen = false;

    public bool $failExpire = false;

    public bool $failKeep = false;

    /** @var int|null a size to report instead of the real one */
    public ?int $lieSize = null;

    public DateTimeImmutable $now;

    /** @var int|null the stream gives at most this many bytes (a store that cuts) */
    public ?int $cut = null;

    /** @var (Closure(): void)|null called on every read of a stream */
    public ?Closure $onRead = null;

    private int $next = 0;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-21 10:00:00');
    }

    public function put(ArtifactContentSource $source, ArtifactContentOwner $owner): string
    {
        if ($this->failPut) {
            throw new RuntimeException('put failed');
        }
        $handle = $source->open();
        $bytes  = (string) stream_get_contents($handle);
        fclose($handle);
        if ($this->emptyReference) {
            return '';
        }
        $reference                 = sprintf('mem:%04d', ++$this->next);
        $this->objects[$reference] = [$bytes, $owner->scopeKey, $owner->artifactId, $this->now];

        return $reference;
    }

    public function keep(array $references): void
    {
        if ($this->failKeep) {
            throw new RuntimeException('keep failed');
        }
        foreach ($references as $reference) {
            $this->kept[] = $reference;
        }
    }

    public function open(string $reference, string $scopeKey, string $artifactId): ArtifactContentStream
    {
        $object = $this->objects[$reference] ?? null;
        if ($this->failOpen || $object === null || $object[1] !== $scopeKey || $object[2] !== $artifactId) {
            throw new StoreUnavailableException();
        }

        return new MemoryStream($this->cut === null ? $object[0] : substr($object[0], 0, $this->cut), $this->lieSize ?? strlen($object[0]), $this->onRead);
    }

    public function expire(array $references): void
    {
        if ($this->failExpire) {
            throw new RuntimeException('expire failed');
        }
        foreach ($references as $reference) {
            $this->expired[] = $reference;
            unset($this->objects[$reference]);
        }
    }

    public function olderThan(DateTimeImmutable $before, ?string $after): array
    {
        $found = [];
        foreach (array_keys($this->objects) as $reference) {
            if ($this->objects[$reference][3] < $before && ($after === null || strcmp($reference, $after) > 0)) {
                $found[] = $reference;
            }
        }
        sort($found);

        return array_slice($found, 0, 2);
    }

    public function count(): int
    {
        return count($this->objects);
    }
}
