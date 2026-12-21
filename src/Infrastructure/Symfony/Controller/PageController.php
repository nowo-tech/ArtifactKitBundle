<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller;

use Nowo\ArtifactKitBundle\Application\ArtifactOperations;
use Nowo\ArtifactKitBundle\Application\ContentGateway;
use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface;
use Nowo\ArtifactKitBundle\Domain\Artifact\ArtifactRecord;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPersonDirectoryInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber\PageExceptionSubscriber;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber\PagePolicySubscriber;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentHeaders;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentSender;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Routing\ArtifactKitRouteLoader as R;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Twig\FrameView;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\PageViews;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\WebContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

use function ctype_digit;
use function is_string;
use function max;
use function mb_substr;
use function preg_replace;
use function strlen;
use function strtolower;
use function trim;

/**
 * The reading pages (contract 8): list, trash, administrators' list, viewer (also in its own window) and download.
 * Every refusal is a kit exception that {@see PageExceptionSubscriber}
 * turns into 404 / 403 / 503. The viewer makes a frame and a ticket only when its own request says `document`
 * (contract 4.2). Stateless.
 */
final readonly class PageController
{
    /**
     * Dependencies.
     */
    public function __construct(
        private ArtifactOperations $operations,
        private ContentGateway $gateway,
        private ContentSender $sender,
        private WebContext $web,
        private PageViews $views,
        private ArtifactPersonDirectoryInterface $persons,
        private ArtifactKitSettingsProviderInterface $settings,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private string $prefix,
    ) {
    }

    /**
     * The scope's list.
     */
    public function list(Request $request, string $scope): Response
    {
        $scopeKey = $this->web->scope($scope);
        $actor    = $this->web->actor($scopeKey);
        $page     = $this->operations->list($actor, $scopeKey, self::page($request));

        return $this->render('list.html.twig', ['page' => $this->views->list($page, $scope)]);
    }

    /**
     * The scope's trash.
     */
    public function trash(Request $request, string $scope): Response
    {
        $scopeKey = $this->web->scope($scope);
        $actor    = $this->web->actor($scopeKey);
        $page     = $this->operations->trashList($actor, $scopeKey, self::page($request));

        return $this->render('trash.html.twig', ['page' => $this->views->trash($page, $scope, $this->settings->settings()->trashDays)]);
    }

    /**
     * The administrators' list (block / unblock without opening), behind the `security` node.
     */
    public function admin(Request $request): Response
    {
        $actor = $this->web->administrator();
        $page  = $this->operations->adminList($actor, self::page($request));

        return $this->render('admin.html.twig', ['page' => $this->views->admin($page)]);
    }

    /**
     * The viewer page (contract 4.2, 4.4, 8).
     */
    public function view(Request $request, string $scope, string $id): Response
    {
        $scopeKey = $this->web->scope($scope);
        $actor    = $this->web->actor($scopeKey);
        $version  = $request->query->get('version');
        $view     = $this->operations->view($actor, $scopeKey, $id, is_string($version) && ctype_digit($version) && $version !== '0' && strlen($version) < 10 ? (int) $version : null);
        $settings = $this->settings->settings();
        $dest     = $request->headers->get('Sec-Fetch-Dest');
        $mode     = match (true) {
            $dest === 'document'                               => FrameView::MODE_SRC,
            $dest === null && !$settings->requireFetchMetadata => FrameView::MODE_DATA,
            default                                            => FrameView::MODE_NONE,
        };
        $contentBase = $settings->contentBaseUrl ?? $request->getSchemeAndHttpHost();
        $ticket      = $mode === FrameView::MODE_NONE ? null : $this->gateway->issue($actor, $view->artifact, $view->selected->number);
        if ($ticket === null) {
            $mode = FrameView::MODE_NONE;
        }
        $params   = ['scope' => $scope, 'id' => $id] + ($view->isCurrent() ? [] : ['version' => $view->selected->number]);
        $pagePath = $this->urls->generate(R::VIEW, ['scope' => $scope, 'id' => $id]);
        $window   = $request->query->get('window') === '1';
        $frame    = new FrameView(
            $mode,
            $view->artifact->title,
            $view->selected->number,
            $view->selected->createdAt,
            $view->selected->authorKey === null ? null : $this->persons->displayName('person', $view->selected->authorKey),
            $view->selected->byToken(),
            $view->selected->kind,
            $settings->scripts && $view->selected->kind->canRunScripts(),
            $settings->scripts,
            $ticket === null ? null : $contentBase . R::contentPath($this->prefix) . $ticket,
            $pagePath,
            $this->urls->generate(R::VIEW, $params, UrlGeneratorInterface::ABSOLUTE_URL),
            $this->urls->generate(R::VIEW, $params + ['window' => '1']),
            $view->isCurrent(),
        );
        $request->attributes->set(PagePolicySubscriber::ATTRIBUTE, ContentHeaders::pagePolicy($contentBase . R::contentPath($this->prefix)));

        return $this->render($window ? 'window.html.twig' : 'view.html.twig', [
            'frame' => $frame,
            'view'  => $view,
            'page'  => $this->views->viewer($view, $scope),
            'scope' => $scope,
        ]);
    }

    /**
     * Download (contract 4.3 "Name"): `application/octet-stream`, `attachment`, a cleaned name plus the extension of
     * the detected kind, `sandbox`, `nosniff`.
     */
    public function download(Request $request, string $scope, string $id, string $number): Response
    {
        $scopeKey = $this->web->scope($scope);
        $actor    = $this->web->actor($scopeKey);
        $view     = $this->operations->view($actor, $scopeKey, $id, (int) $number);
        $delivery = $this->gateway->download($actor, $scopeKey, $id, (int) $number);

        return $this->sender->response($delivery, ContentHeaders::download(self::fileName($view->artifact) . '.' . $view->selected->kind->extension()), $this->settings->settings()->downloadsSeconds, $request->isMethod('HEAD'));
    }

    /**
     * A file name from the title: lowercase ASCII letters, digits and `-`, at most 80, or `artifact`.
     */
    public static function fileName(ArtifactRecord $artifact): string
    {
        $name = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($artifact->title)), '-');

        return $name === '' ? 'artifact' : trim(mb_substr($name, 0, 80), '-');
    }

    /**
     * The page number of the query.
     */
    private static function page(Request $request): int
    {
        $page = $request->query->get('page');

        return is_string($page) && ctype_digit($page) && strlen($page) < 7 ? max(1, (int) $page) : 1;
    }

    /**
     * A kit template.
     *
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context): Response
    {
        return new Response($this->twig->render('@NowoArtifactKitBundle/' . $template, $context));
    }
}
