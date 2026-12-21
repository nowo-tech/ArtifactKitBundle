<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Store;

use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;

use function fclose;
use function fread;
use function is_resource;
use function max;

/**
 * A stream over an open local file: bounded reads, closed once.
 */
final class FileContentStream implements ArtifactContentStream
{
    /**
     * @param resource $handle an open file handle (owned by this stream)
     * @param int $size the file's size when it was opened
     */
    public function __construct(private $handle, private readonly int $size)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function size(): int
    {
        return $this->size;
    }

    /**
     * {@inheritDoc}
     */
    public function read(int $maxBytes): string
    {
        if (!is_resource($this->handle)) {
            return '';
        }
        $chunk = fread($this->handle, max(1, $maxBytes));
        if ($chunk === false) {
            throw new StoreUnavailableException();
        }

        return $chunk;
    }

    /**
     * {@inheritDoc}
     */
    public function close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }
}
