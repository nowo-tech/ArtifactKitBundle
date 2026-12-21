<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Support;

use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactViewContextProviderInterface;

/**
 * The default view context: none, so a person acts with own rights only, also an administrator (contract 4.1 rule 5).
 */
final readonly class NullViewContextProvider implements ArtifactViewContextProviderInterface
{
    /**
     * {@inheritDoc}
     */
    public function viewContext(ArtifactSubject $subject, string $scopeKey): ?string
    {
        return null;
    }
}
