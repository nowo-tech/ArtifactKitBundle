<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Unit;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Twig\ArtifactFrameExtension;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Twig\FrameView;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

use function dirname;

/**
 * The warning is a security text (contract 6.1): English in the languages nobody reviewed yet (OP-9), and marked so.
 */
final class WarningTextTest extends TestCase
{
    private const KEYS = ['artifact_kit.warning.scripts', 'artifact_kit.warning.scripts_off', 'artifact_kit.warning.static'];

    /**
     * @return iterable<string, array{0: string, 1: bool}> the locale, and whether its warning is the English one
     */
    public static function locales(): iterable
    {
        foreach (['en', 'de', 'fr', 'it', 'pt', 'nl', 'ca', 'eu', 'gl'] as $locale) {
            yield $locale => [$locale, true];
        }
        yield 'es' => ['es', false];
    }

    #[Test]
    #[DataProvider('locales')]
    public function theWarningIsEnglishUntilItsTranslationIsReviewed(string $locale, bool $english): void
    {
        $domain     = 'NowoArtifactKitBundle';
        $translator = new Translator($locale);
        $translator->addLoader('yaml', new YamlFileLoader());
        foreach (['en', $locale] as $loaded) {
            $translator->addResource('yaml', dirname(__DIR__, 2) . '/src/Resources/translations/' . $domain . '.' . $loaded . '.yaml', $loaded, $domain);
        }
        foreach (self::KEYS as $key) {
            self::assertTrue($translator->getCatalogue($locale)->defines($key, $domain), $key);
            self::assertSame($english, $translator->trans($key, [], $domain, 'en') === $translator->trans($key, [], $domain, $locale), $key);
        }
        $extension = new ArtifactFrameExtension($translator);
        foreach ([[true, true], [false, false], [false, true]] as [$scripts, $setting]) {
            $frame = new FrameView(FrameView::MODE_SRC, 'T', 1, new DateTimeImmutable('2026-12-21'), 'Ana', false, ArtifactKind::Html, $scripts, $setting, '/r/x', '/p', '/p', '/p?window=1');
            self::assertSame($english ? 1 : 0, preg_match('/<p class="nowo-artifact-kit__warning" role="note" lang="en"/', $extension->render($frame)));
        }
    }
}
