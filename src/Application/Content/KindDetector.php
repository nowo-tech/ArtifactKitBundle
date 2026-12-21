<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application\Content;

use Nowo\ArtifactKitBundle\Domain\Exception\ContentRefusedException;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;

use function in_array;
use function ltrim;
use function mb_check_encoding;
use function preg_match;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;

use const PREG_OFFSET_CAPTURE;

/**
 * Decides the kind from the bytes (contract 3.2, rules 1 to 3). There is no HTML parser: only the start of the text is
 * read. `<svg>` as root element: SVG (then {@see SvgChecker}). An HTML doctype or a known HTML element first: HTML.
 * Component source and binary data: refused. Other text: Markdown. The bytes are never changed. Stateless.
 */
final readonly class KindDetector
{
    /** Elements that make a text HTML when they come first. `template` is not one: a Vue single-file component starts with it. */
    private const HTML_ELEMENTS = [
        'html', 'head', 'body', 'title', 'meta', 'link', 'style', 'script', 'base', 'main', 'header', 'footer', 'nav',
        'section', 'article', 'aside', 'div', 'span', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'dl',
        'table', 'figure', 'canvas', 'form', 'img', 'a', 'pre', 'blockquote', 'details', 'dialog', 'button', 'noscript',
    ];

    /**
     * @param SvgChecker $svg the SVG rules (rule 3)
     */
    public function __construct(private SvgChecker $svg = new SvgChecker())
    {
    }

    /**
     * The kind of `$bytes`, or a refusal.
     *
     * @param bool $markdownAllowed whether a Markdown renderer exists
     *
     * @throws ContentRefusedException
     */
    public function detect(string $bytes, bool $markdownAllowed): ArtifactKind
    {
        if ($bytes === '') {
            throw new ContentRefusedException(ContentRefusedException::EMPTY);
        }
        if (!mb_check_encoding($bytes, 'UTF-8')) {
            throw new ContentRefusedException(ContentRefusedException::NOT_UTF8);
        }
        // NUL and the C0 controls other than tab, line feed, form feed and carriage return: binary data.
        if (preg_match('/[\x00-\x08\x0B\x0E-\x1F\x7F]/', $bytes) === 1) {
            throw new ContentRefusedException(ContentRefusedException::BINARY);
        }
        $head = self::skipPrologue($bytes);
        if (preg_match('/^<!doctype\s+svg\b/i', $head) === 1 || preg_match('/^<svg[\s>\/]/', $head) === 1) {
            $this->svg->check($bytes);

            return ArtifactKind::Svg;
        }
        if (preg_match('/^<!doctype\s+html\b/i', $head) === 1) {
            return ArtifactKind::Html;
        }
        if (self::looksLikeComponent($bytes)) {
            throw new ContentRefusedException(ContentRefusedException::COMPONENT);
        }
        if (preg_match('/^<([a-zA-Z][a-zA-Z0-9]*)[\s>\/]/', $head, $match) === 1 && in_array(strtolower($match[1]), self::HTML_ELEMENTS, true)) {
            return ArtifactKind::Html;
        }
        if (!$markdownAllowed) {
            throw new ContentRefusedException(ContentRefusedException::MARKDOWN_OFF);
        }

        return ArtifactKind::Markdown;
    }

    /**
     * The text after a byte-order mark, white space, an XML declaration and comments.
     */
    private static function skipPrologue(string $bytes): string
    {
        $text = str_starts_with($bytes, "\xEF\xBB\xBF") ? substr($bytes, 3) : $bytes;
        // Bounded: at most 64 leading declarations or comments are skipped.
        for ($i = 0; $i < 64; ++$i) {
            if (preg_match('/^\s*(?:<\?xml\b.*?\?>|<!--.*?-->)/s', $text, $match) !== 1) {
                break;
            }
            $text = substr($text, strlen($match[0]));
        }

        return ltrim($text);
    }

    /**
     * React, Vue or module source (contract 3.2): imports or exports at the start of a line, a JSX return, a Vue
     * single-file component. Fenced code blocks are left out: notes that only show code are Markdown.
     */
    private static function looksLikeComponent(string $bytes): bool
    {
        $bytes = self::withoutFences($bytes);

        return preg_match('/^\s*(?:import\s+[\w{*][^\n;]*\sfrom\s+[\'"]|import\s+[\'"]|export\s+(?:default|const|function|class|async)\b)/m', $bytes) === 1
            || preg_match('/^\s*<template[\s>]/', self::skipPrologue($bytes)) === 1
            || preg_match('/<script\s+setup\b/i', $bytes) === 1
            || preg_match('/\breturn\s*\(\s*<[A-Za-z]/', $bytes) === 1;
    }

    /**
     * The text without its fenced code blocks (three or more backticks or tildes; an open one ends with the text).
     * Walked fence by fence, so the size of a block does not matter to the expressions.
     */
    private static function withoutFences(string $bytes): string
    {
        $kept   = '';
        $offset = 0;
        while (preg_match('/^ {0,3}(?|(`{3,})[^`\n]*|(~{3,})[^\n]*)$/m', $bytes, $open, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $kept .= substr($bytes, $offset, $open[0][1] - $offset);
            $start  = $open[0][1] + strlen($open[0][0]);
            $closed = preg_match('/^ {0,3}' . $open[1][0] . '[`~]*[ \t]*\r?$/m', $bytes, $close, PREG_OFFSET_CAPTURE, $start) === 1;
            $offset = $closed ? $close[0][1] + strlen($close[0][0]) : strlen($bytes);
        }

        return $kept . substr($bytes, $offset);
    }
}
