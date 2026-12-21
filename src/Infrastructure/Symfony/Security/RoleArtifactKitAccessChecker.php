<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Security;

use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function array_intersect;

/**
 * The default checker (REQ-UI-002): the user holds at least one of `security.access_roles`, the role hierarchy applied.
 * An empty list means no role check here (the firewall and the access policy decide). Stateless.
 */
final readonly class RoleArtifactKitAccessChecker implements ArtifactKitAccessCheckerInterface
{
    /**
     * @param list<string> $accessRoles
     */
    public function __construct(private array $accessRoles = ['ROLE_ADMIN'], private ?RoleHierarchyInterface $hierarchy = null)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function canAccess(object $user): bool
    {
        if ($this->accessRoles === []) {
            return true;
        }
        $held = $user instanceof UserInterface ? $user->getRoles() : [];

        return array_intersect($this->hierarchy?->getReachableRoleNames($held) ?? $held, $this->accessRoles) !== [];
    }
}
