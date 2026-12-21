<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Security;

/**
 * Who may open the administrators' pages (list, block, unblock): the kit's `security.access_checker` (REQ-UI-002,
 * contract 3.4). It is asked **besides** the access policy, which still decides about every single artifact. The user is
 * the one in the call; answer from it, not from the session.
 */
interface ArtifactKitAccessCheckerInterface
{
    /**
     * Whether this signed-in user may open the administrators' pages.
     */
    public function canAccess(object $user): bool;
}
