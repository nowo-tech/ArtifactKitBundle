<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Console;

use Nowo\ArtifactKitBundle\Domain\Exception\StoreUnavailableException;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\ArtifactKitBundle\Tests\Fixtures\Host\KernelProbe;
use Nowo\ArtifactKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

use function base64_decode;
use function json_decode;
use function strlen;
use function trim;

/**
 * The console commands: maintain, personal-data, generate-key and check-isolation (contract 3.3-3.5, 4.6, 9.1 test 5).
 */
final class CommandsTest extends KernelTestCase
{
    #[Test]
    public function maintainKeepsExpiresOrphansAndPurgesTheTrash(): void
    {
        $this->boot([], ['memory_store' => true]);
        $id = $this->publish()->artifactId;
        $this->publish(title: 'Second');
        $this->operations()->trash(self::actor('alice'), 's-team-a', $id);
        // An orphan the database does not know (a crash between store and write), written two days ago.
        $orphan      = $this->memoryStore();
        $orphan->now = $orphan->now->modify('-2 days');
        $this->operations()->publishNew(self::actor('alice'), 's-team-a', 'Third', self::source('<p>3</p>'));
        $tables = $this->service(TableNames::class, TableNames::class);
        $this->connection()->executeStatement('DELETE FROM ' . $tables->version() . ' WHERE content_reference = ?', ['mem:0003']);
        $this->clock()->modify('+31 days');
        $tester = $this->command('nowo:artifact-kit:maintain');
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('expired 1', $tester->getDisplay());
        self::assertStringContainsString('purged 1', $tester->getDisplay());
    }

    #[Test]
    public function personalDataExportsAndErases(): void
    {
        $this->boot([], ['memory_store' => true]);
        $this->publish('<p>mine</p>');
        $this->publish('<p>also</p>', title: 'Two');
        $tester = $this->command('nowo:artifact-kit:personal-data', ['action' => 'export', 'person' => 'alice']);
        $lines  = explode("\n", trim($tester->getDisplay()));
        self::assertCount(2, $lines);
        $first = json_decode($lines[0], true);
        self::assertIsArray($first);
        self::assertIsString($first['base64'] ?? null);
        self::assertSame('<p>mine</p>', base64_decode($first['base64'], true));
        self::assertSame(Command::INVALID, $this->command('nowo:artifact-kit:personal-data', ['action' => 'erase', 'person' => 'alice'])->getStatusCode());
        self::assertSame(Command::INVALID, $this->command('nowo:artifact-kit:personal-data', ['action' => 'drop', 'person' => 'alice'])->getStatusCode());
        $tester = $this->command('nowo:artifact-kit:personal-data', ['action' => 'erase', 'person' => 'alice', '--force' => true]);
        self::assertStringContainsString('4 record(s) changed.', $tester->getDisplay());
        self::assertSame('', trim($this->command('nowo:artifact-kit:personal-data', ['action' => 'export', 'person' => 'alice'])->getDisplay()));
        // The artifacts stay, without the name (O4).
        self::assertCount(2, $this->operations()->list(self::actor('bob'), 's-team-a', 1)->items);
        $this->memoryStore()->failOpen = true;
        $this->publish('<p>bob</p>', person: 'erin');
        $this->expectException(StoreUnavailableException::class);
        $this->command('nowo:artifact-kit:personal-data', ['action' => 'export', 'person' => 'erin']);
    }

    #[Test]
    public function generateKeyPrintsAKeyOfTheRightSize(): void
    {
        $this->boot([], ['memory_store' => true], [], [], false);
        $key = trim($this->command('nowo:artifact-kit:generate-key')->getDisplay());
        self::assertSame(32, strlen((string) base64_decode($key, true)));
    }

    #[Test]
    public function checkIsolationPassesOnTheKitAndFailsOnABadProxyOrAHeldWorker(): void
    {
        $this->boot([], ['memory_store' => true]);
        self::assertSame(Command::INVALID, $this->command('nowo:artifact-kit:check-isolation', ['--url' => 'not a url'])->getStatusCode());
        $tester = $this->command('nowo:artifact-kit:check-isolation', ['--url' => 'http://localhost/', '--wait' => '1', '--http' => '1.1,2,3']);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('PASS stalled reader, HTTP/2', $tester->getDisplay());
        $tester = $this->command('nowo:artifact-kit:check-isolation', ['--url' => 'http://localhost', '--skip-stall' => true]);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringEndsWith("The checks that ran passed. Not checked: the stalled reader.\n", $tester->getDisplay());
        self::assertStringNotContainsString('All checks passed', $tester->getDisplay());
        $probe              = $this->service('test.probe', KernelProbe::class);
        $probe->extraHeader = 'x-powered-by';
        $probe->stall       = 'hold';
        $tester             = $this->command('nowo:artifact-kit:check-isolation', ['--url' => 'http://localhost']);
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('unexpected header x-powered-by', $tester->getDisplay());
        self::assertStringContainsString('the worker was still held', $tester->getDisplay());
        $tester = $this->command('nowo:artifact-kit:check-isolation', ['--url' => 'http://localhost', '--skip-stall' => true]);
        self::assertStringContainsString('NOT CHECKED stalled reader (--skip-stall)', $tester->getDisplay());
        self::assertStringNotContainsString('PASS stalled', $tester->getDisplay());
        $probe->extraHeader = null;
        foreach (['policy' => 'policy is not exactly', 'value' => 'X-Content-Type-Options is not', 'redirect' => 'a redirect', 'throw' => 'No answer from'] as $tamper => $message) {
            $probe->tamper = $tamper;
            $tester        = $this->command('nowo:artifact-kit:check-isolation', ['--url' => 'http://localhost', '--skip-stall' => true]);
            self::assertSame(Command::FAILURE, $tester->getStatusCode());
            self::assertStringContainsString($message, $tester->getDisplay());
        }
    }

    #[Test]
    public function checkIsolationSeesTheWaysAroundTheWebServerRules(): void
    {
        $this->boot([], ['memory_store' => true]);
        $probe        = $this->service('test.probe', KernelProbe::class);
        $probe->rules = 'raw';
        $tester       = $this->command('nowo:artifact-kit:check-isolation', ['--url' => 'http://localhost', '--skip-stall' => true]);
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        $display = $tester->getDisplay();
        self::assertStringContainsString('FAIL path trick /artifacts/%72/..%2f..%2fbundles/nowoartifactkit/js/artifact-kit.js: status 200', $display);
        self::assertStringContainsString('FAIL path trick /%61rtifacts/r/..%2f..%2fbundles/nowoartifactkit/js/artifact-kit.js: status 200', $display);
        self::assertStringContainsString('PASS path trick /artifacts/r/..%2f..%2fbundles/nowoartifactkit/js/artifact-kit.js', $display);
        self::assertStringContainsString('FAIL content address behind the front controller, /index.php/artifacts/r/: it reached the application', $display);
        self::assertStringContainsString('FAIL content address behind the front controller, /%69ndex.php/artifacts/r/: it reached the application', $display);
        // The kit itself answers an encoded letter with its 404.
        self::assertStringContainsString('PASS content address with an encoded letter, /artifacts/%72/', $display);
        $probe->rules  = 'none';
        $probe->tamper = 'moved';
        $display       = $this->command('nowo:artifact-kit:check-isolation', ['--url' => 'http://localhost', '--skip-stall' => true])->getDisplay();
        self::assertStringContainsString('FAIL content address with an encoded letter, /artifacts/%72/: status 301, expected 4xx', $display);
        self::assertContains('http://localhost/artifacts/r/%2f..%2findex.php', $probe->urls);
    }

    #[Test]
    public function checkIsolationFailsWhenHttp2WasNotChecked(): void
    {
        $this->boot([], ['memory_store' => true]);
        $run    = fn (?string $http): CommandTester => $this->command('nowo:artifact-kit:check-isolation', ['--url' => 'https://localhost', '--wait' => '1'] + ($http === null ? [] : ['--http' => $http]));
        $tester = $run(null);
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('NOT CHECKED stalled reader, HTTP/2', $tester->getDisplay());
        self::assertStringContainsString('1 check(s) failed', $tester->getDisplay());
        $tester = $run('1.1');
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('NOT CHECKED stalled reader, HTTP/2', $tester->getDisplay());
        $tester = $run('1.1,2');
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringNotContainsString('NOT CHECKED', $tester->getDisplay());
        self::assertSame(Command::INVALID, $run('3')->getStatusCode());
    }
}
