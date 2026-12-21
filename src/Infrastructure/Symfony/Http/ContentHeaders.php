<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http;

use function array_flip;
use function array_keys;
use function in_array;
use function strtolower;

/**
 * The exact response headers of the content route (contract 4.3), the download route, and the second policy of the
 * kit's pages (4.4). `sandbox` is never configurable and `allow-same-origin` is never added: with `allow-scripts` it
 * would cancel the sandbox.
 */
final class ContentHeaders
{
    /** Shared directives after the script source; `%s` is `frame-ancestors`. */
    private const TAIL = "style-src 'unsafe-inline'; img-src data: blob:; font-src data: blob:; media-src data: blob:; connect-src 'none'; frame-src 'none'; worker-src 'none'; object-src 'none'; manifest-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors %s; webrtc 'block'";

    /** Permissions-Policy of every content answer. */
    public const PERMISSIONS = 'camera=(), microphone=(), geolocation=(), display-capture=(), clipboard-read=(), clipboard-write=(), fullscreen=(), payment=(), usb=(), serial=(), hid=(), bluetooth=(), midi=(), web-share=(), publickey-credentials-get=(), publickey-credentials-create=(), focus-without-user-activation=()';

    /** The only headers a content answer may carry (lower case); everything else is removed by the guard. `Date` stays: Symfony's header bag always sets it again. */
    public const ALLOWED = [
        'content-type', 'content-disposition', 'content-security-policy', 'x-content-type-options', 'referrer-policy',
        'permissions-policy', 'x-dns-prefetch-control', 'cross-origin-resource-policy', 'cache-control', 'x-robots-tag',
        'content-length', 'date',
    ];

    /** Also allowed on the one redirect of the content route (`Sec-Fetch-Dest: document` → the artifact's page). */
    public const REDIRECT = 'location';

    /**
     * The policy of HTML that runs its scripts.
     *
     * @param string $frameAncestors `'self'`, or the host application's origin when the content has its own site
     */
    public static function scriptsPolicy(string $frameAncestors = "'self'"): string
    {
        return "sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline'; " . \sprintf(self::TAIL, $frameAncestors);
    }

    /**
     * The policy of SVG, Markdown, HTML without scripts, every error and every fixed page.
     */
    public static function staticPolicy(string $frameAncestors = "'self'"): string
    {
        return "sandbox; default-src 'none'; script-src 'none'; " . \sprintf(self::TAIL, $frameAncestors);
    }

    /**
     * The headers of a content answer, the type excepted.
     *
     * @return array<string, string>
     */
    public static function base(string $policy): array
    {
        return [
            'Content-Disposition'          => 'inline',
            'Content-Security-Policy'      => $policy,
            'X-Content-Type-Options'       => 'nosniff',
            'Referrer-Policy'              => 'no-referrer',
            'Permissions-Policy'           => self::PERMISSIONS,
            'X-DNS-Prefetch-Control'       => 'off',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Cache-Control'                => 'no-store, private',
            'X-Robots-Tag'                 => 'noindex, nofollow',
        ];
    }

    /**
     * The headers of a download (contract 4.3, "Name"): never rendered, never sniffed.
     *
     * @return array<string, string>
     */
    public static function download(string $fileName): array
    {
        return [
            'Content-Type'                 => 'application/octet-stream',
            'Content-Disposition'          => 'attachment; filename="' . $fileName . '"',
            'Content-Security-Policy'      => 'sandbox',
            'X-Content-Type-Options'       => 'nosniff',
            'Referrer-Policy'              => 'no-referrer',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Cache-Control'                => 'no-store, private',
            'X-Robots-Tag'                 => 'noindex, nofollow',
        ];
    }

    /**
     * The second policy of the kit's pages (contract 4.4): the frame may only load content addresses.
     *
     * @param string $contentPath the absolute content path source, e.g. `https://host/artifacts/r/`
     */
    public static function pagePolicy(string $contentPath): string
    {
        return 'frame-src ' . $contentPath . "; frame-ancestors 'none'";
    }

    /**
     * Whether `$name` may stay on a content answer.
     */
    public static function allowed(string $name, bool $redirect): bool
    {
        $name = strtolower($name);

        return in_array($name, self::ALLOWED, true) || ($redirect && $name === self::REDIRECT);
    }

    /**
     * The names of the allowed headers (for documentation and tests).
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(array_flip(self::ALLOWED));
    }
}
