<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Security\ArtifactKitAccessCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A host's own `security.access_checker`: only `erin`, whatever her roles.
 */
final class HostAccessChecker implements ArtifactKitAccessCheckerInterface
{
    public function canAccess(object $user): bool
    {
        return $user instanceof UserInterface && $user->getUserIdentifier() === 'erin';
    }
}
