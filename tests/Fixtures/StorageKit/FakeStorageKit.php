<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\StorageKit;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Bridge\StorageKit\StorageKitUserResolverInterface;
use Nowo\StorageKitBundle\Context\GenericFileContextInterface;
use Nowo\StorageKitBundle\Download\FileNotDeliverable;
use Nowo\StorageKitBundle\Download\FileReaderInterface;
use Nowo\StorageKitBundle\Download\FileStream;
use Nowo\StorageKitBundle\Reference\FileReferencesInterface;
use Nowo\StorageKitBundle\Upload\FileUploaderInterface;
use Nowo\StorageKitBundle\Upload\StoredFileSource;
use Nowo\StorageKitBundle\Upload\StoredFileView;
use RuntimeException;
use stdClass;

use function file_get_contents;
use function hash;
use function sprintf;
use function strlen;

/**
 * StorageKit's ports in memory, for the kernel test of the storage_kit adapter: uploads go through the file context
 * the kit registered (tagged `nowo_storage_kit.file_context`), as in StorageKit.
 */
final class FakeStorageKit implements FileUploaderInterface, FileReaderInterface, FileReferencesInterface, StorageKitUserResolverInterface
{
    /** @var array<string, array{0: string, 1: string, 2: string}> uuid => [bytes, type, context id] */
    public array $files = [];

    /** @var list<string> */
    public array $calls = [];

    private int $next = 0;

    /**
     * @param iterable<GenericFileContextInterface> $contexts
     */
    public function __construct(private readonly iterable $contexts)
    {
    }

    public function uploadFile(object $user, string $contextType, string $contextId, StoredFileSource $source, string $originalName, string $mediaType): StoredFileView
    {
        foreach ($this->contexts as $context) {
            if ($context->type() === $contextType && $context->writableTarget($user, $contextId) !== null) {
                $bytes              = (string) file_get_contents($source->path);
                $uuid               = sprintf('00000000-0000-4000-8000-%012d', ++$this->next);
                $this->files[$uuid] = [$bytes, $contextType, $contextId];

                return new StoredFileView($uuid, null, $contextType, $contextId, $originalName, $mediaType, strlen($bytes), 0, 0, hash('sha256', $bytes), strlen($bytes), [], null, null, new DateTimeImmutable());
            }
        }

        throw new RuntimeException('The context is not writable.');
    }

    public function afterCommit(StoredFileView ...$uploaded): void
    {
    }

    public function open(string $uuid, string $contextType, string $contextId, string $variant, ?int $length = null): FileStream
    {
        $file = $this->files[$uuid] ?? throw new FileNotDeliverable('No such file.');
        if ($file[1] !== $contextType || $file[2] !== $contextId) {
            throw new FileNotDeliverable('No such file.');
        }

        return new FileStream([$file[0]], strlen($file[0]), 'application/octet-stream');
    }

    public function sync(string $type, string $id, string $text, ?array $context): void
    {
        $this->calls[] = 'sync ' . $id;
    }

    public function forget(string $type, array $ids): void
    {
        $this->calls[] = 'forget';
    }

    public function user(string $personKey): stdClass
    {
        return new stdClass();
    }
}
