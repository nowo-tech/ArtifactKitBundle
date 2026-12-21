<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller;

use Nowo\ArtifactKitBundle\Application\Access\AccessGuard;
use Nowo\ArtifactKitBundle\Application\ArtifactOperations;
use Nowo\ArtifactKitBundle\Application\Settings\ArtifactKitSettingsProviderInterface;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentSource;
use Nowo\ArtifactKitBundle\Domain\Exception\ActionForbiddenException;
use Nowo\ArtifactKitBundle\Domain\Exception\ContentRefusedException;
use Nowo\ArtifactKitBundle\Domain\Exception\InvalidValueException;
use Nowo\ArtifactKitBundle\Domain\Exception\LockConflictException;
use Nowo\ArtifactKitBundle\Domain\Exception\TitleChangedException;
use Nowo\ArtifactKitBundle\Domain\Exception\VersionConflictException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactAction;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Form\PublishType;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Form\RenameType;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Routing\ArtifactKitRouteLoader as R;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\WebContext;
use Nowo\ArtifactKitBundle\NowoArtifactKitBundle;
use Nowo\UiKitBundle\View\FormPage;
use Nowo\UiKitBundle\View\Label;
use Nowo\UiKitBundle\View\PageHeader;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

use function is_array;
use function is_string;

/**
 * Publish (new artifact, new version) and rename (contract 3.2, 3.3, 8). The forms work without JavaScript; with it,
 * the kit's script sends the same form by `fetch` (header `X-Nowo-Artifact-Kit: fetch`) and keeps the chosen file on a
 * version conflict, offering "open the new version", "publish over it" and "save as a new artifact". A
 * `version_conflict` never carries `X-Conflict-Code`; a lock conflict answers 409 with it (REQ-RUNTIME-003). Stateless.
 */
final readonly class FormController
{
    /** Header of the script's requests. */
    public const FETCH_HEADER = 'X-Nowo-Artifact-Kit';

    /** Translation domain. */
    private const D = NowoArtifactKitBundle::TRANSLATION_DOMAIN;

    /**
     * Dependencies.
     */
    public function __construct(
        private ArtifactOperations $operations,
        private AccessGuard $access,
        private WebContext $web,
        private ArtifactKitSettingsProviderInterface $settings,
        private FormFactoryInterface $forms,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Publish a new artifact in the scope.
     */
    public function publishNew(Request $request, string $scope): Response
    {
        $scopeKey = $this->web->scope($scope);
        $actor    = $this->web->actor($scopeKey);
        $this->access->requireScope($actor, ArtifactAction::Publish, $scopeKey);
        $form = $this->forms->create(PublishType::class, null, ['with_title' => true, 'max_bytes' => $this->settings->settings()->maxBytes]);
        $form->handleRequest($request);
        $status = 200;
        if ($form->isSubmitted() && $form->isValid()) {
            $data = self::data($form);
            try {
                $result = $this->operations->publishNew($actor, $scopeKey, self::text($data, 'title'), self::source($data['file'] ?? null));

                return $this->done($request, $this->urls->generate(R::VIEW, ['scope' => $scope, 'id' => $result->artifactId]));
            } catch (ContentRefusedException $refused) {
                [$status, $response] = $this->refused($request, $form, $refused);
                if ($response !== null) {
                    return $response;
                }
            } catch (LockConflictException $conflict) {
                $form->addError(new FormError($this->t('artifact_kit.form.lock_conflict')));
                $status = 409;
                $headers = ['X-Conflict-Code' => $conflict->conflictCode];
            }
        } elseif ($form->isSubmitted()) {
            $status = 422;
        }

        return $this->page($form, new PageHeader(new Label('artifact_kit.publish.new_title', self::D), new Label('artifact_kit.publish.intro', self::D)), $this->urls->generate(R::LIST, ['scope' => $scope]), $status, $headers ?? [], null);
    }

    /**
     * Publish a new version over a base version (contract 3.3).
     */
    public function publishVersion(Request $request, string $scope, string $id): Response
    {
        $scopeKey = $this->web->scope($scope);
        $actor    = $this->web->actor($scopeKey);
        $view     = $this->operations->view($actor, $scopeKey, $id);
        if (!($view->may['edit'] ?? false)) {
            throw new ActionForbiddenException();
        }
        $form = $this->forms->create(PublishType::class, ['base' => (string) $view->artifact->currentVersion], ['with_base' => true, 'max_bytes' => $this->settings->settings()->maxBytes]);
        $form->handleRequest($request);
        $status   = 200;
        $conflict = null;
        $viewUrl  = $this->urls->generate(R::VIEW, ['scope' => $scope, 'id' => $id]);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = self::data($form);
            try {
                $this->operations->publishVersion($actor, $scopeKey, $id, (int) self::text($data, 'base'), self::source($data['file'] ?? null));

                return $this->done($request, $viewUrl);
            } catch (VersionConflictException $stale) {
                $conflict = [
                    'current' => $stale->currentVersion,
                    'open'    => $this->urls->generate(R::VIEW, ['scope' => $scope, 'id' => $id, 'version' => $stale->currentVersion]),
                    'new'     => $this->urls->generate(R::PUBLISH_NEW, ['scope' => $scope]),
                    'title'   => $view->artifact->title,
                ];
                if ($request->headers->get(self::FETCH_HEADER) === 'fetch') {
                    return new JsonResponse(['error' => 'version_conflict', 'currentVersion' => $stale->currentVersion, 'open' => $conflict['open'], 'new' => $conflict['new'], 'title' => $view->artifact->title], 409);
                }
                // Without JavaScript the file must be chosen again: the form now offers to publish over the new version.
                $form = $this->forms->create(PublishType::class, ['base' => (string) $stale->currentVersion], ['with_base' => true, 'max_bytes' => $this->settings->settings()->maxBytes]);
                $status = 409;
            } catch (ContentRefusedException $refused) {
                [$status, $response] = $this->refused($request, $form, $refused);
                if ($response !== null) {
                    return $response;
                }
            } catch (LockConflictException $lock) {
                $form->addError(new FormError($this->t('artifact_kit.form.lock_conflict')));
                $status  = 409;
                $headers = ['X-Conflict-Code' => $lock->conflictCode];
            }
        } elseif ($form->isSubmitted()) {
            $status = 422;
        }

        return $this->page($form, new PageHeader(new Label('artifact_kit.publish.version_title', self::D, ['%title%' => $view->artifact->title]), new Label('artifact_kit.publish.intro', self::D)), $viewUrl, $status, $headers ?? [], $conflict);
    }

    /**
     * Rename (contract 3.3: the title that was read must still be the title).
     */
    public function rename(Request $request, string $scope, string $id): Response
    {
        $scopeKey = $this->web->scope($scope);
        $actor    = $this->web->actor($scopeKey);
        $view     = $this->operations->view($actor, $scopeKey, $id);
        if (!($view->may['edit'] ?? false)) {
            throw new ActionForbiddenException();
        }
        $form = $this->forms->create(RenameType::class, ['title' => $view->artifact->title, 'read_title' => $view->artifact->title]);
        $form->handleRequest($request);
        $status  = 200;
        $viewUrl = $this->urls->generate(R::VIEW, ['scope' => $scope, 'id' => $id]);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = self::data($form);
            try {
                $this->operations->rename($actor, $scopeKey, $id, self::text($data, 'read_title'), self::text($data, 'title'));

                return new RedirectResponse($viewUrl, 303);
            } catch (TitleChangedException) {
                $form->addError(new FormError($this->t('artifact_kit.form.title_changed')));
                $status = 409;
            } catch (InvalidValueException|ContentRefusedException) {
                $form->get('title')->addError(new FormError($this->t('artifact_kit.refused.title')));
                $status = 422;
            } catch (LockConflictException $lock) {
                $form->addError(new FormError($this->t('artifact_kit.form.lock_conflict')));
                $status  = 409;
                $headers = ['X-Conflict-Code' => $lock->conflictCode];
            }
        } elseif ($form->isSubmitted()) {
            $status = 422;
        }

        return new Response($this->twig->render('@NowoArtifactKitBundle/rename.html.twig', [
            'page' => new FormPage(new PageHeader(new Label('artifact_kit.rename.title', self::D)), $form->createView(), new Label('artifact_kit.rename.submit', self::D), $viewUrl, new Label('artifact_kit.form.cancel', self::D), bundle: NowoArtifactKitBundle::TWIG_NAMESPACE),
        ]), $status, $headers ?? []);
    }

    /**
     * A refused content: the reason on the file field, the status of the reason (413 / 415 / 422 / 429).
     *
     * @template T
     *
     * @param FormInterface<T> $form
     *
     * @return array{0: int, 1: ?Response}
     */
    private function refused(Request $request, FormInterface $form, ContentRefusedException $refused): array
    {
        if ($request->headers->get(self::FETCH_HEADER) === 'fetch') {
            return [$refused->status(), new JsonResponse(['error' => $refused->reason, 'message' => $this->t('artifact_kit.refused.' . $refused->reason)], $refused->status())];
        }
        $form->get('file')->addError(new FormError($this->t('artifact_kit.refused.' . $refused->reason)));

        return [$refused->status(), null];
    }

    /**
     * After a publish: 303 to the page, or JSON for the script.
     */
    private function done(Request $request, string $location): Response
    {
        return $request->headers->get(self::FETCH_HEADER) === 'fetch' ? new JsonResponse(['location' => $location]) : new RedirectResponse($location, 303);
    }

    /**
     * The publish page.
     *
     * @template T
     *
     * @param FormInterface<T> $form
     * @param array<string, string> $headers
     * @param array{current: int, open: string, new: string, title: string}|null $conflict
     */
    private function page(FormInterface $form, PageHeader $header, string $cancel, int $status, array $headers, ?array $conflict): Response
    {
        return new Response($this->twig->render('@NowoArtifactKitBundle/publish.html.twig', [
            'page'      => new FormPage($header, $form->createView(), new Label('artifact_kit.publish.submit', self::D), $cancel, new Label('artifact_kit.form.cancel', self::D), bundle: NowoArtifactKitBundle::TWIG_NAMESPACE),
            'conflict'  => $conflict,
            'max_bytes' => $this->settings->settings()->maxBytes,
        ]), $status, $headers);
    }

    /**
     * The form data.
     *
     * @template T
     *
     * @param FormInterface<T> $form
     *
     * @return array<array-key, mixed>
     */
    private static function data(FormInterface $form): array
    {
        $data = $form->getData();

        return is_array($data) ? $data : [];
    }

    /**
     * A text value of the form data ('' when missing or not text).
     *
     * @param array<array-key, mixed> $data
     */
    private static function text(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : '';
    }

    /**
     * The uploaded file as a content source.
     *
     * @throws ContentRefusedException
     */
    private static function source(mixed $file): ArtifactContentSource
    {
        if (!$file instanceof UploadedFile || !$file->isValid() || !is_string($path = $file->getRealPath())) {
            throw new ContentRefusedException(ContentRefusedException::EMPTY);
        }

        return new ArtifactContentSource($path, (int) $file->getSize());
    }

    /**
     * A translated text.
     */
    private function t(string $key): string
    {
        return $this->translator->trans($key, [], self::D);
    }
}
