<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller;

use Nowo\ArtifactKitBundle\Application\ContentGateway;
use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettings;
use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface;
use Nowo\ArtifactKitBundle\Application\Ticket\Ticket;
use Nowo\ArtifactKitBundle\Domain\Exception\ArtifactNotFoundException;
use Nowo\ArtifactKitBundle\Domain\Exception\DownloadRefusedException;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPageAddressInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber\ContentIsolationSubscriber;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentHeaders;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentSender;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\FixedPages;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The content route `GET|HEAD {content base}/{prefix}/r/{ticket}` (contract 4.1 to 4.3, 4.6). No session and no
 * current user ({@see ContentIsolationSubscriber}).
 *
 * - `Sec-Fetch-Dest: iframe`: the content, with the exact headers of 4.3.
 * - `document`: a redirect to the artifact's page (only for a live ticket; else the 404 page).
 * - missing or other: the fixed page "Open this artifact from its page" — never a redirect. With
 *   `require_fetch_metadata` off a missing header gives the content.
 *
 * `Range` is ignored, never 206 or 304; the exact stored size is sent or the download is cut ({@see ContentSender}).
 * Stateless.
 */
final readonly class ContentController
{
    /**
     * Dependencies.
     */
    public function __construct(
        private ContentGateway $gateway,
        private ArtifactKitSettingsProviderInterface $settings,
        private ArtifactPageAddressInterface $pages,
        private FixedPages $fixed,
        private ContentSender $sender,
    ) {
    }

    /**
     * Serves one load.
     */
    public function __invoke(Request $request, string $ticket): Response
    {
        $settings  = $this->settings->settings();
        $ancestors = self::frameAncestors($settings);
        $origin    = $settings->contentOrigin();
        if ($request->attributes->get(ContentIsolationSubscriber::MARKER) !== true) {
            // Called by the host itself (a forward, a route of its own): the request was not isolated.
            return $this->fixed->notFound($request, $ancestors);
        }
        if ($origin !== null && $request->getSchemeAndHttpHost() !== $origin) {
            return $this->fixed->notFound($request, $ancestors);
        }
        $dest = $request->headers->get('Sec-Fetch-Dest');
        if ($dest === 'document') {
            $live = $this->gateway->ticket($ticket);
            if (!$live instanceof Ticket || $live->purpose !== Ticket::PURPOSE_CONTENT) {
                return $this->fixed->notFound($request, $ancestors);
            }

            return new RedirectResponse($this->pages->webUrl($live->scopeKey, $live->artifactId, $live->version), 302, ContentHeaders::base(ContentHeaders::staticPolicy($ancestors)));
        }
        if ($dest !== 'iframe' && ($dest !== null || $settings->requireFetchMetadata)) {
            return $this->fixed->openFromPage($request, $ancestors);
        }
        try {
            $delivery = $this->gateway->open($ticket);
        } catch (ArtifactNotFoundException) {
            return $this->fixed->notFound($request, $ancestors);
        } catch (DownloadRefusedException $refused) {
            return $this->fixed->limit($request, $refused, $ancestors);
        } catch (StoreUnavailableException) {
            return $this->fixed->unavailable($request, $ancestors);
        }

        $policy = $delivery->scripts ? ContentHeaders::scriptsPolicy($ancestors) : ContentHeaders::staticPolicy($ancestors);
        $type   = $delivery->kind === ArtifactKind::Svg ? 'image/svg+xml; charset=UTF-8' : 'text/html; charset=UTF-8';

        $response = $this->sender->response($delivery, ['Content-Type' => $type] + ContentHeaders::base($policy), $settings->downloadsSeconds, $request->isMethod('HEAD'));
        if (!$request->isMethod('HEAD')) {
            // If a listener of the application replaces this answer, the body never runs: the subscriber frees the place.
            $request->attributes->set(ContentIsolationSubscriber::DELIVERY, [$response, fn () => $this->gateway->finish($delivery)]);
        }

        return $response;
    }

    /**
     * `'self'`, or the host application's origin when the content has a site of its own.
     */
    public static function frameAncestors(ArtifactKitSettings $settings): string
    {
        return $settings->contentBaseUrl === null || $settings->appOrigin === null ? "'self'" : $settings->appOrigin;
    }
}
