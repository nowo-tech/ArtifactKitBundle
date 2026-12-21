<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Web;

use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use Nowo\ArtifactKitBundle\Bridge\Monolog\RedactTicketsProcessor;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Controller\ContentController;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\EventSubscriber\ContentIsolationSubscriber;
use Nowo\ArtifactKitBundle\Infrastructure\Symfony\Http\ContentHeaders;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\MisbehavingHost;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\RecordingLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function array_keys;
use function implode;
use function json_encode;
use function str_contains;
use function str_replace;
use function strlen;

use const JSON_PARTIAL_OUTPUT_ON_ERROR;

/**
 * Audit ZOI: the isolation holds for every way to write the content address (M1, I5), whatever other listeners do to
 * the answer (M3, with the real Web Profiler and a policy of the application), and a place is never lost (L2).
 */
final class IsolationTest extends WebTestCase
{
    private const HTML = '<!DOCTYPE html><html><body><p>Hello</p></body></html>';

    /**
     * @return iterable<string, array{0: string, 1?: array<string, string>}>
     */
    public static function addressesNotWrittenByTheKit(): iterable
    {
        $front = ['SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/app/public/index.php', 'PHP_SELF' => '/index.php'];
        yield 'encoded letter of the route' => ['/artifacts/%72/{t}'];
        yield 'encoded letter of the prefix' => ['/%61rtifacts/r/{t}'];
        yield 'encoded slash' => ['/artifacts%2Fr/{t}'];
        yield 'encoded slash, lower case' => ['/artifacts/r%2f{t}'];
        yield 'encoded letter of the ticket' => ['/artifacts/r/%41{t}'];
        yield 'trailing slash' => ['/artifacts/r/{t}/'];
        yield 'encoded trailing slash' => ['/artifacts/r/{t}%2F'];
        yield 'a line break' => ['/artifacts/r/{t}%0A'];
        yield 'nothing after the prefix' => ['/artifacts/r/'];
        yield 'parent folder' => ['/artifacts/r/../r/{t}'];
        yield 'front controller' => ['/index.php/artifacts/r/{t}', $front];
        yield 'front controller and an encoded letter' => ['/index.php/artifacts/%72/{t}', $front];
        yield 'base path' => ['/sub/artifacts/r/{t}', ['SCRIPT_NAME' => '/sub/index.php', 'SCRIPT_FILENAME' => '/app/public/index.php', 'PHP_SELF' => '/sub/index.php']];
    }

    /**
     * @param array<string, string> $server
     */
    #[Test]
    #[DataProvider('addressesNotWrittenByTheKit')]
    public function anyOtherWayToWriteTheAddressIsIsolatedAndNotFound(string $path, array $server = []): void
    {
        $this->web([], ['content_in_firewall' => true]);
        $ticket = $this->ticket($this->publish(self::HTML)->artifactId);
        $this->assertFixedNotFound(str_replace('{t}', $ticket, $path), $server);
    }

    #[Test]
    public function doubleEncodedOrAnotherCaseIsNoContentAddress(): void
    {
        $this->web();
        $ticket = $this->ticket($this->publish(self::HTML)->artifactId);
        foreach (['/artifacts/%2572/' . $ticket, '/artifacts/R/' . $ticket, '/ARTIFACTS/r/' . $ticket, '//artifacts/r/' . $ticket, '/artifacts//r/' . $ticket, '/artifacts/r' . $ticket] as $path) {
            $response = $this->kernelRequest($path);
            self::assertSame(404, $response->getStatusCode(), $path);
            self::assertStringNotContainsString('Hello', (string) $response->getContent(), $path);
        }
    }

    #[Test]
    public function theContentUnderAnImportPrefixIsIsolatedAndNotFound(): void
    {
        $this->web([], ['route_prefix' => true, 'content_in_firewall' => true]);
        $ticket = $this->ticket($this->publish(self::HTML)->artifactId);
        $this->assertFixedNotFound('/es/artifacts/r/' . $ticket, []);
        self::assertStringContainsString('import the routes without a prefix', implode("\n", $this->logger()->messages('error')));
    }

    #[Test]
    public function aHostThatCallsTheContentControllerItselfGetsNotFound(): void
    {
        $this->web();
        $request = Request::create('/host/page', 'GET', [], ['PHPSESSID' => 'abc'], [], ['HTTP_SEC_FETCH_DEST' => 'iframe']);
        $request->attributes->add(['_controller' => ContentController::class . '::__invoke', 'ticket' => $this->ticket($this->publish(self::HTML)->artifactId)]);
        $response = $this->kernelHandle($request);
        self::assertSame(404, $response->getStatusCode());
        self::assertStringNotContainsString('Hello', (string) $response->getContent());
        self::assertSame(0, $this->placesHeld());
    }

    /**
     * @return iterable<string, array{0: bool, 1: bool}> scripts, a policy of the application
     */
    public static function profilerCases(): iterable
    {
        yield 'static' => [false, false];
        yield 'scripts' => [true, false];
        yield 'static, host policy' => [false, true];
        yield 'scripts, host policy' => [true, true];
    }

    #[Test]
    #[DataProvider('profilerCases')]
    public function theRealProfilerChangesNothingOfTheContent(bool $scripts, bool $hostPolicy): void
    {
        $this->web([], ['profiler' => true], ['ARTIFACT_KIT_SCRIPTS' => $scripts ? '1' : '0']);
        $this->host()->hostPolicy = $hostPolicy;
        $id                       = $this->publish(self::HTML)->artifactId;
        $this->content($this->ticket($id));
        self::assertSame(200, $this->code());
        self::assertSame(self::HTML, $this->body());
        $policy = $scripts ? ContentHeaders::scriptsPolicy() : ContentHeaders::staticPolicy();
        self::assertSame([$policy], $this->browser->getResponse()->headers->all('content-security-policy'));
        foreach (array_keys($this->browser->getResponse()->headers->all()) as $name) {
            self::assertTrue(ContentHeaders::allowed($name, false), 'unexpected header ' . $name);
        }
        // The profiler writes its nonces into a policy without inline scripts; it leaves the other one alone.
        self::assertSame(!$scripts || $hostPolicy, str_contains(implode("\n", $this->logger()->messages('warning')), 'own policy was put back'));

        // The same toolbar does run on the viewer page, which keeps both policies.
        $this->login('bob');
        $this->browser->request('GET', '/artifacts/s/team-a/a/' . $id, [], [], ['HTTP_SEC_FETCH_DEST' => 'document']);
        self::assertSame(200, $this->code());
        self::assertStringContainsString('sfwdt', $this->body(), 'the real toolbar is on the page');
        $policies = $this->browser->getResponse()->headers->all('content-security-policy');
        self::assertContains(ContentHeaders::pagePolicy('http://localhost/artifacts/r/'), $policies);
        self::assertCount($hostPolicy ? 2 : 1, $policies);
        if ($hostPolicy) {
            self::assertStringContainsString("default-src 'self'", implode("\n", $policies));
        }
    }

    #[Test]
    public function theKitsPolicyComesBackWithoutDebugOrProfiler(): void
    {
        $this->web([], ['no_debug' => true]);
        $id = $this->publish(self::HTML)->artifactId;
        foreach (['policy', 'weaken', 'strip', 'host_policy'] as $mode) {
            $this->host()->mode = $mode;
            $this->content($this->ticket($id));
            self::assertSame(200, $this->code(), $mode);
            self::assertSame([ContentHeaders::staticPolicy()], $this->browser->getResponse()->headers->all('content-security-policy'), $mode);
        }
    }

    #[Test]
    public function anAnswerThatIsNotTheKitsOwnIs500AndFreesThePlace(): void
    {
        $this->web();
        $id = $this->publish(self::HTML)->artifactId;
        foreach (['swap' => 500, 'session' => 500, 'throw' => 404] as $mode => $status) {
            $this->host()->mode = $mode;
            $this->content($this->ticket($id));
            self::assertStringNotContainsString('HOST PAGE', $this->body());
            self::assertSame($status, $this->code(), $mode);
            self::assertSame(0, $this->placesHeld(), $mode . ' keeps no place');
        }
    }

    #[Test]
    public function noTicketStaysInTheLogRecordsOfARequest(): void
    {
        $this->web();
        $ticket = $this->ticket($this->publish(self::HTML)->artifactId);
        $this->content($ticket);
        $this->kernelRequest('/artifacts/%72/' . $ticket);
        $raw = $clean = '';
        foreach ($this->logger()->records as [, $message, $context]) {
            $record = new LogRecord(new DateTimeImmutable(), 'request', Level::Info, $message, $context);
            $safe   = (new RedactTicketsProcessor())($record);
            $raw .= json_encode([$message, $context], JSON_PARTIAL_OUTPUT_ON_ERROR);
            $clean .= json_encode([$safe->message, $safe->context], JSON_PARTIAL_OUTPUT_ON_ERROR);
        }
        self::assertStringContainsString('route_parameters', $raw, 'Symfony logged the matched route');
        self::assertStringContainsString($ticket, $raw);
        self::assertStringNotContainsString($ticket, $clean);
    }

    #[Test]
    public function headFreesThePlaceOfALoadAndOfADownload(): void
    {
        $this->web();
        $id = $this->publish(self::HTML)->artifactId;
        $this->content($this->ticket($id), 'iframe', 'HEAD');
        self::assertSame(200, $this->code());
        self::assertSame(0, $this->placesHeld());
        $this->login('bob');
        $this->browser->request('HEAD', '/artifacts/s/team-a/a/' . $id . '/v/1/download');
        self::assertSame(200, $this->code());
        self::assertSame((string) strlen(self::HTML), $this->header('Content-Length'));
        self::assertSame(0, $this->placesHeld());
    }

    /**
     * The path with a cookie and a token left over from another request: the fixed 404, isolated.
     *
     * @param array<string, string> $server
     */
    private function assertFixedNotFound(string $path, array $server): void
    {
        $tokens = $this->service('security.token_storage', TokenStorageInterface::class);
        $user   = new InMemoryUser('bob', 'x', ['ROLE_USER']);
        $tokens->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));
        $this->browser->getCookieJar()->set(new Cookie('PHPSESSID', 'abc'));
        $this->host()->mode = 'headers';
        $request            = Request::create($path, 'GET', [], ['PHPSESSID' => 'abc'], [], $server + ['HTTP_SEC_FETCH_DEST' => 'iframe']);
        $_COOKIE            = ['PHPSESSID' => 'abc']; // @phpstan-ignore frankenphp.worker.noSuperglobalAccess (PHP's own session reads it)
        $response           = $this->kernelHandle($request);
        self::assertSame(404, $response->getStatusCode());
        self::assertStringNotContainsString('Hello', (string) $response->getContent());
        self::assertSame([ContentHeaders::staticPolicy()], $response->headers->all('content-security-policy'));
        foreach (array_keys($response->headers->all()) as $name) {
            self::assertTrue(ContentHeaders::allowed($name, false), 'unexpected header ' . $name);
        }
        self::assertTrue($request->attributes->get(ContentIsolationSubscriber::MARKER));
        self::assertCount(0, $request->cookies);
        self::assertFalse($request->headers->has('cookie'));
        self::assertSame([], $_COOKIE); // @phpstan-ignore frankenphp.worker.noSuperglobalAccess (PHP's own session reads it)
        self::assertNull($tokens->getToken());
        // The same bytes as an unknown ticket on the right address.
        $other = $this->kernelRequest('/artifacts/r/unknown-unknown-unknown');
        self::assertSame($other->getContent(), $response->getContent());
    }

    private function kernelRequest(string $path): Response
    {
        return $this->kernelHandle(Request::create($path, 'GET', [], [], [], ['HTTP_SEC_FETCH_DEST' => 'iframe']));
    }

    private function kernelHandle(Request $request): Response
    {
        self::assertNotNull($this->kernel);

        return $this->kernel->handle($request, HttpKernelInterface::MAIN_REQUEST, true);
    }

    private function placesHeld(): int
    {
        $tables = $this->service(TableNames::class, TableNames::class);

        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . $tables->openRead() . ' WHERE open_until IS NOT NULL'); // @phpstan-ignore cast.int
    }

    private function host(): MisbehavingHost
    {
        return $this->service('test.host', MisbehavingHost::class);
    }

    private function logger(): RecordingLogger
    {
        return $this->service('logger', RecordingLogger::class);
    }
}
