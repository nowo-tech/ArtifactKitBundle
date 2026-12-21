<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web;

use Nowo\ArtifactKitBundle\Domain\Exception\ArtifactNotFoundException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactScopeResolverInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactSubjectKeyResolverInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactViewContextProviderInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

use function is_string;

/**
 * Who calls a kit page, and about which scope: the subject comes from the signed-in user through the subject key
 * resolver, the view context from the host's provider (contract 4.1). Without a signed-in user the firewall's entry
 * point answers (sign-in); a user who is not a person of the kit, or an unknown scope, is the same 404 as any other
 * refusal. Stateless: everything is read from the token storage at each call.
 */
final readonly class WebContext
{
    /**
     * Dependencies.
     */
    public function __construct(
        private ArtifactScopeResolverInterface $scopes,
        private ArtifactSubjectKeyResolverInterface $subjects,
        private ArtifactViewContextProviderInterface $viewContexts,
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    /**
     * The scope key of a route value.
     *
     * @throws ArtifactNotFoundException
     */
    public function scope(string $routeValue): string
    {
        $scope = $this->scopes->scopeKey($routeValue);

        return is_string($scope) && $scope !== '' ? $scope : throw new ArtifactNotFoundException();
    }

    /**
     * The route value of a scope key.
     */
    public function routeValue(string $scopeKey): string
    {
        return $this->scopes->routeValue($scopeKey);
    }

    /**
     * The signed-in person on the web, with the view context of the scope.
     *
     * @throws AccessDeniedException when nobody is signed in (the firewall asks to sign in)
     * @throws ArtifactNotFoundException when the user is not a person of the kit
     */
    public function actor(?string $scopeKey): ArtifactActor
    {
        $user = $this->tokens?->getToken()?->getUser();
        if ($user === null) {
            throw new AccessDeniedException();
        }
        $key = $this->subjects->personKey($user);
        if ($key === null || !ArtifactSubject::isKey($key)) {
            throw new ArtifactNotFoundException();
        }
        $subject = ArtifactSubject::person($key);

        return ArtifactActor::web($subject, $scopeKey === null ? null : $this->viewContexts->viewContext($subject, $scopeKey));
    }
}
