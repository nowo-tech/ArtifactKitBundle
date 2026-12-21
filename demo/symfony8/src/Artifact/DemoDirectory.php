<?php

declare(strict_types=1);

namespace App\Artifact;

use Nowo\ArtifactKitBundle\Domain\Port\ArtifactMarkdownRendererInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactPersonDirectoryInterface;

use function htmlspecialchars;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;

/**
 * Names for person keys, and a minimal Markdown renderer for the demo: the text is escaped and shown as is (no raw
 * HTML ever passes, contract 4.3). A real host plugs its own renderer (e.g. CommonMark with `html_input: escape`).
 */
final class DemoDirectory implements ArtifactPersonDirectoryInterface, ArtifactMarkdownRendererInterface
{
    public function displayName(string $subjectKind, string $subjectKey): ?string
    {
        return $subjectKind === 'person' ? (Teams::NAMES[$subjectKey] ?? null) : null;
    }

    public function render(string $markdown): string
    {
        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Markdown</title></head><body><pre style="white-space: pre-wrap; font: 15px/1.5 system-ui, sans-serif">'
            . htmlspecialchars($markdown, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre></body></html>';
    }
}
