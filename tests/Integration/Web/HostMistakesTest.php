<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Web;

use Nowo\ArtifactKitBundle\Domain\Model\ArtifactActor;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Nowo\ArtifactKitBundle\Domain\Model\Channel;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentHeaders;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\MisbehavingHost;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\RecordingLogger;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

use function implode;
use function str_repeat;
use function strlen;

/**
 * Test plan 5 and 8: what the host application's own listeners may do to the content answer and the viewer page, and
 * how the sender ends a cut, failed or slow download.
 */
final class HostMistakesTest extends WebTestCase
{
    #[Test]
    public function cookiesAndExtraHeadersAreRemovedFromTheContent(): void
    {
        $this->web();
        $id                 = $this->publish()->artifactId;
        $this->host()->mode = 'headers';
        $this->content($this->ticket($id));
        self::assertSame(200, $this->code());
        self::assertSame([], $this->browser->getResponse()->headers->getCookies());
        self::assertNull($this->header('X-Powered-By'));
    }

    #[Test]
    public function aViewerPageGetsItsPolicyAgain(): void
    {
        $this->web([], ['no_debug' => true]);
        $id = $this->publish()->artifactId;
        $this->login('bob');
        $this->host()->mode = 'strip';
        $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id, [], [], ['HTTP_SEC_FETCH_DEST' => 'document']);
        self::assertSame(200, $this->code());
        self::assertSame([ContentHeaders::pagePolicy('http://localhost/artifacts/r/')], $this->browser->getResponse()->headers->all('content-security-policy'));
        self::assertStringContainsString('it was added again', implode("\n", $this->service('logger', RecordingLogger::class)->messages('warning')));
        $this->host()->mode = 'off';
        $this->browser->request('GET', '/no-such-page');
        self::assertSame(404, $this->code());
    }

    #[Test]
    public function markdownIsRenderedByTheHostAndScriptsNeverRun(): void
    {
        $this->web([], ['directory' => true], ['ARTIFACT_KIT_SCRIPTS' => '1']);
        $id = $this->publish("# Notes\n\n<script>x</script>")->artifactId;
        $this->content($this->ticket($id));
        self::assertSame(200, $this->code());
        self::assertStringContainsString('<pre># Notes', $this->body());
        self::assertStringContainsString('&lt;script&gt;', $this->body());
        self::assertStringContainsString("script-src 'none'", (string) $this->header('Content-Security-Policy'));
        // A markdown body shorter than its record: unavailable.
        $this->memoryStore()->cut = 3;
        $this->content($this->ticket($id));
        self::assertSame(503, $this->code());
    }

    #[Test]
    public function aCutFailedOrSlowStreamEndsTheAnswerAndFreesThePlace(): void
    {
        $this->web();
        $big = '<!DOCTYPE html>' . str_repeat('x', 200_000);
        $id  = $this->publish($big)->artifactId;
        // Cut: the length tells the browser.
        $this->memoryStore()->cut = 70_000;
        $this->content($this->ticket($id));
        self::assertSame(70_000, strlen($this->body()));
        // Failing in the middle.
        $this->memoryStore()->cut    = null;
        $reads                       = 0;
        $this->memoryStore()->onRead = static function () use (&$reads): void {
            if (++$reads === 2) {
                throw new RuntimeException('store gone');
            }
        };
        $this->content($this->ticket($id));
        self::assertSame(65_536, strlen($this->body()));
        // Slow: past downloads.seconds the sender stops.
        $clock                       = $this->clock();
        $this->memoryStore()->onRead = static function () use ($clock): void {
            $clock->modify('+61 seconds');
        };
        $this->content($this->ticket($id));
        self::assertSame(65_536, strlen($this->body()));
        $this->memoryStore()->onRead = null;
        // Every place was freed: the gate lets more loads in than its total.
        for ($i = 0; $i < 6; ++$i) {
            $this->content($this->ticket($id));
            self::assertSame(200, $this->code());
        }
    }

    #[Test]
    public function theBarNamesAVersionPublishedByAToken(): void
    {
        $this->web();
        $id = $this->publish('<svg xmlns="http://www.w3.org/2000/svg"><g/></svg>')->artifactId;
        $this->operations()->publishVersion(new ArtifactActor(ArtifactSubject::person('alice'), Channel::API, 'tok-1'), 's-team-a', $id, 1, self::source('<svg xmlns="http://www.w3.org/2000/svg"><rect/></svg>'));
        $this->login('alice');
        $crawler = $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id, [], [], ['HTTP_SEC_FETCH_DEST' => 'document']);
        self::assertSame(200, $this->code());
        self::assertStringContainsString('token', $crawler->filter('[data-nowo-artifact-kit]')->text());
        $crawler = $this->browser->request('GET', '/artifacts/s/team-a');
        self::assertGreaterThan(0, $crawler->filter('a[href="/artifacts/s/team-a/new"]')->count());
    }

    private function host(): MisbehavingHost
    {
        return $this->service('test.host', MisbehavingHost::class);
    }
}
