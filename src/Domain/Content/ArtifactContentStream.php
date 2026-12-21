<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Content;

/**
 * A stream of stored bytes (contract 5.2): its size, and reads until `''`. The kit sends exactly the size it stored,
 * or cuts the download. Close it in a `finally`.
 */
interface ArtifactContentStream
{
    /**
     * The stored size in bytes.
     */
    public function size(): int;

    /**
     * Up to `$maxBytes` more bytes; `''` at the end.
     */
    public function read(int $maxBytes): string;

    /**
     * Releases the source at once (repeatable).
     */
    public function close(): void;
}
