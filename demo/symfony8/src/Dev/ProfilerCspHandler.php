<?php

declare(strict_types=1);

namespace App\Dev;

use Symfony\Bundle\WebProfilerBundle\Csp\ContentSecurityPolicyHandler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function str_starts_with;

/**
 * Dev only (config/services.yaml, `when@dev`): the Web Profiler's CSP handler, except on the artifact content route.
 *
 * The toolbar listener adds `'unsafe-inline'` and a nonce to the `script-src` of every main response that has a
 * policy, before the kit's last listener checks that the content answer carries exactly its own policy (contract 4.3,
 * 4.4 "Guards"). On `/artifacts/r/` that check then answers 500, by design. The content route never shows the toolbar
 * (no session, no current user), so its policy is left as the kit wrote it.
 */
final class ProfilerCspHandler extends ContentSecurityPolicyHandler
{
    /** @return array<string, string> */
    public function updateResponseHeaders(Request $request, Response $response): array
    {
        if (str_starts_with($request->getPathInfo(), '/artifacts/r/')) {
            return [];
        }

        return parent::updateResponseHeaders($request, $response);
    }
}
