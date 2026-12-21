<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Artifact;

/**
 * One page of a list: the rows the actor may see, the page, its size, whether another page follows, and whether the
 * actor may publish into the scope. There is no total: it would count artifacts the actor may not see.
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
        public bool $hasNext,
        public bool $mayPublish,
    ) {
    }
}
