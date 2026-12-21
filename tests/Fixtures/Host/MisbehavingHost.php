<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Host listeners that do what a careless application does to every answer (test plan 5): `$mode` `headers` adds a
 * cookie, a header and a second policy; `session` starts the session; `strip` removes the viewer page's policies.
 * Runs between the kit's own response listeners.
 */
final class MisbehavingHost implements EventSubscriberInterface
{
    public string $mode = 'off';

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => [['onResponse', -2000]]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        match ($this->mode) {
            'headers' => (static function () use ($response): void {
                $response->headers->setCookie(Cookie::create('tracking', '1'));
                $response->headers->set('X-Powered-By', 'host');
            })(),
            'policy'  => $response->headers->set('Content-Security-Policy', "default-src 'self'", false),
            'session' => $event->getRequest()->hasSession() ? $event->getRequest()->getSession()->start() : null,
            'strip'   => $response->headers->remove('Content-Security-Policy'),
            default   => null,
        };
    }
}
