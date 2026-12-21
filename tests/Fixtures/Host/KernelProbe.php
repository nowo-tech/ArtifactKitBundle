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
use function preg_match;
use function preg_replace;
use function rawurldecode;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function strtoupper;

/**
 * check-isolation through the test kernel instead of the network. `$stall`: `finish` (the web server frees the worker),
 * `hold` (nothing frees it: the command must fail). `$extraHeader` adds a header a bad proxy would add. `$rules`: the
 * web server in front, `good` (the documented rules), `raw` (the rules before audit ZOI: they read the raw address, a
 * decoded one reaches the public folder), `none` (everything goes to the application).
 */
final class KernelProbe implements HttpProbeInterface
{
    public string $stall = 'finish';

    public ?string $extraHeader = null;

    /** `policy` (two policies), `value` (a changed header), `redirect` (a Location), `moved` (a 301 for an encoded letter), `throw` (no answer) */
    public string $tamper = 'off';

    public string $rules = 'good';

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
        $refused = $this->front($url);
        if ($refused !== null) {
            return new ProbeResponse($refused, [], 0);
        }
        $server = preg_match('#^https?://[^/]+/(?:i|%69)ndex\.php/#', $url) === 1
            ? ['SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/app/public/index.php', 'PHP_SELF' => '/index.php'] : [];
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

        return new ProbeResponse($this->tamper === 'moved' && str_contains($url, '%72/') ? 301 : $response->getStatusCode(), $seen, strlen($body));
    }

    /**
     * The status the web server answers itself, or null when the request goes on to the application.
     */
    private function front(string $url): ?int
    {
        $raw     = (string) preg_replace('#^https?://[^/]+#', '', $url);
        $decoded = rawurldecode($raw);
        if ($this->rules === 'raw') {
            return match (true) {
                preg_match('#^/artifacts/r/.*(%|\.\.|\\\\)#', $raw) === 1                    => 400,
                str_contains($decoded, '../') && str_ends_with($decoded, '/artifact-kit.js') => 200,
                default                                                                      => null,
            };
        }

        return match (true) {
            $this->rules === 'none'                                                                                  => null,
            preg_match('#^/index\.php(/|$)#Di', $decoded) === 1                                                      => 404,
            str_starts_with($decoded, '/artifacts/r/') && preg_match('#^/artifacts/r/[A-Za-z0-9_-]+$#D', $raw) !== 1 => 400,
            default                                                                                                  => null,
        };
    }

    public function stall(string $url, array $headers, string $httpVersion, int $holdSeconds): void
    {
        if ($this->stall === 'finish') {
            $this->request('GET', $url, $headers);
        }
    }
}
