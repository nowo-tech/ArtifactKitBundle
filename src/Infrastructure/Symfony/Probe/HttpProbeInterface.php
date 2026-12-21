<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe;

/**
 * What `nowo:artifact-kit:check-isolation` asks the real web server (contract 4.4 "Guards", 4.6): plain requests,
 * and a reader that stops reading after the headers.
 */
interface HttpProbeInterface
{
    /**
     * A request; the body is read to its end (only its length is kept). Redirects are not followed.
     *
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, array $headers): ProbeResponse;

    /**
     * The HTTP versions the server offers for the URL (`1.1`, `2`); HTTP/3 is reported by `Alt-Svc` only.
     *
     * @return list<string>
     */
    public function versions(string $url): array;

    /**
     * Starts a load as a reader that stops reading after the first bytes, and keeps the connection open, not reading,
     * for `$holdSeconds`; then closes it.
     *
     * @param array<string, string> $headers
     */
    public function stall(string $url, array $headers, string $httpVersion, int $holdSeconds): void;
}
