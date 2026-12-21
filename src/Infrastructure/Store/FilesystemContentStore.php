<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Store;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentOwner;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Throwable;

use function array_slice;
use function bin2hex;
use function fclose;
use function filemtime;
use function fopen;
use function fstat;
use function hash;
use function hash_equals;
use function hash_file;
use function is_dir;
use function is_file;
use function is_link;
use function mkdir;
use function preg_match;
use function random_bytes;
use function rename;
use function rmdir;
use function scandir;
use function sort;
use function strcmp;
use function stream_copy_to_stream;
use function unlink;

use const SORT_STRING;

/**
 * A content store on a local directory (`store.adapter: filesystem`): one server, or a volume all servers share. Each
 * object is `<dir>/<context>/<random>` where the context is SHA-256(scope, NUL, artifact), so a reference of another
 * scope or artifact opens nothing. Writes go to a temporary name in the same directory and are renamed when complete
 * and checked (size and SHA-256). Reads stream the file (no copy). `olderThan()` lists objects by modification time;
 * at the start of a walk it also removes what a crash or an expiry left: partial files and empty directories, both
 * older than the given time.
 * The directory must be outside the public folder. Stateless.
 */
final readonly class FilesystemContentStore implements ArtifactContentStoreInterface
{
    /** Reference format: `fs1:<context>:<object>`. */
    private const PATTERN = '/^fs1:([0-9a-f]{64}):([0-9a-f]{32})$/D';

    /** Page size of `olderThan()`. */
    private const PAGE = 200;

    /**
     * @param string $directory absolute directory of the objects
     */
    public function __construct(private string $directory)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function put(ArtifactContentSource $source, ArtifactContentOwner $owner): string
    {
        $context = hash('sha256', $owner->scopeKey . "\0" . $owner->artifactId);
        $object  = bin2hex(random_bytes(16));
        $dir     = $this->directory . '/' . $context;
        $final   = $dir . '/' . $object;
        $partial = $final . '.part';
        try {
            $in = $source->open();
            // Twice: the daily command may remove the directory, empty for long, between the two calls.
            $out = false;
            for ($try = 0; $out === false && $try < 2; ++$try) {
                if (!is_dir($dir) && !@mkdir($dir, 0o770, true) && !is_dir($dir)) {
                    break;
                }
                $out = @fopen($partial, 'x');
            }
            if ($out === false) {
                fclose($in);

                throw new StoreUnavailableException();
            }
            $copied = stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
            if ($copied !== $owner->bytes || !hash_equals($owner->sha256, (string) hash_file('sha256', $partial)) || !@rename($partial, $final)) {
                throw new StoreUnavailableException();
            }
        } catch (Throwable $failure) {
            if (is_file($partial)) {
                @unlink($partial);
            }

            throw $failure instanceof StoreUnavailableException ? $failure : new StoreUnavailableException($failure);
        }

        return 'fs1:' . $context . ':' . $object;
    }

    /**
     * {@inheritDoc}
     */
    public function keep(array $references): void
    {
        // A directory has no cleaning of its own: nothing to do.
    }

    /**
     * {@inheritDoc}
     */
    public function open(string $reference, string $scopeKey, string $artifactId): ArtifactContentStream
    {
        if (preg_match(self::PATTERN, $reference, $match) !== 1 || !hash_equals(hash('sha256', $scopeKey . "\0" . $artifactId), $match[1])) {
            throw new StoreUnavailableException();
        }
        $path   = $this->directory . '/' . $match[1] . '/' . $match[2];
        $handle = is_link($path) ? false : @fopen($path, 'r');
        if ($handle === false) {
            throw new StoreUnavailableException();
        }
        $stat = fstat($handle);
        if ($stat === false || ($stat['mode'] & 0o170000) !== 0o100000) {
            fclose($handle);

            throw new StoreUnavailableException();
        }

        return new FileContentStream($handle, $stat['size']);
    }

    /**
     * {@inheritDoc}
     */
    public function expire(array $references): void
    {
        foreach ($references as $reference) {
            if (preg_match(self::PATTERN, $reference, $match) === 1) {
                $path = $this->directory . '/' . $match[1] . '/' . $match[2];
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function olderThan(DateTimeImmutable $before, ?string $after): array
    {
        if ($after === null) {
            $this->clean($before->getTimestamp());
        }
        $found = [];
        foreach (self::names($this->directory, '/^[0-9a-f]{64}$/D') as $context) {
            foreach (self::names($this->directory . '/' . $context, '/^[0-9a-f]{32}$/D') as $object) {
                $reference = 'fs1:' . $context . ':' . $object;
                $time      = @filemtime($this->directory . '/' . $context . '/' . $object);
                if (($after === null || strcmp($reference, $after) > 0) && $time !== false && $time < $before->getTimestamp()) {
                    $found[] = $reference;
                }
            }
        }
        sort($found, SORT_STRING);

        return array_slice($found, 0, self::PAGE);
    }

    /**
     * Removes partial files and empty directories older than `$before` (they hold nothing any version uses).
     */
    private function clean(int $before): void
    {
        foreach (self::names($this->directory, '/^[0-9a-f]{64}$/D') as $context) {
            $dir     = $this->directory . '/' . $context;
            $changed = @filemtime($dir);
            foreach (self::names($dir, '/^[0-9a-f]{32}\.part$/D') as $partial) {
                $time = @filemtime($dir . '/' . $partial);
                if ($time !== false && $time < $before) {
                    @unlink($dir . '/' . $partial);
                }
            }
            if ($changed !== false && $changed < $before) {
                @rmdir($dir); // refused by the system unless it is empty
            }
        }
    }

    /**
     * The entries of a directory that match a pattern.
     *
     * @return list<string>
     */
    private static function names(string $directory, string $pattern): array
    {
        $names = is_dir($directory) ? scandir($directory) : false;
        $found = [];
        foreach ($names === false ? [] : $names as $name) {
            if (preg_match($pattern, $name) === 1) {
                $found[] = $name;
            }
        }

        return $found;
    }
}
