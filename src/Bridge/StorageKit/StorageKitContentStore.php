<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Bridge\StorageKit;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentOwner;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Nowo\StorageKitBundle\Download\FileReaderInterface;
use Nowo\StorageKitBundle\Entity\StoredFile;
use Nowo\StorageKitBundle\Lifecycle\FileRemoverInterface;
use Nowo\StorageKitBundle\Reference\FileReferencesInterface;
use Nowo\StorageKitBundle\Reference\FileUris;
use Nowo\StorageKitBundle\Upload\FileUploaderInterface;
use Nowo\StorageKitBundle\Upload\StoredFileSource;
use Throwable;

use function hash;
use function hash_equals;
use function preg_match;

/**
 * The content store on StorageKit (contract 5.2, `store: storage_kit`). Each object is a generic file of the context
 * `artifact_kit` whose id is SHA-256(scope, NUL, artifact): a reference of another scope or artifact opens nothing.
 * Reads go through StorageKit's server-side reader ({@see FileReaderInterface}: `StorageConnection::readRange()`, the
 * connection's stream locally and the S3 body chunks as they arrive), never through its delivery path (no redirect
 * to the bucket, no temporary file). `keep()` adds a StorageKit reference per object, so its purge never treats an
 * artifact's bytes as an orphan; `expire()` drops it and expires the file. StorageKit cleans orphans itself, so
 * `olderThan()` lists nothing; its `purge.retention_days` must be 2 or more (48 hours, contract 5.2). Stateless apart
 * from the context's per-call write flag.
 */
final readonly class StorageKitContentStore implements ArtifactContentStoreInterface
{
    /** Reference format: `sk1:<context id>:<file uuid>`. */
    private const PATTERN = '/^sk1:([0-9a-f]{64}):([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/D';

    /** File name given to StorageKit (contract 3.5: no name of the person's). */
    private const FILE_NAME = 'artifact';

    /**
     * Dependencies (StorageKit's public ports).
     */
    public function __construct(
        private FileUploaderInterface $uploader,
        private FileReaderInterface $reader,
        private FileReferencesInterface $references,
        private FileRemoverInterface $remover,
        private FileUris $uris,
        private ArtifactFileContext $context,
        private StorageKitUserResolverInterface $users,
    ) {
    }

    /**
     * The context id of an artifact.
     */
    public static function contextId(string $scopeKey, string $artifactId): string
    {
        return hash('sha256', $scopeKey . "\0" . $artifactId);
    }

    /**
     * {@inheritDoc}
     */
    public function put(ArtifactContentSource $source, ArtifactContentOwner $owner): string
    {
        $user      = $this->users->user($owner->personKey) ?? throw new StoreUnavailableException();
        $contextId = self::contextId($owner->scopeKey, $owner->artifactId);
        $this->context->open($contextId);
        try {
            $view = $this->uploader->uploadFile($user, ArtifactFileContext::TYPE, $contextId, new StoredFileSource($source->path, $source->size), self::FILE_NAME, ArtifactFileContext::MEDIA_TYPE);
        } finally {
            $this->context->close();
        }
        if ($view->size !== $owner->bytes || !hash_equals($owner->sha256, $view->sha256)) {
            $this->remover->expire($view->uuid, ArtifactFileContext::TYPE, $contextId);

            throw new StoreUnavailableException();
        }

        return 'sk1:' . $contextId . ':' . $view->uuid;
    }

    /**
     * {@inheritDoc}
     */
    public function keep(array $references): void
    {
        foreach ($references as $reference) {
            $parts = self::parse($reference);
            if ($parts !== null) {
                $this->references->sync(ArtifactFileContext::TYPE, $parts[1], $this->uris->uri($parts[1]), [ArtifactFileContext::TYPE, $parts[0]]);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function open(string $reference, string $scopeKey, string $artifactId): ArtifactContentStream
    {
        $parts = self::parse($reference);
        if ($parts === null || !hash_equals(self::contextId($scopeKey, $artifactId), $parts[0])) {
            throw new StoreUnavailableException();
        }
        try {
            return new StorageKitContentStream($this->reader->open($parts[1], ArtifactFileContext::TYPE, $parts[0], StoredFile::VARIANT_ORIGINAL));
        } catch (Throwable $failure) {
            throw new StoreUnavailableException($failure);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function expire(array $references): void
    {
        foreach ($references as $reference) {
            $parts = self::parse($reference);
            if ($parts !== null) {
                $this->references->forget(ArtifactFileContext::TYPE, [$parts[1]]);
                $this->remover->expire($parts[1], ArtifactFileContext::TYPE, $parts[0]);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function olderThan(DateTimeImmutable $before, ?string $after): array
    {
        return [];
    }

    /**
     * The context id and the file uuid of a reference, or null.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function parse(string $reference): ?array
    {
        return preg_match(self::PATTERN, $reference, $match) === 1 ? [$match[1], $match[2]] : null;
    }
}
