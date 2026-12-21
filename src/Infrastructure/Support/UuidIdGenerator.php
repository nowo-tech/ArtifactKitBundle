<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Support;

use Nowo\ArtifactKitBundle\Domain\Port\IdGeneratorInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Random UUIDs (version 4), lowercase: an artifact's public id reveals neither time nor order (contract 3.1).
 */
final readonly class UuidIdGenerator implements IdGeneratorInterface
{
    /**
     * {@inheritDoc}
     */
    public function newId(): string
    {
        return Uuid::v4()->toRfc4122();
    }
}
