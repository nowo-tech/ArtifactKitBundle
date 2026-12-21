<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\StorageKit;

use Nowo\StorageKitBundle\Lifecycle\FileRemoverInterface;
use Nowo\StorageKitBundle\Lifecycle\RemovedFile;

/**
 * StorageKit's remover over {@see FakeStorageKit}.
 */
final class FakeRemover implements FileRemoverInterface
{
    public function __construct(private readonly FakeStorageKit $files)
    {
    }

    public function remove(string $uuid, string $contextType, string $contextId): ?RemovedFile
    {
        return null;
    }

    public function expire(string $uuid, string $contextType, string $contextId): ?RemovedFile
    {
        unset($this->files->files[$uuid]);

        return null;
    }

    public function afterCommit(RemovedFile ...$removed): void
    {
    }
}
