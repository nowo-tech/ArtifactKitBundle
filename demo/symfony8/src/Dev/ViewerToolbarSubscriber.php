<?php

declare(strict_types=1);

namespace App\Dev;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Dev only (config/services.yaml, `when@dev`): no Web Profiler toolbar on the artifact viewer page (the profile is
 * still kept, see /_profiler). The toolbar carries Twig Inspector's filter, a text field, and the viewer page must have
 * none (contract 4.4): the kit would keep the frame inert and show "Open the content in its own window", as it should.
 *
 * An application without a text field in its toolbar does not need this. Nothing is needed for the kit's policies or for
 * the content route: the kit keeps both itself.
 */
final readonly class ViewerToolbarSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // After ProfilerListener (-1024) sets X-Debug-Token, before WebDebugToolbarListener (-2048) injects.
        return [KernelEvents::RESPONSE => ['onResponse', -1500]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if ($event->isMainRequest() && $event->getRequest()->attributes->get('_route') === 'nowo_artifact_kit_view') {
            $event->getResponse()->headers->remove('X-Debug-Token');
        }
    }
}
