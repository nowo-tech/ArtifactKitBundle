<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Read-only mapping of `<prefix>artifact_kit_gate` (contract 3.1, 4.6): one fixed row (id 1), the lock every load takes.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'artifact_kit_gate')]
class ArtifactGate
{
    /**
     * Mapping only; the row is created by the gate on first use.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', type: 'integer')]
        public readonly int $id,
        #[ORM\Column(name: 'touched', type: 'integer', options: ['default' => 0])]
        public readonly int $touched,
    ) {
    }
}
