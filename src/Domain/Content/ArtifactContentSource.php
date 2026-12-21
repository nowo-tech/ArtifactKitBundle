<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Content;

use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;
use SensitiveParameter;

use function fclose;
use function fopen;
use function fstat;
use function is_link;
use function str_contains;

/**
 * The bytes to store, as a local file that the kit wrote or received (an upload): its path and size (contract 5.2,
 * `put()`). The store reads it to its end; the path is never user input and never leaves the server.
 */
final readonly class ArtifactContentSource
{
    /**
     * @param string $path absolute path of a local regular file
     * @param int $size its size in bytes
     *
     * @throws InvalidValueException on an empty path, a stream wrapper, a NUL byte or a negative size
     */
    public function __construct(
        #[SensitiveParameter]
        public string $path,
        public int $size,
    ) {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '://') || $size < 0) {
            throw new InvalidValueException('content source');
        }
    }

    /**
     * Opens the file for reading, after checking it is still a regular file of {@see self::$size} bytes. The caller
     * closes the handle.
     *
     * @throws InvalidValueException when it cannot be opened or changed
     *
     * @return resource
     */
    public function open()
    {
        $handle = is_link($this->path) ? false : @fopen($this->path, 'rb');
        if ($handle === false) {
            throw new InvalidValueException('content source');
        }
        $stat = fstat($handle);
        if ($stat === false || ($stat['mode'] & 0o170000) !== 0o100000 || $stat['size'] !== $this->size) {
            fclose($handle);

            throw new InvalidValueException('content source');
        }

        return $handle;
    }
}
