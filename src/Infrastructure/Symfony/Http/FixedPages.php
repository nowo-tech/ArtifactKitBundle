<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http;

use Nowo\ArtifactKitBundle\Domain\Exception\DownloadRefusedException;
use Nowo\ArtifactKitBundle\NowoArtifactKitBundle;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

use function htmlspecialchars;
use function in_array;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;

/**
 * The fixed pages of the content route (contract 4.1, 4.2, 4.6): always the same 404, "Open this artifact from its
 * page", and the limit pages. Plain HTML without scripts, with the static policy; the language comes from
 * `Accept-Language` (there is no session). Built in PHP, not from a template a host could replace.
 */
final readonly class FixedPages
{
    /** Locales of the pages. */
    public const LOCALES = ['en', 'es', 'ca', 'de', 'eu', 'fr', 'gl', 'it', 'nl', 'pt'];

    /**
     * @param TranslatorInterface|null $translator the translator (English keys when missing)
     */
    public function __construct(private ?TranslatorInterface $translator = null)
    {
    }

    /**
     * The one 404 of the content route: every failure of the ticket or the policy gives these bytes.
     */
    public function notFound(Request $request, string $frameAncestors): Response
    {
        return $this->page($request, 404, 'artifact_kit.content.not_found.title', 'artifact_kit.content.not_found.text', $frameAncestors);
    }

    /**
     * "Open this artifact from its page" (missing or wrong `Sec-Fetch-Dest`). Never a redirect.
     */
    public function openFromPage(Request $request, string $frameAncestors): Response
    {
        return $this->page($request, 400, 'artifact_kit.content.open_from_page.title', 'artifact_kit.content.open_from_page.text', $frameAncestors);
    }

    /**
     * A limit of 4.6: 429 for the person's own, 503 for the shared ones; "Wait a few seconds and press Reload."
     */
    public function limit(Request $request, DownloadRefusedException $refused, string $frameAncestors): Response
    {
        $text = in_array($refused->limit, [DownloadRefusedException::PERSON, DownloadRefusedException::TICKET, DownloadRefusedException::RATE], true)
            ? 'artifact_kit.content.limit.person' : 'artifact_kit.content.limit.many';

        return $this->page($request, $refused->status(), $text, 'artifact_kit.content.limit.reload', $frameAncestors);
    }

    /**
     * The store or the policy cannot answer now (503).
     */
    public function unavailable(Request $request, string $frameAncestors): Response
    {
        return $this->page($request, 503, 'artifact_kit.content.unavailable.title', 'artifact_kit.content.limit.reload', $frameAncestors);
    }

    /**
     * A plain 500 without anything of the request (the guards' answer).
     */
    public static function error(): Response
    {
        return new Response('Internal Server Error', 500, ['Content-Type' => 'text/plain; charset=UTF-8'] + ContentHeaders::base(ContentHeaders::staticPolicy()));
    }

    /**
     * A fixed page.
     */
    private function page(Request $request, int $status, string $title, string $text, string $frameAncestors): Response
    {
        $locale = $request->getPreferredLanguage(self::LOCALES) ?? 'en';
        $title  = $this->t($title, $locale);
        $body   = '<!DOCTYPE html><html lang="' . self::e($locale) . '"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>' . self::e($title)
            . '</title><style>body{font:15px/1.5 system-ui,sans-serif;margin:2rem;color:#1f2937}</style></head><body><h1>' . self::e($title) . '</h1><p>'
            . self::e($this->t($text, $locale)) . '</p></body></html>';

        return new Response($body, $status, ['Content-Type' => 'text/html; charset=UTF-8'] + ContentHeaders::base(ContentHeaders::staticPolicy($frameAncestors)));
    }

    /**
     * A translated text.
     */
    private function t(string $key, string $locale): string
    {
        return $this->translator?->trans($key, [], NowoArtifactKitBundle::TRANSLATION_DOMAIN, $locale) ?? $key;
    }

    /**
     * HTML escaping.
     */
    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
