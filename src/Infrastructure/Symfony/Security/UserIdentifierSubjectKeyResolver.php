<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Security;

use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactSubjectKeyResolverInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The default person key: the security user's `getUserIdentifier()`, when it is a valid subject key. A host whose
 * identifier can change (an e-mail address) aliases its own resolver with a stable id.
 */
final readonly class UserIdentifierSubjectKeyResolver implements ArtifactSubjectKeyResolverInterface
{
    /**
     * {@inheritDoc}
     */
    public function personKey(object $user): ?string
    {
        if (!$user instanceof UserInterface) {
            return null;
        }
        $key = $user->getUserIdentifier();

        return ArtifactSubject::isKey($key) ? $key : null;
    }
}
