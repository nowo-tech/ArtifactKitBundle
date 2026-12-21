<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller;

use Nowo\ArtifactKitBundle\Application\ArtifactOperations;
use Nowo\ArtifactKitBundle\Domain\Exception\LockConflictException;
use Nowo\ArtifactKitBundle\Domain\Exception\VersionConflictException;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Routing\ArtifactKitRouteLoader as R;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\PageViews;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\UiNames;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\WebContext;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function ctype_digit;
use function is_string;
use function strlen;

/**
 * The POST actions (contract 3.3, 3.4, 8): restore a version (with the base version that was shown), trash, restore
 * from the trash, purge, block and unblock. Each needs its CSRF token, bound to the action and the artifact; a missing
 * or wrong token answers 403 and changes nothing. A version or lock conflict goes back with a message (the lock one
 * with `X-Conflict-Code`). Stateless.
 */
final readonly class ActionController
{
    /** Translation domain. */
    private const D = UiNames::TRANSLATION_DOMAIN;

    /**
     * Dependencies.
     */
    public function __construct(
        private ArtifactOperations $operations,
        private WebContext $web,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Restore an old version as a new one (needs `base`, the current version shown).
     */
    public function restore(Request $request, string $scope, string $id, string $number): RedirectResponse
    {
        $this->check($request, 'restore', $id);
        $scopeKey = $this->web->scope($scope);
        $base     = $request->query->get('base');
        $view     = $this->urls->generate(R::VIEW, ['scope' => $scope, 'id' => $id]);
        if (!is_string($base) || !ctype_digit($base) || strlen($base) > 9) {
            return new RedirectResponse($view, 303);
        }
        try {
            $this->operations->restore($this->web->actor($scopeKey), $scopeKey, $id, (int) $number, (int) $base);
            $this->flash($request, 'success', 'artifact_kit.flash.restored');
        } catch (VersionConflictException) {
            $this->flash($request, 'warning', 'artifact_kit.flash.version_conflict');
        } catch (LockConflictException $lock) {
            $this->lock($request, $lock);
        }

        return new RedirectResponse($view, 303);
    }

    /**
     * Move to the trash.
     */
    public function trash(Request $request, string $scope, string $id): RedirectResponse
    {
        $this->check($request, 'trash', $id);
        $scopeKey = $this->web->scope($scope);
        $list     = $this->urls->generate(R::LIST, ['scope' => $scope]);
        try {
            $this->operations->trash($this->web->actor($scopeKey), $scopeKey, $id);
        } catch (LockConflictException $lock) {
            $this->lock($request, $lock);
        }
        $this->flash($request, 'success', 'artifact_kit.flash.trashed');

        return new RedirectResponse($list, 303);
    }

    /**
     * Restore from the trash.
     */
    public function untrash(Request $request, string $scope, string $id): RedirectResponse
    {
        $this->check($request, 'untrash', $id);
        $scopeKey = $this->web->scope($scope);
        $this->urls->generate(R::TRASH, ['scope' => $scope]);
        try {
            $this->operations->untrash($this->web->actor($scopeKey), $scopeKey, $id);
        } catch (LockConflictException $lock) {
            $this->lock($request, $lock);
        }
        $this->flash($request, 'success', 'artifact_kit.flash.untrashed');

        return new RedirectResponse($this->urls->generate(R::VIEW, ['scope' => $scope, 'id' => $id]), 303);
    }

    /**
     * Purge from the trash (never a blocked artifact).
     */
    public function purge(Request $request, string $scope, string $id): RedirectResponse
    {
        $this->check($request, 'purge', $id);
        $scopeKey = $this->web->scope($scope);
        $trash    = $this->urls->generate(R::TRASH, ['scope' => $scope]);
        try {
            $this->operations->purge($this->web->actor($scopeKey), $scopeKey, $id);
        } catch (LockConflictException $lock) {
            $this->lock($request, $lock);
        }
        $this->flash($request, 'success', 'artifact_kit.flash.purged');

        return new RedirectResponse($trash, 303);
    }

    /**
     * Block (administrator; without opening it).
     */
    public function block(Request $request, string $id): RedirectResponse
    {
        return $this->blocking($request, $id, true);
    }

    /**
     * Unblock (administrator).
     */
    public function unblock(Request $request, string $id): RedirectResponse
    {
        return $this->blocking($request, $id, false);
    }

    /**
     * Block or unblock, behind the `security` node (404 before anything else).
     */
    private function blocking(Request $request, string $id, bool $block): RedirectResponse
    {
        $actor = $this->web->administrator();
        $this->check($request, $block ? 'block' : 'unblock', $id);
        $admin = $this->urls->generate(R::ADMIN);
        try {
            $block ? $this->operations->block($actor, $id) : $this->operations->unblock($actor, $id);
        } catch (LockConflictException $lock) {
            $this->lock($request, $lock);
        }
        $this->flash($request, 'success', $block ? 'artifact_kit.flash.blocked' : 'artifact_kit.flash.unblocked');

        return new RedirectResponse($admin, 303);
    }

    /**
     * The CSRF token of the action (403 otherwise).
     *
     * @throws HttpException
     */
    private function check(Request $request, string $action, string $id): void
    {
        $token = $request->request->get('_token');
        if (!is_string($token) || !$this->csrf->isTokenValid(new CsrfToken(PageViews::csrfId($action, $id), $token))) {
            throw new HttpException(403, 'Invalid CSRF token.');
        }
    }

    /**
     * A lock conflict: 409 with `X-Conflict-Code` (REQ-RUNTIME-003); the message waits on the page to go back to.
     *
     * @throws HttpException always
     */
    private function lock(Request $request, LockConflictException $lock): never
    {
        $this->flash($request, 'warning', 'artifact_kit.flash.lock_conflict');

        throw new HttpException(409, 'Conflict', $lock, ['X-Conflict-Code' => $lock->conflictCode]);
    }

    /**
     * A flash message (when the request has a session with a flash bag).
     */
    private function flash(Request $request, string $type, string $key): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $this->translator->trans($key, [], self::D));
        }
    }
}
