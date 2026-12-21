<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

use function in_array;
use function is_string;

/**
 * The kit's pages around the frame (contract 4.2, 4.4): a **second** `Content-Security-Policy` header,
 * `frame-src <content path>; frame-ancestors 'none'`, added at priority -1300, after every HttpHardening listener
 * (the host's own policy is never edited: an address must pass both), and `Cache-Control: no-store, private`, so a
 * service worker that respects it stores no page with a ticket. The last listener adds the second policy again when a
 * later listener dropped it (the profiler writes only one policy back). Stateless (the controller puts the policy in a
 * request attribute).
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
     * Adds the second policy again when a later listener dropped it. Policies only add up, so this never weakens the
     * host's own.
     */
    public function onLastResponse(ResponseEvent $event): void
    {
        $policy = $event->getRequest()->attributes->get(self::ATTRIBUTE);
        if (!is_string($policy)) {
            return;
        }
        if (!in_array($policy, $event->getResponse()->headers->all('content-security-policy'), true)) {
            $this->logger?->warning('Artifact kit: another listener dropped the second policy of a viewer page (the profiler or a policy of the application); it was added again.');
            $event->getResponse()->headers->set('Content-Security-Policy', $policy, false);
        }
    }
}
