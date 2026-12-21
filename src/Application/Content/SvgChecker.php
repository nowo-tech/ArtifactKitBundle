<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application\Content;

use Nowo\ArtifactKitBundle\Domain\Exception\ContentRefusedException;
use XMLReader;

use function libxml_clear_errors;
use function libxml_get_errors;
use function libxml_use_internal_errors;
use function preg_match;
use function strtolower;

use const LIBXML_NONET;

/**
 * SVG rules (contract 3.2, rule 3): well-formed XML; no `DOCTYPE`, no entity, no `encoding` other than UTF-8, no
 * `link` or `meta` element in any namespace (in WebKit a `link` inside an SVG looked up its author's server). The
 * parser loads nothing: no network, no DTD, no entity substitution. The libxml error mode is restored afterwards
 * (worker mode). Stateless.
 */
final readonly class SvgChecker
{
    /**
     * Refuses `$bytes` (already valid UTF-8) when it breaks a rule.
     *
     * @throws ContentRefusedException
     */
    public function check(string $bytes): void
    {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $bytes) === 1) {
            throw new ContentRefusedException(ContentRefusedException::SVG_DOCTYPE);
        }
        if (preg_match('/^(?:\xEF\xBB\xBF)?\s*<\?xml\b[^>]*?\bencoding\s*=\s*["\']([^"\']*)["\']/', $bytes, $match) === 1 && strtolower($match[1]) !== 'utf-8') {
            throw new ContentRefusedException(ContentRefusedException::SVG_ENCODING);
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $this->walk($bytes);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Reads every node.
     *
     * @throws ContentRefusedException
     */
    private function walk(string $bytes): void
    {
        $reader = XMLReader::XML($bytes, 'UTF-8', LIBXML_NONET);
        if (!$reader instanceof XMLReader) {
            throw new ContentRefusedException(ContentRefusedException::SVG_MALFORMED);
        }
        $root = true;
        try {
            while (true) {
                $read = @$reader->read();
                if (!$read) {
                    break;
                }
                $type = $reader->nodeType;
                if ($type === XMLReader::DOC_TYPE || $type === XMLReader::ENTITY_REF || $type === XMLReader::ENTITY) {
                    throw new ContentRefusedException(ContentRefusedException::SVG_DOCTYPE);
                }
                if ($type !== XMLReader::ELEMENT) {
                    continue;
                }
                $name = strtolower($reader->localName);
                if ($root && $name !== 'svg') {
                    throw new ContentRefusedException(ContentRefusedException::SVG_MALFORMED);
                }
                $root = false;
                if ($name === 'link' || $name === 'meta') {
                    throw new ContentRefusedException(ContentRefusedException::SVG_LINK);
                }
            }
            if ($root || libxml_get_errors() !== []) {
                throw new ContentRefusedException(ContentRefusedException::SVG_MALFORMED);
            }
        } finally {
            $reader->close();
        }
    }
}
