<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Routing;

use Nowo\ArtifactKitBundle\Domain\Port\ArtifactScopeResolverInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\ActionController;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\ContentController;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\FormController;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\PageController;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The kit's routes (`resource: . type: nowo_artifact_kit`). Pages under `<prefix>/s/{scope}/…` (behind the host's
 * firewall), the administrators' list under `<prefix>/admin`, and the content route `<prefix>/r/{ticket}` (outside the
 * firewall's session, `GET`/`HEAD` only, contract 4.1). The scope value is the host's own route value
 * ({@see ArtifactScopeResolverInterface}).
 */
final class ArtifactKitRouteLoader extends Loader
{
    /** Loader type. */
    public const TYPE = 'nowo_artifact_kit';

    /** Route names. */
    public const LIST = 'nowo_artifact_kit_list';

    public const TRASH = 'nowo_artifact_kit_trash';

    public const PUBLISH_NEW = 'nowo_artifact_kit_publish_new';

    public const VIEW = 'nowo_artifact_kit_view';

    public const PUBLISH_VERSION = 'nowo_artifact_kit_publish_version';

    public const RENAME = 'nowo_artifact_kit_rename';

    public const RESTORE = 'nowo_artifact_kit_restore';

    public const TRASH_ONE = 'nowo_artifact_kit_trash_one';

    public const UNTRASH = 'nowo_artifact_kit_untrash';

    public const PURGE = 'nowo_artifact_kit_purge';

    public const DOWNLOAD = 'nowo_artifact_kit_download';

    public const ADMIN = 'nowo_artifact_kit_admin';

    public const BLOCK = 'nowo_artifact_kit_block';

    public const UNBLOCK = 'nowo_artifact_kit_unblock';

    public const CONTENT = 'nowo_artifact_kit_content';

    /** Requirements of the path values. */
    public const SCOPE = '[A-Za-z0-9_.:~-]{1,190}';

    public const ID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    public const NUMBER = '[1-9][0-9]{0,8}';

    public const TICKET = '[A-Za-z0-9_-]{16,2048}';

    /**
     * @param string $prefix the configured `route_prefix`
     */
    public function __construct(private readonly string $prefix = '/artifacts', ?string $env = null)
    {
        parent::__construct($env);
    }

    /**
     * {@inheritDoc}
     */
    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();
        $page   = PageController::class . '::';
        $form   = FormController::class . '::';
        $action = ActionController::class . '::';
        $scope  = $this->prefix . '/s/{scope}';
        $one    = $scope . '/a/{id}';
        $req    = ['scope' => self::SCOPE];
        $reqId  = $req + ['id' => self::ID];
        $reqNum = $reqId + ['number' => self::NUMBER];

        $routes->add(self::LIST, self::route($scope, $page . 'list', $req, ['GET']));
        $routes->add(self::TRASH, self::route($scope . '/trash', $page . 'trash', $req, ['GET']));
        $routes->add(self::PUBLISH_NEW, self::route($scope . '/new', $form . 'publishNew', $req, ['GET', 'POST']));
        $routes->add(self::VIEW, self::route($one, $page . 'view', $reqId, ['GET']));
        $routes->add(self::DOWNLOAD, self::route($one . '/v/{number}/download', $page . 'download', $reqNum, ['GET']));
        $routes->add(self::PUBLISH_VERSION, self::route($one . '/publish', $form . 'publishVersion', $reqId, ['GET', 'POST']));
        $routes->add(self::RENAME, self::route($one . '/rename', $form . 'rename', $reqId, ['GET', 'POST']));
        $routes->add(self::RESTORE, self::route($one . '/v/{number}/restore', $action . 'restore', $reqNum, ['POST']));
        $routes->add(self::TRASH_ONE, self::route($one . '/trash', $action . 'trash', $reqId, ['POST']));
        $routes->add(self::UNTRASH, self::route($one . '/untrash', $action . 'untrash', $reqId, ['POST']));
        $routes->add(self::PURGE, self::route($one . '/purge', $action . 'purge', $reqId, ['POST']));
        $routes->add(self::ADMIN, self::route($this->prefix . '/admin', $page . 'admin', [], ['GET']));
        $routes->add(self::BLOCK, self::route($this->prefix . '/admin/{id}/block', $action . 'block', ['id' => self::ID], ['POST']));
        $routes->add(self::UNBLOCK, self::route($this->prefix . '/admin/{id}/unblock', $action . 'unblock', ['id' => self::ID], ['POST']));
        $routes->add(self::CONTENT, self::route($this->prefix . '/r/{ticket}', ContentController::class, ['ticket' => self::TICKET], ['GET', 'HEAD']));

        return $routes;
    }

    /**
     * {@inheritDoc}
     */
    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === self::TYPE;
    }

    /**
     * The content path prefix of a route prefix (`/artifacts/r/`).
     */
    public static function contentPath(string $prefix): string
    {
        return $prefix . '/r/';
    }

    /**
     * A route.
     *
     * @param array<string, string> $requirements
     * @param list<string> $methods
     */
    private static function route(string $path, string $controller, array $requirements, array $methods): Route
    {
        return new Route($path, ['_controller' => $controller], $requirements, ['utf8' => false], '', [], $methods);
    }
}
