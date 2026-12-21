<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Unit;

use Nowo\ArtifactKitBundle\Application\Content\KindDetector;
use Nowo\ArtifactKitBundle\Application\Content\SvgChecker;
use Nowo\ArtifactKitBundle\Domain\Exception\ContentRefusedException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Contract 3.2: which bytes are which kind, and which are refused.
 */
final class ContentRulesTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: ArtifactKind}>
     */
    public static function kinds(): iterable
    {
        yield 'doctype html' => ['<!DOCTYPE html><p>x</p>', ArtifactKind::Html];
        yield 'bom, xml and comments before html' => ["\xEF\xBB\xBF<?xml version=\"1.0\"?><!-- a --><!-- b --><div>x</div>", ArtifactKind::Html];
        yield 'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><g/></svg>', ArtifactKind::Svg];
        yield 'svg with utf-8 declaration' => ["<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<svg><rect/></svg>", ArtifactKind::Svg];
        yield 'markdown' => ["# Title\n\n* one", ArtifactKind::Markdown];
        yield 'unknown element is markdown' => ['<widget>x</widget>', ArtifactKind::Markdown];
    }

    #[Test]
    #[DataProvider('kinds')]
    public function detectsTheKind(string $bytes, ArtifactKind $kind): void
    {
        self::assertSame($kind, (new KindDetector())->detect($bytes, true));
    }

    #[Test]
    public function notesThatOnlyShowCodeAreMarkdown(): void
    {
        foreach ([
            "# Notes\n\n```tsx\nimport React from 'react';\nexport default function A() {\n  return (<div/>);\n}\n```\n\nDone.",
            "# Notes\r\n~~~~ vue\r\n<script setup>let a</script>\r\n~~~~\r\nDone.",
            "Text\n  ```\nimport 'x';\n",
            "````\n```\nimport 'x';\n```\nexport const a = 1;\n````",
            '```',
        ] as $text) {
            self::assertSame(ArtifactKind::Markdown, (new KindDetector())->detect($text, true), $text);
        }
        // Large text stays within the limits of the expression.
        self::assertSame(ArtifactKind::Markdown, (new KindDetector())->detect("```\n" . str_repeat("import 'x';\n", 400_000) . '```', true));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: bool}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => ['', ContentRefusedException::EMPTY];
        yield 'not utf-8' => ["<p>\xff</p>", ContentRefusedException::NOT_UTF8];
        yield 'binary' => ["<p>\x01</p>", ContentRefusedException::BINARY];
        yield 'es module' => ["import React from 'react';\nexport default function A() {}", ContentRefusedException::COMPONENT];
        yield 'vue template' => ['<template><div/></template>', ContentRefusedException::COMPONENT];
        yield 'script setup' => ["<p>x</p>\n<script setup>const a = 1</script>", ContentRefusedException::COMPONENT];
        yield 'jsx return' => ["function A() {\n  return (<div/>);\n}", ContentRefusedException::COMPONENT];
        yield 'module after a closed fence' => ["# A\n```js\nlet a\n```\nexport default function A() {}", ContentRefusedException::COMPONENT];
        yield 'a fence is closed by its own sign only' => ["~~~\nx\n```\n~~~\nimport 'a';", ContentRefusedException::COMPONENT];
        yield 'three backticks in a line are no fence' => ["``` a ``` b\nimport 'a';", ContentRefusedException::COMPONENT];
        yield 'markdown off' => ['plain text', ContentRefusedException::MARKDOWN_OFF, false];
        yield 'svg doctype' => ['<svg><!DOCTYPE x></svg>', ContentRefusedException::SVG_DOCTYPE];
        yield 'svg entity' => ['<svg><!ENTITY x "y"></svg>', ContentRefusedException::SVG_DOCTYPE];
        yield 'svg other encoding' => ['<?xml version="1.0" encoding="ISO-8859-1"?><svg/>', ContentRefusedException::SVG_ENCODING];
        yield 'svg link' => ['<svg xmlns="http://www.w3.org/2000/svg"><link href="x"/></svg>', ContentRefusedException::SVG_LINK];
        yield 'svg meta' => ['<svg><foreignObject><meta http-equiv="refresh"/></foreignObject></svg>', ContentRefusedException::SVG_LINK];
        yield 'svg broken' => ['<svg><g></svg>', ContentRefusedException::SVG_MALFORMED];
    }

    #[Test]
    #[DataProvider('refused')]
    public function refusesWithTheReason(string $bytes, string $reason, bool $markdown = true): void
    {
        try {
            (new KindDetector())->detect($bytes, $markdown);
            self::fail('refused expected');
        } catch (ContentRefusedException $refused) {
            self::assertSame($reason, $refused->reason);
        }
    }

    #[Test]
    public function theSvgCheckerAloneRefusesOtherRootsAndNoElement(): void
    {
        foreach (['<html/>' => ContentRefusedException::SVG_MALFORMED, '<?xml version="1.0"?>' => ContentRefusedException::SVG_MALFORMED] as $bytes => $reason) {
            try {
                (new SvgChecker())->check($bytes);
                self::fail('refused expected');
            } catch (ContentRefusedException $refused) {
                self::assertSame($reason, $refused->reason);
            }
        }
    }

    #[Test]
    public function statusesAndExtensions(): void
    {
        $statuses = [];
        foreach ([ContentRefusedException::TOO_LARGE, ContentRefusedException::QUOTA, ContentRefusedException::TITLE, ContentRefusedException::EMPTY, ContentRefusedException::BINARY] as $reason) {
            $statuses[] = (new ContentRefusedException($reason))->status();
        }
        self::assertSame([413, 429, 422, 422, 415], $statuses);
        self::assertSame(['html', 'svg', 'md'], [ArtifactKind::Html->extension(), ArtifactKind::Svg->extension(), ArtifactKind::Markdown->extension()]);
        self::assertSame([true, false, false], [ArtifactKind::Html->canRunScripts(), ArtifactKind::Svg->canRunScripts(), ArtifactKind::Markdown->canRunScripts()]);
    }
}
