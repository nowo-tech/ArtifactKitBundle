<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Bridge\StorageKit;

use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\StorageKitBundle\Download\FileStream;

/**
 * A StorageKit {@see FileStream} as the kit's stream: the size StorageKit recorded, bounded reads, close at once.
 */
final readonly class StorageKitContentStream implements ArtifactContentStream
{
    /**
     * @param FileStream $stream StorageKit's bounded stream
     */
    public function __construct(private FileStream $stream)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function size(): int
    {
        return $this->stream->size;
    }

    /**
     * {@inheritDoc}
     */
    public function read(int $maxBytes): string
    {
        return $this->stream->read($maxBytes);
    }

    /**
     * {@inheritDoc}
     */
    public function close(): void
    {
        $this->stream->close();
    }
}
