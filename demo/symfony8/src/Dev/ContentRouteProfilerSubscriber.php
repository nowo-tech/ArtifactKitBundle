<?php

declare(strict_types=1);

namespace App\Dev;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\Profiler\Profiler;

use function str_starts_with;

/**
 * Dev only (config/services.yaml, `when@dev`):
 *
 * - no profile and so no Web Profiler toolbar on the artifact content route, whose body and headers are the kit's
 *   alone (contract 4.3). Worker mode keeps the profiler service between requests, so every other main request turns
 *   it on again;
 * - no toolbar on the viewer page (the profile is still kept, see /_profiler): the toolbar carries Twig Inspector's
 *   filter, a text field, and the viewer page must have none (contract 4.4): the kit's focus guard would keep the
 *   frame inert and show "Open the content in its own window", as it should on a page with a text field.
 */
final readonly class ContentRouteProfilerSubscriber implements EventSubscriberInterface
{
    public function __construct(private Profiler $profiler)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST  => ['onRequest', 4097],
            // After ProfilerListener (-1024) sets X-Debug-Token, before WebDebugToolbarListener (-2048) injects.
            KernelEvents::RESPONSE => ['onResponse', -1500],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        if (str_starts_with($event->getRequest()->getPathInfo(), '/artifacts/r/')) {
            $this->profiler->disable();
        } else {
            $this->profiler->enable();
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        if ($event->isMainRequest() && $event->getRequest()->attributes->get('_route') === 'nowo_artifact_kit_view') {
            $event->getResponse()->headers->remove('X-Debug-Token');
        }
    }
}
