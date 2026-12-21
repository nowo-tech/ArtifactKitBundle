<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use Closure;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;

use function strlen;
use function substr;

/**
 * A stream over a string.
 */
final class MemoryStream implements ArtifactContentStream
{
    public bool $closed = false;

    private int $offset = 0;

    public function __construct(private readonly string $bytes, private readonly ?int $size = null, private readonly ?Closure $onRead = null)
    {
    }

    public function size(): int
    {
        return $this->size ?? strlen($this->bytes);
    }

    public function read(int $maxBytes): string
    {
        if ($this->onRead instanceof Closure) {
            ($this->onRead)();
        }
        $chunk = substr($this->bytes, $this->offset, $maxBytes);
        $this->offset += strlen($chunk);

        return $chunk;
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
