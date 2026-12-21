<?php

declare(strict_types=1);

namespace App\Harness;

use Nowo\ArtifactKitBundle\Application\ArtifactOperations;
use Nowo\ArtifactKitBundle\Application\ContentGateway;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\WebContext;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Twig\Environment;

use function count;
use function file;
use function htmlspecialchars;
use function is_file;
use function str_starts_with;

use const FILE_IGNORE_NEW_LINES;
use const FILE_SKIP_EMPTY_LINES;

/**
 * Test harness of the e2e suite, **dev only** (config/routes/dev/harness.yaml; never loaded in prod).
 *
 * - `/_harness/frame/{mode}/{scope}/{id}`: a host page that frames the artifact's content route **without** the kit's
 *   second policy: `none` (no `frame-src` at all) or `self` (`frame-src 'self'`); `path` is the control with the kit's
 *   own rule (`frame-src <content path>`). Contract 9.1 test 3: with `none` or `self` the isolation must fail, so the
 *   suite proves that it would see a failure.
 * - `/_harness/landing`: a page of the application that a hostile artifact tries to load; it says whether a signed-in
 *   person arrived with it.
 * - `/_harness/spy`: what the demo access policy found on the content route ({@see \App\Artifact\ContentSpy}).
 */
final readonly class HarnessController
{
    public function __construct(
        private WebContext $web,
        private ArtifactOperations $operations,
        private ContentGateway $gateway,
        private TokenStorageInterface $tokens,
        private Environment $twig,
        private string $spyFile = __DIR__ . '/../../var/content-spy.log',
    ) {
    }

    #[Route('/_harness/frame/{mode}/{scope}/{id}', name: 'harness_frame', requirements: ['mode' => 'none|self|path', 'scope' => '[a-z0-9-]{1,32}', 'id' => '[0-9a-f-]{36}'], methods: ['GET'])]
    public function frame(Request $request, string $mode, string $scope, string $id): Response
    {
        $scopeKey = $this->web->scope($scope);
        $actor    = $this->web->actor($scopeKey);
        $view     = $this->operations->view($actor, $scopeKey, $id);
        $ticket   = $this->gateway->issue($actor, $view->artifact, $view->selected->number) ?? throw new NotFoundHttpException();
        $content  = $request->getSchemeAndHttpHost() . '/artifacts/r/';
        $response = new Response($this->twig->render('harness/frame.html.twig', ['mode' => $mode, 'src' => $content . $ticket, 'title' => $view->artifact->title]));
        $response->headers->set('Cache-Control', 'no-store, private');
        if ($mode === 'self') {
            $response->headers->set('Content-Security-Policy', "frame-src 'self'");
        } elseif ($mode === 'path') {
            $response->headers->set('Content-Security-Policy', 'frame-src ' . $content . "; frame-ancestors 'none'");
        }

        return $response;
    }

    #[Route('/_harness/landing', name: 'harness_landing', methods: ['GET'])]
    public function landing(Request $request): Response
    {
        $user = $this->tokens->getToken()?->getUser();
        $who  = $user instanceof UserInterface ? $user->getUserIdentifier() : 'nobody';

        return new Response(
            '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Harness landing</title></head><body>'
            . '<p id="landing" data-user="' . htmlspecialchars($who) . '" data-cookie="' . ($request->cookies->count() > 0 ? 'yes' : 'no') . '">Application page reached; signed in as ' . htmlspecialchars($who) . '.</p></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store, private'],
        );
    }

    #[Route('/_harness/spy', name: 'harness_spy', methods: ['GET'])]
    public function spy(): JsonResponse
    {
        $lines = is_file($this->spyFile) ? (file($this->spyFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
        $dirty = [];
        foreach ($lines as $line) {
            if (str_starts_with($line, 'dirty')) {
                $dirty[] = $line;
            }
        }

        return new JsonResponse(['calls' => count($lines), 'dirty' => $dirty], 200, ['Cache-Control' => 'no-store, private']);
    }
}
