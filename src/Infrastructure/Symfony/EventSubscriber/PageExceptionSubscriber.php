<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber;

use Nowo\ArtifactKitBundle\Domain\Exception\ActionForbiddenException;
use Nowo\ArtifactKitBundle\Domain\Exception\ArtifactNotFoundException;
use Nowo\ArtifactKitBundle\Domain\Exception\ContentRefusedException;
use Nowo\ArtifactKitBundle\Domain\Exception\DownloadRefusedException;
use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;
use Nowo\ArtifactKitBundle\Domain\Exception\LockConflictException;
use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Domain\Exception\TitleChangedException;
use Nowo\ArtifactKitBundle\Domain\Exception\VersionConflictException;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Routing\ArtifactKitRouteLoader;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\KernelEvents;

use function is_string;
use function str_starts_with;

/**
 * Turns the kit's exceptions on its pages into HTTP errors the host's error pages render (contract 5.1 rule 2): every
 * refusal (unknown, other scope, no access, trashed, blocked, a policy that failed or said no) is the same 404 with no
 * message; may view but not act: 403; store or policy unavailable: 503; limits: 429 / 503; conflicts: 409 (a lock
 * conflict with `X-Conflict-Code`). The content route has its own fixed pages. Stateless.
 */
final readonly class PageExceptionSubscriber implements EventSubscriberInterface
{
    /**
     * {@inheritDoc}
     */
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onException', 32]];
    }

    /**
     * Replaces a kit exception of a kit page.
     */
    public function onException(ExceptionEvent $event): void
    {
        $route = $event->getRequest()->attributes->get('_route');
        if (!is_string($route) || !str_starts_with($route, 'nowo_artifact_kit_') || $route === ArtifactKitRouteLoader::CONTENT) {
            return;
        }
        $failure = $event->getThrowable();
        $http    = match (true) {
            $failure instanceof ArtifactNotFoundException, $failure instanceof InvalidValueException => new HttpException(404, 'Not Found'),
            $failure instanceof ActionForbiddenException                                             => new HttpException(403, 'Forbidden'),
            $failure instanceof StoreUnavailableException                                            => new HttpException(503, 'Service Unavailable', null, ['Retry-After' => '5']),
            $failure instanceof DownloadRefusedException                                             => new HttpException($failure->status(), 'Too Many', null, ['Retry-After' => '5']),
            $failure instanceof ContentRefusedException                                              => new HttpException($failure->status(), 'Refused'),
            $failure instanceof VersionConflictException, $failure instanceof TitleChangedException  => new HttpException(409, 'Conflict'),
            $failure instanceof LockConflictException                                                => new HttpException(409, 'Conflict', null, ['X-Conflict-Code' => $failure->conflictCode]),
            default                                                                                  => null,
        };
        if ($http instanceof HttpException) {
            $event->setThrowable($http);
        }
    }
}
