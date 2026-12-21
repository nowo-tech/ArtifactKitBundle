<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Twig;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactKind;

/**
 * What the frame function renders (contract 4.2, 4.4, 6.1, 8): the bar, the warning and the sandboxed frame.
 */
final readonly class FrameView
{
    /** The page's own request said `document`: the frame has its ticket address. */
    public const MODE_SRC = 'src';

    /** A missing `Sec-Fetch-Dest` with `require_fetch_metadata` off: the address waits in a `data-` attribute. */
    public const MODE_DATA = 'data';

    /** Any other value, or no ticket: no frame, only "cannot show" and the address. */
    public const MODE_NONE = 'none';

    /**
     * @param string $mode one of the MODE constants
     * @param string $title the artifact's title
     * @param int $version the version shown
     * @param DateTimeImmutable $publishedAt when it was published
     * @param string|null $authorName the author's display name (null: former or unknown person)
     * @param bool $throughToken published with a client token
     * @param ArtifactKind $kind the kind shown
     * @param bool $scripts the page runs its scripts
     * @param bool $scriptsSetting the host turned `scripts` on (HTML with scripts off gets its own warning)
     * @param string|null $contentUrl the ticket address (MODE_SRC and MODE_DATA)
     * @param string $pagePath this page's own path (the script sets `src` only there)
     * @param string $pageUrl this page's full address (reload, open in the browser)
     * @param string $windowUrl the page in its own window (no host layout)
     * @param bool $current the version shown is the current one
     */
    public function __construct(
        public string $mode,
        public string $title,
        public int $version,
        public DateTimeImmutable $publishedAt,
        public ?string $authorName,
        public bool $throughToken,
        public ArtifactKind $kind,
        public bool $scripts,
        public bool $scriptsSetting,
        public ?string $contentUrl,
        public string $pagePath,
        public string $pageUrl,
        public string $windowUrl,
        public bool $current = true,
    ) {
    }
}
