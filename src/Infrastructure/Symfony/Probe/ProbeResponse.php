<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe;

use function strtolower;

/**
 * One answer seen by the isolation probe: status, headers (lower-case names, every value) and body length.
 */
final readonly class ProbeResponse
{
    /**
     * @param array<string, list<string>> $headers lower-case names
     */
    public function __construct(public int $status, public array $headers, public int $bodyLength, public string $httpVersion = '1.1')
    {
    }

    /**
     * Every value of a header.
     *
     * @return list<string>
     */
    public function all(string $name): array
    {
        return $this->headers[strtolower($name)] ?? [];
    }

    /**
     * The first value of a header, or null.
     */
    public function first(string $name): ?string
    {
        return $this->all($name)[0] ?? null;
    }
}
