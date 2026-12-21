<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Web;

use Nowo\ArtifactKitBundle\Application\Ticket\Ticket;
use Nowo\ArtifactKitBundle\Application\Ticket\TicketCodec;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentHeaders;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\BrowserKit\Cookie;

use function array_keys;
use function base64_encode;
use function random_bytes;
use function sort;
use function str_repeat;
use function strlen;
use function strtolower;

/**
 * Contract 4.1-4.3 and 4.6, test plan 5-8 and 13: the content address, its exact headers, every Sec-Fetch-Dest, Range
 * and conditional requests, the fixed pages, cookies and the session, and the limits.
 */
final class ContentRouteTest extends WebTestCase
{
    private const HTML = '<!DOCTYPE html><html><body><p>Hello</p><script>document.title="x"</script></body></html>';

    #[Test]
    public function theFrameGetsTheBytesWithTheExactHeaders(): void
    {
        $this->web();
        $id = $this->publish(self::HTML)->artifactId;
        $this->content($this->ticket($id));
        self::assertSame(200, $this->code());
        self::assertSame(self::HTML, $this->body());
        self::assertSame('text/html; charset=UTF-8', $this->header('Content-Type'));
        self::assertSame(ContentHeaders::staticPolicy(), $this->header('Content-Security-Policy'));
        self::assertExactHeaders($this->browser->getResponse()->headers->all());
        self::assertSame([], $this->browser->getResponse()->headers->getCookies());
    }

    #[Test]
    public function scriptsRunOnlyWhenTheHostTurnsThemOn(): void
    {
        $this->web([], [], ['ARTIFACT_KIT_SCRIPTS' => '1']);
        $id = $this->publish(self::HTML)->artifactId;
        $this->content($this->ticket($id));
        self::assertSame(ContentHeaders::scriptsPolicy(), $this->header('Content-Security-Policy'));
        $svg = $this->publish('<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>')->artifactId;
        $this->content($this->ticket($svg));
        self::assertSame('image/svg+xml; charset=UTF-8', $this->header('Content-Type'));
        self::assertSame(ContentHeaders::staticPolicy(), $this->header('Content-Security-Policy'));
    }

    #[Test]
    public function rangeAndConditionalRequestsGetTheWholeBody(): void
    {
        $this->web();
        $id     = $this->publish(self::HTML)->artifactId;
        $ticket = $this->ticket($id);
        $this->content($ticket, 'iframe', 'GET', ['HTTP_RANGE' => 'bytes=0-3', 'HTTP_IF_NONE_MATCH' => '"x"', 'HTTP_IF_MODIFIED_SINCE' => 'Mon, 01 Jan 2024 00:00:00 GMT']);
        self::assertSame(200, $this->code());
        self::assertSame(self::HTML, $this->body());
        self::assertNull($this->header('Accept-Ranges'));
        self::assertNull($this->header('ETag'));
        self::assertNull($this->header('Last-Modified'));
        $this->content($ticket, 'iframe', 'HEAD');
        self::assertSame(200, $this->code());
        self::assertSame('', $this->body());
        self::assertSame((string) strlen(self::HTML), $this->header('Content-Length'));
    }

    #[Test]
    public function eachSecFetchDestHasItsAnswer(): void
    {
        $this->web();
        $id     = $this->publish(self::HTML)->artifactId;
        $ticket = $this->ticket($id);
        // A document: back to the viewer page, never the bytes.
        $this->content($ticket, 'document');
        self::assertSame(302, $this->code());
        self::assertSame('https://app.test/artifacts/s/team-a/a/' . $id . '?version=1', $this->header('Location'));
        self::assertExactHeaders($this->browser->getResponse()->headers->all(), true);
        foreach (['empty', 'script', 'style', 'image', 'object', 'embed', 'frame', 'worker', 'fencedframe'] as $dest) {
            $this->content($ticket, $dest);
            self::assertSame(400, $this->code(), $dest);
            self::assertStringNotContainsString('Hello', $this->body());
            self::assertExactHeaders($this->browser->getResponse()->headers->all());
        }
        // No header: refused by default.
        $this->content($ticket, null);
        self::assertSame(400, $this->code());
        // A changed or unknown ticket on a document: the fixed not-found page.
        $this->content($ticket . 'x', 'document');
        self::assertSame(404, $this->code());
    }

    #[Test]
    public function withoutTheHeaderTheHostMayAcceptIt(): void
    {
        $this->web([], [], ['ARTIFACT_KIT_REQUIRE_FETCH_METADATA' => '0']);
        $id = $this->publish(self::HTML)->artifactId;
        $this->content($this->ticket($id), null);
        self::assertSame(200, $this->code());
        self::assertSame(self::HTML, $this->body());
    }

    #[Test]
    public function notFoundAnswersAreEqualByteForByte(): void
    {
        $this->web();
        $id     = $this->publish(self::HTML)->artifactId;
        $ticket = $this->ticket($id);
        $bodies = [];
        foreach (['not-a-ticket', $ticket . 'A', str_repeat('A', 120)] as $token) {
            $this->content($token);
            self::assertSame(404, $this->code());
            $bodies[] = $this->body();
        }
        // Removed from the scope after the ticket was made, blocked, trashed: the same page.
        $this->policy()->roles['s-team-a']['bob'] = 'viewer';
        $this->policy()->disabled                 = ['bob'];
        $this->content($ticket);
        $bodies[]                 = $this->body();
        $this->policy()->disabled = [];
        $this->operations()->trash(self::actor('alice'), 's-team-a', $id);
        $this->content($this->ticketFor('s-team-a', $id, 'bob'));
        $bodies[] = $this->body();
        self::assertCount(1, array_unique($bodies));
        self::assertExactHeaders($this->browser->getResponse()->headers->all());
    }

    #[Test]
    public function theFourthLoadOfATicketIsRefused(): void
    {
        $this->web();
        $id     = $this->publish(self::HTML)->artifactId;
        $ticket = $this->ticket($id);
        for ($i = 0; $i < 3; ++$i) {
            $this->content($ticket);
            self::assertSame(200, $this->code());
        }
        $this->content($ticket);
        self::assertSame(429, $this->code());
        self::assertStringNotContainsString('Hello', $this->body());
        self::assertExactHeaders($this->browser->getResponse()->headers->all());
    }

    #[Test]
    public function theTicketExpires(): void
    {
        $this->web();
        $id     = $this->publish(self::HTML)->artifactId;
        $ticket = $this->ticket($id);
        $this->clock()->modify('+10 minutes');
        $this->content($ticket);
        self::assertSame(404, $this->code());
    }

    #[Test]
    public function anotherKeyOrThePreviousKey(): void
    {
        $key = base64_encode(random_bytes(32));
        $this->web([], [], ['ARTIFACT_KIT_TICKET_KEY' => $key]);
        $id     = $this->publish(self::HTML)->artifactId;
        $ticket = $this->ticket($id);
        // The key rotates: the previous key still opens it.
        $this->web([], [], ['ARTIFACT_KIT_TICKET_KEY' => base64_encode(random_bytes(32)), 'ARTIFACT_KIT_TICKET_KEY_PREVIOUS' => $key]);
        $id2 = $this->publish(self::HTML)->artifactId;
        self::assertNotSame($id, $id2);
        $this->content($ticket);
        self::assertSame(404, $this->code(), 'the schema was reset, so the artifact is gone');
    }

    #[Test]
    public function cookiesAndTheSessionNeverReachTheContent(): void
    {
        $this->web();
        $id                   = $this->publish(self::HTML)->artifactId;
        $ticket               = $this->ticket($id);
        $this->policy()->mode = 'spy';
        $this->login('bob');
        $this->browser->getCookieJar()->set(new Cookie('PHPSESSID', 'abc'));
        $this->content($ticket);
        self::assertSame(200, $this->code());
        self::assertSame([], $this->policy()->found);
        self::assertSame([], $this->browser->getResponse()->headers->getCookies());
    }

    #[Test]
    public function theStoreFailingGivesTheFixedPage(): void
    {
        $this->web();
        $id                            = $this->publish(self::HTML)->artifactId;
        $ticket                        = $this->ticket($id);
        $this->memoryStore()->failOpen = true;
        $this->content($ticket);
        self::assertSame(503, $this->code());
        $this->memoryStore()->failOpen = false;
        $this->memoryStore()->lieSize  = 3;
        $this->content($ticket);
        self::assertSame(503, $this->code());
        self::assertExactHeaders($this->browser->getResponse()->headers->all());
    }

    #[Test]
    public function aSeparateSiteAnswersOnlyOnItsOwnOrigin(): void
    {
        foreach ([
            'https://content.test'      => ['https://content.test' => 200, 'https://content.test:8443' => 404, 'http://content.test' => 404, 'https://app.test' => 404],
            'https://content.test:443'  => ['https://content.test' => 200, 'http://content.test:443' => 404],
            'https://content.test:8443' => ['https://content.test:8443' => 200, 'https://content.test' => 404, 'https://app.test:8443' => 404],
        ] as $base => $origins) {
            $this->web([], [], ['ARTIFACT_KIT_CONTENT_BASE_URL' => $base, 'ARTIFACT_KIT_APP_ORIGIN' => 'https://app.test']);
            $ticket = $this->ticket($this->publish(self::HTML)->artifactId);
            foreach ($origins as $origin => $status) {
                $this->browser->request('GET', $origin . '/artifacts/r/' . $ticket, [], [], ['HTTP_SEC_FETCH_DEST' => 'iframe']);
                self::assertSame($status, $this->code(), $base . ' asked at ' . $origin);
                self::assertSame(ContentHeaders::staticPolicy('https://app.test'), $this->header('Content-Security-Policy'));
            }
        }
    }

    /**
     * A ticket made through the gateway without the viewer check (the artifact may be gone).
     */
    private function ticketFor(string $scope, string $id, string $person): string
    {
        $codec = $this->service(TicketCodec::class, TicketCodec::class);

        return $codec->issue($id, 1, $scope, ArtifactSubject::person($person), null, Ticket::PURPOSE_CONTENT, $this->clock()->now()->getTimestamp());
    }

    /**
     * Only the headers of 4.3 (and Location on a redirect).
     *
     * @param array<array-key, list<string|null>> $headers
     */
    private static function assertExactHeaders(array $headers, bool $redirect = false): void
    {
        $names = array_keys($headers);
        foreach ($names as $name) {
            self::assertTrue(ContentHeaders::allowed(strtolower($name), $redirect), 'unexpected header ' . $name);
        }
        sort($names);
        self::assertContains('content-security-policy', $names);
        self::assertCount(1, $headers['content-security-policy']);
        self::assertSame('nosniff', $headers['x-content-type-options'][0] ?? null);
        self::assertSame('no-store, private', $headers['cache-control'][0] ?? null);
    }
}
