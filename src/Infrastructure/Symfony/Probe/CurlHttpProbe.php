<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe;

use RuntimeException;

use function count;
use function curl_close;
use function curl_exec;
use function curl_getinfo;
use function curl_init;
use function curl_multi_add_handle;
use function curl_multi_close;
use function curl_multi_exec;
use function curl_multi_init;
use function curl_multi_remove_handle;
use function curl_multi_select;
use function curl_setopt_array;
use function explode;
use function extension_loaded;
use function hrtime;
use function str_starts_with;
use function strlen;
use function strtolower;
use function trim;

use const CURL_HTTP_VERSION_1_1;
use const CURL_HTTP_VERSION_2TLS;
use const CURL_WRITEFUNC_PAUSE;
use const CURLINFO_HTTP_VERSION;
use const CURLINFO_RESPONSE_CODE;
use const CURLOPT_BUFFERSIZE;
use const CURLOPT_CUSTOMREQUEST;
use const CURLOPT_FOLLOWLOCATION;
use const CURLOPT_HEADERFUNCTION;
use const CURLOPT_HTTP_VERSION;
use const CURLOPT_HTTPHEADER;
use const CURLOPT_NOBODY;
use const CURLOPT_RETURNTRANSFER;
use const CURLOPT_TIMEOUT;
use const CURLOPT_URL;
use const CURLOPT_WRITEFUNCTION;
use const CURLM_CALL_MULTI_PERFORM;

/**
 * The probe on ext-curl. The stalled reader pauses the transfer after the first chunk (HTTP/1.1: TCP back-pressure;
 * HTTP/2: no window updates), and keeps the connection without reading for the given time.
 */
final class CurlHttpProbe implements HttpProbeInterface
{
    /** Longest plain request. */
    private const TIMEOUT = 120;

    /**
     * @throws RuntimeException without ext-curl
     */
    public function __construct()
    {
        if (!extension_loaded('curl')) {
            throw new RuntimeException('nowo:artifact-kit:check-isolation needs ext-curl.');
        }
    }

    /**
     * {@inheritDoc}
     */
    public function request(string $method, string $url, array $headers): ProbeResponse
    {
        $url    = self::url($url);
        $method = $method === '' ? 'GET' : $method;
        $seen   = [];
        $length = 0;
        $handle = curl_init();
        curl_setopt_array($handle, [
            CURLOPT_URL            => $url,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_NOBODY         => $method === 'HEAD',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_HTTPHEADER     => self::lines($headers),
            CURLOPT_HEADERFUNCTION => static function (mixed $curl, string $line) use (&$seen): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $seen[strtolower(trim($parts[0]))][] = trim($parts[1]);
                } elseif (str_starts_with($line, 'HTTP/')) {
                    $seen = [];
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION  => static function (mixed $curl, string $chunk) use (&$length): int {
                $length += strlen($chunk);

                return strlen($chunk);
            },
        ]);
        curl_exec($handle);
        $status  = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $version = (int) curl_getinfo($handle, CURLINFO_HTTP_VERSION);
        curl_close($handle);
        if ($status === 0) {
            throw new RuntimeException('No answer from ' . $url);
        }

        return new ProbeResponse($status, $seen, $length, $version >= 3 ? '2' : '1.1');
    }

    /**
     * {@inheritDoc}
     */
    public function versions(string $url): array
    {
        $versions = ['1.1'];
        if (str_starts_with($url, 'https://')) {
            $handle = curl_init();
            curl_setopt_array($handle, [CURLOPT_URL => $url, CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2TLS]);
            curl_exec($handle);
            if ((int) curl_getinfo($handle, CURLINFO_HTTP_VERSION) >= 3) {
                $versions[] = '2';
            }
            curl_close($handle);
        }

        return $versions;
    }

    /**
     * {@inheritDoc}
     */
    public function stall(string $url, array $headers, string $httpVersion, int $holdSeconds): void
    {
        $url = self::url($url);
        $handle = curl_init();
        curl_setopt_array($handle, [
            CURLOPT_URL           => $url,
            CURLOPT_HTTPHEADER    => self::lines($headers),
            CURLOPT_BUFFERSIZE    => 1024,
            CURLOPT_HTTP_VERSION  => $httpVersion === '2' ? CURL_HTTP_VERSION_2TLS : CURL_HTTP_VERSION_1_1,
            CURLOPT_WRITEFUNCTION => static fn (mixed $curl, string $chunk): int => CURL_WRITEFUNC_PAUSE,
        ]);
        $multi = curl_multi_init();
        curl_multi_add_handle($multi, $handle);
        $until = hrtime(true) + ($holdSeconds * 1_000_000_000);
        do {
            $status = curl_multi_exec($multi, $running);
            if ($status !== CURLM_CALL_MULTI_PERFORM) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running > 0 && hrtime(true) < $until);
        curl_multi_remove_handle($multi, $handle);
        curl_close($handle);
        curl_multi_close($multi);
    }

    /**
     * A non-empty URL.
     *
     * @return non-empty-string
     *
     * @throws RuntimeException
     */
    private static function url(string $url): string
    {
        return $url !== '' ? $url : throw new RuntimeException('Empty URL.');
    }

    /**
     * Header lines.
     *
     * @param array<string, string> $headers
     *
     * @return list<string>
     */
    private static function lines(array $headers): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        return $lines;
    }
}
