<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http;

use Nowo\ArtifactKitBundle\Application\ContentGateway;
use Nowo\ArtifactKitBundle\Domain\Artifact\ContentDelivery;
use Nowo\ArtifactKitBundle\Domain\Content\ArtifactContentStream;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

use function connection_aborted;
use function flush;
use function min;
use function str_repeat;
use function strlen;
use function substr;

/**
 * Sends a delivery: exactly its size in chunks, within `downloads.seconds`, then frees the place at the gate (in a
 * `finally`, also when the reader goes away or the store fails). A store that fails mid-way cuts the download: the
 * `Content-Length` tells the browser (contract 5.2, "sends exactly the size it stored, or cuts"). Stateless.
 */
final readonly class ContentSender
{
    /** Bytes per write. */
    public const CHUNK = 65536;

    /**
     * Dependencies.
     */
    public function __construct(private ContentGateway $gateway, private ClockInterface $clock)
    {
    }

    /**
     * The response of a delivery (`HEAD`: no body, the place is freed at once).
     *
     * @param array<string, string> $headers
     */
    public function response(ContentDelivery $delivery, array $headers, int $seconds, bool $head): Response
    {
        $headers['Content-Length'] = (string) $delivery->size;
        if ($head) {
            $this->gateway->finish($delivery);

            return new Response('', 200, $headers);
        }

        return new StreamedResponse(fn () => $this->send($delivery, $seconds), 200, $headers);
    }

    /**
     * Writes the bytes and frees the place.
     */
    public function send(ContentDelivery $delivery, int $seconds): void
    {
        $deadline = $this->clock->now()->getTimestamp() + $seconds;
        $sent     = 0;
        try {
            while ($sent < $delivery->size) {
                $chunk = $this->chunk($delivery, $sent, min(self::CHUNK, $delivery->size - $sent));
                if ($chunk === '' || $sent + strlen($chunk) > $delivery->size) {
                    break;
                }
                echo $chunk;
                flush();
                $sent += strlen($chunk);
                if (connection_aborted() === 1 || $this->clock->now()->getTimestamp() > $deadline) {
                    break;
                }
            }
        } catch (Throwable) {
            // The download is cut; the length tells the browser.
        } finally {
            $this->gateway->finish($delivery);
        }
    }

    /**
     * The next bytes of the source.
     */
    private function chunk(ContentDelivery $delivery, int $offset, int $length): string
    {
        if ($delivery->stream instanceof ArtifactContentStream) {
            return $delivery->stream->read($length);
        }
        if ($delivery->body !== null) {
            return substr($delivery->body, $offset, $length);
        }

        // The check page of check-isolation: an HTML comment of filler, no data.
        return $offset === 0 ? substr('<!DOCTYPE html><!--' . str_repeat('.', $length), 0, $length) : str_repeat('.', $length);
    }
}
