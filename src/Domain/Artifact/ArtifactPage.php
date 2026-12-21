<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Artifact;

/**
 * One page of a list: the rows the actor may see, the page, its size, the rows walked in all, and whether the actor
 * may publish into the scope.
 */
final readonly class ArtifactPage
{
    /**
     * @param list<ArtifactRecord> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
        public bool $mayPublish,
    ) {
    }
}
