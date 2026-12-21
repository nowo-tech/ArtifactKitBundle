<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Twig;

use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Web\UiNames;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

use function hash;
use function htmlspecialchars;
use function mb_substr;
use function preg_replace;
use function str_starts_with;
use function strtr;
use function substr;
use function trim;

use const DATE_ATOM;
use const ENT_QUOTES;
use const ENT_SUBSTITUTE;

/**
 * `nowo_artifact_kit_frame(frame)`: the bar, the fixed warning and the frame (contract 4.4, 6.1, 8). Built in PHP and
 * escaped here, **not** from a template a host can replace (REQ-TWIG-001 does not apply to it). The warning cannot be
 * closed; the author's name is at most 80 characters, without line breaks or direction marks, inside `<bdi>`. The
 * frame starts `inert` (the focus guard of `artifact-kit.js` releases it). Stateless.
 */
final class ArtifactFrameExtension extends AbstractExtension
{
    /** Longest name in the warning (contract 6.1). */
    public const NAME_MAX = 80;

    /** How the kit's English warnings begin: also shown in the languages whose translation is not reviewed yet. */
    private const ENGLISH = 'Made by ';

    /**
     * @param TranslatorInterface $translator the translator (domain NowoArtifactKitBundle)
     * @param RequestStack|null $requests the locale of the page
     */
    public function __construct(private readonly TranslatorInterface $translator, private readonly ?RequestStack $requests = null)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function getFunctions(): array
    {
        return [new TwigFunction('nowo_artifact_kit_frame', $this->render(...), ['is_safe' => ['html']])];
    }

    /**
     * The HTML of the frame region.
     */
    public function render(FrameView $frame): string
    {
        $id = 'nowo-ak-' . substr(hash('sha256', $frame->pagePath), 0, 8);
        if ($frame->mode === FrameView::MODE_NONE) {
            return '<section class="nowo-artifact-kit nowo-artifact-kit--cannot" data-nowo-artifact-kit data-mode="none" data-testid="artifact-kit-cannot-show">'
                . $this->cannotShow($frame) . '</section>';
        }
        $sandbox = $frame->scripts ? 'allow-scripts' : '';
        $source  = $frame->mode === FrameView::MODE_SRC
            ? ' src="' . self::e((string) $frame->contentUrl) . '"'
            : ' data-nowo-artifact-kit-src="' . self::e((string) $frame->contentUrl) . '"';
        $frameTitle = $this->t('artifact_kit.frame.title', ['%title%' => $frame->title, '%version%' => (string) $frame->version]);
        $meta       = $this->t('artifact_kit.bar.version', ['%version%' => (string) $frame->version]) . ' · <time datetime="' . self::e($frame->publishedAt->format(DATE_ATOM)) . '">'
            . self::e($frame->publishedAt->format('Y-m-d H:i')) . '</time>';
        if ($frame->throughToken) {
            $meta .= ' · ' . self::e($this->t('artifact_kit.bar.through_token'));
        }
        if (!$frame->current) {
            $meta .= ' · ' . self::e($this->t('artifact_kit.bar.old_version'));
        }

        $warning = $this->warning($frame);
        $lang    = str_starts_with($warning, self::ENGLISH) ? ' lang="en"' : '';

        return '<section class="nowo-artifact-kit" data-nowo-artifact-kit data-mode="' . self::e($frame->mode) . '" data-page-path="' . self::e($frame->pagePath) . '" data-testid="artifact-kit-frame-region">'
            . '<a class="nowo-artifact-kit__skip" href="#' . $id . '-after">' . self::e($this->t('artifact_kit.frame.skip')) . '</a>'
            . '<div class="nowo-artifact-kit__bar" id="' . $id . '-bar" tabindex="-1" data-nowo-artifact-kit-bar data-testid="artifact-kit-bar">'
            . '<p class="nowo-artifact-kit__title"><strong>' . self::e($frame->title) . '</strong> · ' . $meta . '</p>'
            . '<p class="nowo-artifact-kit__warning" role="note"' . $lang . ' data-testid="artifact-kit-warning">' . $warning . '</p>'
            . '<p class="nowo-artifact-kit__fields" hidden data-nowo-artifact-kit-fields data-testid="artifact-kit-fields">' . self::e($this->t('artifact_kit.frame.fields'))
            . ' <a href="' . self::e($frame->windowUrl) . '" target="_blank" rel="noopener noreferrer" data-turbo="false">' . self::e($this->t('artifact_kit.frame.own_window')) . '</a></p>'
            . '<button type="button" class="nowo-artifact-kit__enter" data-nowo-artifact-kit-enter data-testid="artifact-kit-enter">' . self::e($this->t('artifact_kit.frame.enter')) . '</button>'
            . '</div>'
            . '<div class="nowo-artifact-kit__box" data-nowo-artifact-kit-box>'
            . '<iframe class="nowo-artifact-kit__frame" sandbox="' . $sandbox . '" allow="" referrerpolicy="no-referrer" title="' . self::e($frameTitle) . '"' . $source . ' inert data-testid="artifact-kit-iframe"></iframe>'
            . '</div>'
            . ($frame->mode === FrameView::MODE_DATA ? '<noscript>' . $this->cannotShow($frame) . '</noscript>' : '')
            . '<a class="nowo-artifact-kit__back" href="#' . $id . '-bar" id="' . $id . '-after">' . self::e($this->t('artifact_kit.frame.back')) . '</a>'
            . '<p class="nowo-artifact-kit__reload">' . self::e($this->t('artifact_kit.frame.not_loading')) . ' <a href="' . self::e($frame->pageUrl) . '" data-turbo="false">' . self::e($this->t('artifact_kit.frame.reload')) . '</a> · '
            . '<a href="' . self::e($frame->pageUrl) . '" target="_blank" rel="noopener noreferrer" data-turbo="false">' . self::e($this->t('artifact_kit.frame.open_browser')) . '</a></p>'
            . '</section>';
    }

    /**
     * A display name made safe for the warning: at most 80 characters, no line breaks, controls or direction marks.
     */
    public static function cleanName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }
        $clean = trim((string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{061C}]+/u', ' ', $name));

        return $clean === '' ? null : mb_substr($clean, 0, self::NAME_MAX);
    }

    /**
     * The fixed warning of the kind (contract 6.1).
     */
    private function warning(FrameView $frame): string
    {
        $key = match (true) {
            $frame->scripts                                                => 'artifact_kit.warning.scripts',
            $frame->kind === ArtifactKind::Html && !$frame->scriptsSetting => 'artifact_kit.warning.scripts_off',
            default                                                        => 'artifact_kit.warning.static',
        };
        $name = self::cleanName($frame->authorName) ?? $this->t('artifact_kit.person.unknown');
        // The name is escaped and isolated; the rest of the text is escaped as a whole around it.
        $text = self::e($this->t($key, ['%name%' => "\u{E000}"]));

        return strtr($text, ["\u{E000}" => '<bdi>' . self::e($name) . '</bdi>']);
    }

    /**
     * "This window cannot show the page safely. Open it in your browser:" with the address, and the service-worker
     * hint the script reveals.
     */
    private function cannotShow(FrameView $frame): string
    {
        return '<p>' . self::e($this->t('artifact_kit.frame.cannot_show')) . ' <a href="' . self::e($frame->pageUrl) . '" target="_blank" rel="noopener noreferrer" data-turbo="false">' . self::e($frame->pageUrl) . '</a></p>'
            . '<p hidden data-nowo-artifact-kit-sw data-testid="artifact-kit-service-worker">' . self::e($this->t('artifact_kit.frame.service_worker')) . '</p>';
    }

    /**
     * A translated text.
     *
     * @param array<string, string> $params
     */
    private function t(string $key, array $params = []): string
    {
        $locale = $this->requests?->getCurrentRequest()?->getLocale();

        return $this->translator->trans($key, $params, UiNames::TRANSLATION_DOMAIN, $locale);
    }

    /**
     * HTML escaping.
     */
    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
