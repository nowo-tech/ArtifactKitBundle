<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber;

use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentHeaders;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

use function in_array;
use function is_string;

/**
 * The kit's pages around the frame (contract 4.2, 4.4): a **second** `Content-Security-Policy` header,
 * `frame-src <content path>; frame-ancestors 'none'`, added at priority -1300, after every HttpHardening listener
 * (the host's own policy is never edited: an address must pass both), and `Cache-Control: no-store, private`, so a
 * service worker that respects it stores no page with a ticket. The last listener checks that the second policy is
 * still there; otherwise the answer is a plain 500. Stateless (the controller puts the policy in a request attribute).
 */
final readonly class PagePolicySubscriber implements EventSubscriberInterface
{
    /** Request attribute with the exact second policy of the page. */
    public const ATTRIBUTE = '_nowo_artifact_kit_page_policy';

    /**
     * @param LoggerInterface|null $logger where a missing policy is reported
     */
    public function __construct(private ?LoggerInterface $logger = null)
    {
    }

    /**
     * {@inheritDoc}
     */
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => [['onResponse', -1300], ['onLastResponse', -4095]]];
    }

    /**
     * Adds the second policy and the cache rule.
     */
    public function onResponse(ResponseEvent $event): void
    {
        $policy = $event->getRequest()->attributes->get(self::ATTRIBUTE);
        if (!is_string($policy)) {
            return;
        }
        $response = $event->getResponse();
        $response->headers->set('Content-Security-Policy', $policy, false);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
    }

    /**
     * Checks the second policy survived every later listener.
     */
    public function onLastResponse(ResponseEvent $event): void
    {
        $policy = $event->getRequest()->attributes->get(self::ATTRIBUTE);
        if (!is_string($policy)) {
            return;
        }
        if (!in_array($policy, $event->getResponse()->headers->all('content-security-policy'), true)) {
            $this->logger?->error('Artifact kit: the second policy of a viewer page was removed by a later listener; the answer is 500.');
            $event->setResponse(new Response('Internal Server Error', 500, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store, private']));
        }
    }

    /**
     * The policy for a content path (helper for the controllers).
     */
    public static function policy(string $contentPath): string
    {
        return ContentHeaders::pagePolicy($contentPath);
    }
}
