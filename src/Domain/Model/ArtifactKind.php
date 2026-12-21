<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Model;

/**
 * The kind of an artifact's bytes, decided by the server from the bytes (contract 3.2, rule 2).
 */
enum ArtifactKind: string
{
    case Html     = 'html';
    case Svg      = 'svg';
    case Markdown = 'markdown';

    /**
     * File extension of a download (contract 4.3, "Name").
     */
    public function extension(): string
    {
        return match ($this) {
            self::Html     => 'html',
            self::Svg      => 'svg',
            self::Markdown => 'md',
        };
    }

    /**
     * Whether a page of this kind may run its own scripts (only HTML, and only when the host turned `scripts` on).
     */
    public function canRunScripts(): bool
    {
        return $this === self::Html;
    }
}
