<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

/**
 * Public ids of new artifacts: random UUIDs, lowercase (contract 3.1).
 */
interface IdGeneratorInterface
{
    /**
     * A new random UUID.
     */
    public function newId(): string;
}
