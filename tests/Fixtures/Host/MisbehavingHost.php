<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use RuntimeException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Host listeners that do what a careless application does to every answer (test plan 5): `$mode` `headers` adds a
 * cookie and a header; `policy` a second policy; `host_policy` replaces every policy early; `weaken` replaces it late;
 * `swap` sends an answer of its own; `throw` fails; `session` starts the session; `strip` removes every policy.
 * Runs between the kit's own response listeners.
 */
final class MisbehavingHost implements EventSubscriberInterface
{
    /** A usual policy of an application. */
    public const POLICY = "default-src 'self'; script-src 'self'";

    public string $mode = 'off';

    /** Adds {@see POLICY} to every answer that has none yet, or as a second one. */
    public bool $hostPolicy = false;

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => [['onEarlyResponse', 0], ['onResponse', -2000]]];
    }

    /**
     * The usual place of an application's own policy.
     */
    public function onEarlyResponse(ResponseEvent $event): void
    {
        if ($this->mode === 'host_policy' || $this->hostPolicy) {
            $event->getResponse()->headers->set('Content-Security-Policy', self::POLICY, $this->mode === 'host_policy');
        }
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
            'weaken'  => $response->headers->set('Content-Security-Policy', "default-src *; script-src * 'unsafe-inline'"),
            'swap'    => $event->setResponse(new Response('HOST PAGE', 200, ['Content-Security-Policy' => 'default-src *'])),
            'throw'   => throw new RuntimeException('host listener failed'),
            default   => null,
        };
    }
}
