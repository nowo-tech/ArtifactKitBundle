<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

/**
 * The host's stable subject key of the signed-in user on the kit's pages (not in the contract's port table: the
 * contract's "the host's stable id of the person"). The default uses `getUserIdentifier()`; a host whose identifier
 * can change (an e-mail address) aliases its own implementation. Never called on the content route.
 */
interface ArtifactSubjectKeyResolverInterface
{
    /**
     * The person key of a security user, or null when the user is not a person of the kit (answered 404).
     *
     * @param object $user the security user of the request
     */
    public function personKey(object $user): ?string;
}
