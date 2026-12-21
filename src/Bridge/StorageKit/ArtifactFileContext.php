<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Bridge\StorageKit;

use Nowo\StorageKitBundle\Context\FileContextTarget;
use Nowo\StorageKitBundle\Context\GenericFileContextInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * StorageKit's file context `artifact_kit` (contract 9.2): **nobody** may read through StorageKit's own route
 * (`readable()` is always empty, so it answers 404), and only {@see StorageKitContentStore::put()} may write, while
 * it holds the context open; StorageKit's upload endpoint is refused. Contexts never disappear for StorageKit (the kit
 * expires the bytes itself). The open flag lives only for the call and is cleared by `reset()` too (worker mode).
 */
final class ArtifactFileContext implements GenericFileContextInterface, ResetInterface
{
    /** The context type. */
    public const TYPE = 'artifact_kit';

    /** The only media type stored: the kit never lets StorageKit render the bytes. */
    public const MEDIA_TYPE = 'application/octet-stream';

    /** The context id being written by the adapter, or null. */
    private ?string $writing = null;

    /**
     * @param int $maxBytes the kit's `max_bytes` ceiling
     */
    public function __construct(private readonly int $maxBytes = 10485760)
    {
    }

    /**
     * Opens the context for one write of `$contextId` by the adapter.
     */
    public function open(string $contextId): void
    {
        $this->writing = $contextId;
    }

    /**
     * Closes it again.
     */
    public function close(): void
    {
        $this->writing = null;
    }

    /**
     * {@inheritDoc}
     */
    public function reset(): void
    {
        $this->writing = null;
    }

    /**
     * {@inheritDoc}
     */
    public function type(): string
    {
        return self::TYPE;
    }

    /**
     * {@inheritDoc}
     */
    public function readable(?object $viewer, array $ids): array
    {
        return [];
    }

    /**
     * {@inheritDoc}
     */
    public function existing(array $ids): array
    {
        return $ids;
    }

    /**
     * {@inheritDoc}
     */
    public function writableTarget(object $user, string $id): ?FileContextTarget
    {
        return $this->writing !== null && $this->writing === $id ? new FileContextTarget() : null;
    }

    /**
     * {@inheritDoc}
     */
    public function acceptedTypes(): array
    {
        return [self::MEDIA_TYPE];
    }

    /**
     * {@inheritDoc}
     */
    public function maxBytes(): int
    {
        return $this->maxBytes;
    }
}
