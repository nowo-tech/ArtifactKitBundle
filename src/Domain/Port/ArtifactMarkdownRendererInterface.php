<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Domain\Port;

/**
 * Markdown to HTML (contract 4.3), done by the host. **No raw HTML may pass**: the renderer escapes or drops it. The
 * result is sent like an HTML page without scripts (`sandbox` with no value, `script-src 'none'`). Optional: without
 * it, Markdown is refused at publishing.
 */
interface ArtifactMarkdownRendererInterface
{
    /**
     * The HTML body of a Markdown text (valid UTF-8 in, valid UTF-8 out).
     */
    public function render(string $markdown): string;
}
