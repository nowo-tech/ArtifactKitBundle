<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber;

use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\ContentController;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentHeaders;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\FixedPages;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

use function array_keys;
use function count;
use function in_array;
use function session_status;
use function str_starts_with;

use const PHP_SESSION_ACTIVE;

/**
 * The content route has **no session and no current user** (contract 4.1, ZOG-M2), also in a FrankenPHP worker whose
 * services were not reset:
 *
 * - before any other listener (request, priority 4096): the cookies are removed from the request, its headers, its
 *   server bag and `$_COOKIE`, and the security token is set to null;
 * - at the end (response, priority -4096, and finish request): the token is null again; if a session was started
 *   during the request the answer is a plain 500;
 * - the last response listener keeps only the allowed headers of 4.3 (no `Set-Cookie`, `Link`, `Refresh`,
 *   `Reporting-Endpoints`, `NEL`, `Access-Control-*` …) and answers a plain 500 unless exactly one of the kit's
 *   policies is there;
 * - any exception becomes the fixed 404 page.
 *
 * It holds no request state (the request carries a marker attribute).
 */
final readonly class ContentIsolationSubscriber implements EventSubscriberInterface
{
    /** Request attribute that marks a content request. */
    public const MARKER = '_nowo_artifact_kit_content';

    /**
     * @param string $contentPath the content path prefix, e.g. `/artifacts/r/`
     */
    public function __construct(
        private string $contentPath,
        private ArtifactKitSettingsProviderInterface $settings,
        private FixedPages $fixed,
        private ?TokenStorageInterface $tokens = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST        => ['onRequest', 4096],
            KernelEvents::EXCEPTION      => ['onException', 64],
            KernelEvents::RESPONSE       => ['onResponse', -4096],
            KernelEvents::FINISH_REQUEST => ['onFinishRequest', -4096],
        ];
    }

    /**
     * Strips cookies and the security token from a content request.
     */
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), $this->contentPath)) {
            return;
        }
        $request->attributes->set(self::MARKER, true);
        $request->cookies->replace([]);
        $request->headers->remove('cookie');
        $request->server->remove('HTTP_COOKIE');
        // The superglobal too: PHP's own session reads it (ZOG-M2, case 3). FrankenPHP fills it again per request.
        // @igor-ignore - on purpose: the content route empties the request cookies so PHP's own session cannot read them; each request sets them again.
        $_COOKIE = []; // @phpstan-ignore frankenphp.worker.noSuperglobalAccess (on purpose: PHP's own session reads it)
        $this->tokens?->setToken(null);
    }

    /**
     * Any exception of a content request: the fixed 404 page (nothing of the exception is shown).
     */
    public function onException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if ($request->attributes->get(self::MARKER) !== true) {
            return;
        }
        $this->logger?->warning('Artifact kit: the content route failed with {class}; the fixed 404 page was sent.', ['class' => $event->getThrowable()::class]);
        $event->setResponse($this->fixed->notFound($request, ContentController::frameAncestors($this->settings->settings())));
        $event->allowCustomResponseCode();
    }

    /**
     * The last listener: token null, no session, allowed headers only, the expected policy.
     */
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if ($request->attributes->get(self::MARKER) !== true) {
            return;
        }
        $this->tokens?->setToken(null);
        if (self::sessionStarted($request)) {
            $this->logger?->error('Artifact kit: a session was started on the content route; the answer is 500.');
            $event->setResponse(FixedPages::error());

            return;
        }
        $event->setResponse($this->guard($event->getResponse()));
    }

    /**
     * Token null again after a sub-request or at the end of the main one.
     */
    public function onFinishRequest(FinishRequestEvent $event): void
    {
        if ($event->getRequest()->attributes->get(self::MARKER) === true) {
            $this->tokens?->setToken(null);
        }
    }

    /**
     * Removes every header that is not allowed and checks the policy.
     */
    private function guard(Response $response): Response
    {
        $redirect = $response->isRedirection();
        foreach ($response->headers->getCookies() as $cookie) {
            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
        }
        foreach (array_keys($response->headers->all()) as $name) {
            if (!ContentHeaders::allowed($name, $redirect)) {
                $response->headers->remove($name);
            }
        }
        $ancestors = ContentController::frameAncestors($this->settings->settings());
        $policies  = $response->headers->all('content-security-policy');
        $expected  = [ContentHeaders::staticPolicy($ancestors), ContentHeaders::scriptsPolicy($ancestors), ContentHeaders::staticPolicy()];
        if (count($policies) !== 1 || !in_array($policies[0], $expected, true)) {
            $this->logger?->error('Artifact kit: the content answer did not carry exactly the expected policy; the answer is 500.');

            return FixedPages::error();
        }

        return $response;
    }

    /**
     * Whether a session was started during the request (Symfony's or PHP's own).
     */
    private static function sessionStarted(Request $request): bool
    {
        return ($request->hasSession() && $request->getSession()->isStarted()) || session_status() === PHP_SESSION_ACTIVE;
    }
}
