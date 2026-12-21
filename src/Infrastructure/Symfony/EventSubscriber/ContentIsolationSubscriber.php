<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber;

use Closure;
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
use function is_array;
use function is_string;
use function preg_match;
use function rawurldecode;
use function session_status;
use function str_starts_with;
use function strlen;
use function substr;

use const PHP_SESSION_ACTIVE;

/**
 * The content route has **no session and no current user** (contract 4.1, ZOG-M2), also in a FrankenPHP worker whose
 * services were not reset:
 *
 * - before any other listener (request, priority 4096): the cookies are removed from the request, its headers, its
 *   server bag and `$_COOKIE`, the security token is set to null, and the request gets a format of its own, so no
 *   listener treats the answer as a page of the application. The path is compared **decoded**, as the router does; an
 *   address written any other way than the kit writes it (an encoded letter, a front controller or a base path in
 *   front, a trailing slash) is isolated and gets the fixed 404;
 * - right after the router (priority 31): a content route reached under any other path (an extra prefix on the import,
 *   a forwarded controller) gets the same 404;
 * - at the end (response, priority -4096, and finish request): the token is null again; if a session was started
 *   during the request the answer is a plain 500;
 * - the first response listener remembers the kit's answer and its policy; the last one puts that policy back when
 *   another listener changed it (the profiler, a host's own policy), keeps only the allowed headers of 4.3 (no
 *   `Set-Cookie`, `Link`, `Refresh`, `Reporting-Endpoints`, `NEL`, `Access-Control-*` …) and answers a plain 500 when
 *   the answer is not the kit's own. Only the kit's three fixed policies are ever put back;
 * - any exception becomes the fixed 404 page;
 * - when the answer of a load is replaced, its place at the download gate is freed.
 *
 * It holds no request state (all of it is in request attributes).
 */
final readonly class ContentIsolationSubscriber implements EventSubscriberInterface
{
    /** Request attribute that marks a content request. */
    public const MARKER = '_nowo_artifact_kit_content';

    /** Request attribute of the controller: `[Response, Closure(): void]`, the answer that holds a place and how to free it. */
    public const DELIVERY = '_nowo_artifact_kit_delivery';

    /** The format of a content request: not `html`, so nothing is added to its body. */
    public const FORMAT = 'artifact_kit';

    /** Request attribute: `[Response, string]`, the kit's answer and its policy before any other response listener. */
    private const KEPT = '_nowo_artifact_kit_kept';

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
            KernelEvents::REQUEST        => [['onRequest', 4096], ['onMatchedRoute', 31]],
            KernelEvents::EXCEPTION      => ['onException', 64],
            KernelEvents::RESPONSE       => [['onFirstResponse', 4096], ['onResponse', -4096]],
            KernelEvents::FINISH_REQUEST => ['onFinishRequest', -4096],
        ];
    }

    /**
     * Isolates a content request; an address that is not written exactly as the kit writes it ends here.
     */
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $raw     = $request->getPathInfo();
        // Decoded once, like the router: a raw comparison would let `/artifacts/%72/…` through, not isolated.
        $path = rawurldecode($raw);
        if (!str_starts_with($path, $this->contentPath)) {
            return;
        }
        $this->isolate($request);
        if ($raw !== $path || $request->getBaseUrl() !== '' || preg_match('/\A[A-Za-z0-9_-]+\z/', substr($path, strlen($this->contentPath))) !== 1) {
            $event->setResponse($this->notFound($request));
        }
    }

    /**
     * The router found the content controller under a path that is not the content path: isolate, and 404.
     */
    public function onMatchedRoute(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if ($request->attributes->get('_controller') !== ContentController::class || $request->attributes->get(self::MARKER) === true) {
            return;
        }
        $this->logger?->error('Artifact kit: the content route was reached outside its own path; import the routes without a prefix (use route_prefix). The answer is 404.');
        $this->isolate($request);
        $event->setResponse($this->notFound($request));
    }

    /**
     * Marks the request, strips its cookies and the security token.
     */
    private function isolate(Request $request): void
    {
        $request->attributes->set(self::MARKER, true);
        $request->setRequestFormat(self::FORMAT);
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
        $event->setResponse($this->notFound($request));
        $event->allowCustomResponseCode();
        self::release($request, null);
    }

    /**
     * The first listener: remembers the kit's own answer and its policy.
     */
    public function onFirstResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if ($request->attributes->get(self::MARKER) !== true) {
            return;
        }
        $response = $event->getResponse();
        $policy   = $this->policy($response);
        $request->attributes->set(self::KEPT, $policy === null ? null : [$response, $policy]);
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
        } else {
            $event->setResponse($this->guard($event->getResponse(), $request->attributes->get(self::KEPT)));
        }
        self::release($request, $event->getResponse());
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
     * Puts the kit's policy back on the kit's own answer, removes every header that is not allowed and checks the policy.
     *
     * @param mixed $kept what {@see onFirstResponse()} remembered
     */
    private function guard(Response $response, mixed $kept): Response
    {
        if (is_array($kept) && ($kept[0] ?? null) === $response && is_string($kept[1] ?? null) && $response->headers->all('content-security-policy') !== [$kept[1]]) {
            $this->logger?->warning('Artifact kit: another listener changed the policy of a content answer (the profiler or a policy of the application); the kit\'s own policy was put back.');
            $response->headers->set('Content-Security-Policy', $kept[1]);
        }
        $redirect = $response->isRedirection();
        foreach ($response->headers->getCookies() as $cookie) {
            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
        }
        foreach (array_keys($response->headers->all()) as $name) {
            if (!ContentHeaders::allowed($name, $redirect)) {
                $response->headers->remove($name);
            }
        }
        if ($this->policy($response) === null) {
            $this->logger?->error('Artifact kit: the content answer did not carry exactly the expected policy; the answer is 500.');

            return FixedPages::error();
        }

        return $response;
    }

    /**
     * The policy of the answer when it is exactly one of the kit's own, else null.
     */
    private function policy(Response $response): ?string
    {
        $ancestors = ContentController::frameAncestors($this->settings->settings());
        $policies  = $response->headers->all('content-security-policy');
        $policy    = count($policies) === 1 ? $policies[0] : null;

        return in_array($policy, [ContentHeaders::staticPolicy($ancestors), ContentHeaders::scriptsPolicy($ancestors), ContentHeaders::staticPolicy()], true) ? $policy : null;
    }

    /**
     * The fixed 404 page.
     */
    private function notFound(Request $request): Response
    {
        return $this->fixed->notFound($request, ContentController::frameAncestors($this->settings->settings()));
    }

    /**
     * Frees the place of a load whose answer is not the one that is sent (that one frees it itself). Once.
     */
    private static function release(Request $request, ?Response $sent): void
    {
        $delivery = $request->attributes->get(self::DELIVERY);
        if (is_array($delivery) && ($delivery[0] ?? null) !== $sent && ($delivery[1] ?? null) instanceof Closure) {
            $request->attributes->remove(self::DELIVERY);
            $delivery[1]();
        }
    }

    /**
     * Whether a session was started during the request (Symfony's or PHP's own).
     */
    private static function sessionStarted(Request $request): bool
    {
        return ($request->hasSession() && $request->getSession()->isStarted()) || session_status() === PHP_SESSION_ACTIVE;
    }
}
