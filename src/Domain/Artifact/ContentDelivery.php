<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Artifact;

use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;

/**
 * One load the gate let through (contract 4.3, 4.6): what to send, how, and the place to free afterwards. Exactly one
 * of `stream` (the stored bytes), `body` (rendered Markdown) or `check` (the check page) is the source.
 */
final readonly class ContentDelivery
{
    /**
     * @param ArtifactKind $kind the kind sent
     * @param bool $scripts the page runs its scripts (HTML, `scripts` on)
     * @param ArtifactContentStream|null $stream the stored bytes
     * @param string|null $body rendered HTML (Markdown)
     * @param int $size exact bytes to send
     * @param int $place the gate place
     * @param bool $check the built-in check page of `check-isolation` (filler bytes, no data)
     */
    public function __construct(
        public ArtifactKind $kind,
        public bool $scripts,
        public ?ArtifactContentStream $stream,
        public ?string $body,
        public int $size,
        public int $place,
        public bool $check = false,
    ) {
    }
}
