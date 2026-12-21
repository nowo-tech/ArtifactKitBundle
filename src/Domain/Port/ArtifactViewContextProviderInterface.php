<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;

/**
 * Under which temporary access the person is looking at a scope (contract 4.1): at most 200 bytes that only the host
 * understands (the id of a stored grant, "at most as a member"), or null. Called only on the kit's pages, while the
 * person's session exists; the kit puts the answer, unchanged, into the ticket and gives it back to the access policy.
 * Optional: without it the kit uses null (own rights only).
 */
interface ArtifactViewContextProviderInterface
{
    /**
     * The view context of the subject in the scope, or null.
     */
    public function viewContext(ArtifactSubject $subject, string $scopeKey): ?string;
}
