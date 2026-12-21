<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Probe;

use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Probe\CurlHttpProbe;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function dirname;
use function fclose;
use function fsockopen;
use function proc_open;
use function proc_terminate;
use function random_int;
use function usleep;

/**
 * The curl probe of check-isolation against a real local web server (php -S).
 */
final class CurlHttpProbeTest extends TestCase
{
    /** @var resource|null */
    private $server;

    private int $port = 0;

    protected function setUp(): void
    {
        $this->port = random_int(20000, 40000);
        $router     = dirname(__DIR__, 2) . '/Fixtures/Probe/router.php';
        $process    = proc_open( // @phpstan-ignore frankenphp.classic.noUnlimitedIoTimeout (a test, never a request)
            ['php', '-S', '127.0.0.1:' . $this->port, $router], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($process);
        $this->server = $process;
        for ($i = 0; $i < 50; ++$i) {
            $socket = @fsockopen('127.0.0.1', $this->port);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100_000); // @phpstan-ignore frankenphp.hardening.noBlockingSleep (a test, never a request)
        }
        self::fail('the test web server did not start');
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            $this->server = null;
        }
    }

    #[Test]
    public function itReadsStatusHeadersAndLength(): void
    {
        $probe  = new CurlHttpProbe();
        $answer = $probe->request('GET', $this->url('/x'), ['Sec-Fetch-Dest' => 'iframe']);
        self::assertSame(200, $answer->status);
        self::assertSame(5, $answer->bodyLength);
        self::assertSame('iframe', $answer->first('x-dest'));
        self::assertSame(['a', 'b'], $answer->all('Content-Security-Policy'));
        self::assertNull($answer->first('x-none'));
        self::assertSame('1.1', $answer->httpVersion);
        self::assertSame(404, $probe->request('', $this->url('/missing'), [])->status);
        self::assertSame('HEAD', $probe->request('HEAD', $this->url('/x'), [])->first('x-method'));
    }

    #[Test]
    public function itStallsAReaderAndGivesUp(): void
    {
        $probe = new CurlHttpProbe();
        $probe->stall($this->url('/big'), ['Sec-Fetch-Dest' => 'iframe'], '1.1', 1);
        $probe->stall($this->url('/big'), [], '2', 1);
        self::addToAssertionCount(1);
    }

    #[Test]
    public function noAnswerAndNoUrlAreErrors(): void
    {
        $probe = new CurlHttpProbe();
        try {
            $probe->request('GET', 'http://127.0.0.1:1/', []);
            self::fail('error expected');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('No answer', $error->getMessage());
        }
        $this->expectException(RuntimeException::class);
        $probe->stall('', [], '1.1', 1);
    }

    private function url(string $path): string
    {
        return 'http://127.0.0.1:' . $this->port . $path;
    }
}
