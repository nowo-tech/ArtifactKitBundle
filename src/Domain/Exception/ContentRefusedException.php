<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Exception;

use RuntimeException;

/**
 * Publishing refused the bytes (contract 3.2): too large (413), a kind the kit does not take (415), or invalid input
 * (422). The reason is a fixed code that the pages translate.
 */
final class ContentRefusedException extends RuntimeException implements ArtifactKitException
{
    /** Larger than `max_bytes`. */
    public const TOO_LARGE = 'too_large';

    /** The scope's plan has no room for it (limits port). */
    public const QUOTA = 'quota_exceeded';

    /** Empty file. */
    public const EMPTY = 'empty';

    /** Not valid UTF-8. */
    public const NOT_UTF8 = 'not_utf8';

    /** Binary data. */
    public const BINARY = 'binary';

    /** Component source (React, Vue, JSX, a module). */
    public const COMPONENT = 'component';

    /** Markdown without a renderer. */
    public const MARKDOWN_OFF = 'markdown_off';

    /** SVG that is not well-formed XML. */
    public const SVG_MALFORMED = 'svg_malformed';

    /** SVG with a DOCTYPE or an entity. */
    public const SVG_DOCTYPE = 'svg_doctype';

    /** SVG declaring an encoding other than UTF-8. */
    public const SVG_ENCODING = 'svg_encoding';

    /** SVG with a `link` or `meta` element (any namespace). */
    public const SVG_LINK = 'svg_link';

    /** Title empty, too long or with control characters. */
    public const TITLE = 'title';

    /**
     * @param string $reason one of the constants
     */
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    /**
     * The HTTP status of the reason.
     */
    public function status(): int
    {
        return match ($this->reason) {
            self::TOO_LARGE          => 413,
            self::QUOTA              => 429,
            self::TITLE, self::EMPTY => 422,
            default                  => 415,
        };
    }
}
