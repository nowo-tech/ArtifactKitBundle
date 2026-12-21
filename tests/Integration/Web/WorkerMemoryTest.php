<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Web;

use PHPUnit\Framework\Attributes\Test;

use function gc_collect_cycles;
use function memory_get_usage;

/**
 * Test plan (worker mode, REQ-RUNTIME-003): one kernel, never reset, serves 1,000 requests of two people in turn
 * (viewer page and content route). Each answer belongs to its own person, no cookie ever reaches or leaves the
 * content route, and the memory stays flat (no per-request memo in a shared service).
 */
final class WorkerMemoryTest extends WebTestCase
{
    private const REQUESTS = 1000;

    /** Growth allowed after the warm-up (logs, caches of the test harness). */
    private const SLACK_BYTES = 4 * 1024 * 1024;

    #[Test]
    public function aKernelKeptAliveServesManyRequestsWithFlatMemory(): void
    {
        $this->web(['content_requests_per_minute' => 10000], ['no_debug' => true, 'quiet' => true]);
        $mine   = $this->publish('<!DOCTYPE html><p>alice only</p>')->artifactId;
        $theirs = $this->publish('<!DOCTYPE html><p>team b</p>', 'bob', 's-team-b', 'Team B')->artifactId;
        $alice  = $this->newBrowser();
        $bob    = $this->newBrowser();
        $this->login('alice', $alice);
        $this->login('bob', $bob);
        $baseline = 0;
        for ($i = 0; $i < self::REQUESTS; $i += 2) {
            if ($i === 100) {
                gc_collect_cycles();
                $baseline = memory_get_usage();
            }
            $this->content($this->ticket($mine, 'alice'), browser: $alice);
            self::assertSame(200, $this->code($alice));
            self::assertSame('<!DOCTYPE html><p>alice only</p>', $this->body($alice));
            self::assertSame([], $alice->getResponse()->headers->getCookies());
            $bob->request('GET', '/artifacts/s/team-b/a/' . $theirs);
            self::assertSame(200, $this->code($bob));
            self::assertStringNotContainsString('alice only', $this->body($bob));
        }
        gc_collect_cycles();
        self::assertLessThan(self::SLACK_BYTES, memory_get_usage() - $baseline, 'memory grows with the requests');
    }
}
