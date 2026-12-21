<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Fixtures\Host;

use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe\HttpProbeInterface;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe\ProbeResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use function ob_get_clean;
use function ob_start;
use function str_replace;
use function strlen;
use function strtolower;
use function strtoupper;

/**
 * check-isolation through the test kernel instead of the network. `$stall`: `finish` (the web server frees the worker),
 * `hold` (nothing frees it: the command must fail). `$extraHeader` adds a header a bad proxy would add.
 */
final class KernelProbe implements HttpProbeInterface
{
    public string $stall = 'finish';

    public ?string $extraHeader = null;

    /** `policy` (two policies), `value` (a changed header), `redirect` (a Location), `throw` (no answer) */
    public string $tamper = 'off';

    /** @var list<string> */
    public array $urls = [];

    public function __construct(private readonly HttpKernelInterface $kernel)
    {
    }

    public function request(string $method, string $url, array $headers): ProbeResponse
    {
        $this->urls[] = $url;
        if ($this->tamper === 'throw') {
            throw new RuntimeException('No answer from ' . $url);
        }
        $server = [];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $response = $this->kernel->handle(Request::create($url, $method, [], [], [], $server), HttpKernelInterface::MAIN_REQUEST, true);
        if ($response instanceof StreamedResponse) {
            ob_start();
            $response->sendContent();
            $body = (string) ob_get_clean();
        } else {
            $body = (string) $response->getContent();
        }
        $seen = [];
        foreach ($response->headers->all() as $name => $values) {
            foreach ($values as $value) {
                $seen[strtolower($name)][] = (string) $value;
            }
        }
        if ($this->extraHeader !== null) {
            $seen[$this->extraHeader][] = 'x';
        }
        match ($this->tamper) {
            'policy'   => $seen['content-security-policy'][] = 'default-src *',
            'value'    => $seen['x-content-type-options']    = ['sniff'],
            'redirect' => $seen['location']                  = ['/elsewhere'],
            default    => null,
        };

        return new ProbeResponse($response->getStatusCode(), $seen, strlen($body));
    }

    public function stall(string $url, array $headers, string $httpVersion, int $holdSeconds): void
    {
        if ($this->stall === 'finish') {
            $this->request('GET', $url, $headers);
        }
    }
}
