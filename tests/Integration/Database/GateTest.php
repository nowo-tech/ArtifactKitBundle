<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Tests\Integration\Database;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Artifact\DownloadClaim;
use Nowo\ArtifactKitBundle\Domain\Exception\DownloadRefusedException;
use Nowo\ArtifactKitBundle\Infrastructure\Dbal\DbalDownloadGate;
use Nowo\ArtifactKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Contract 4.6 and test plan 13: the limits of the gate, the place freed by leave() or by time (a killed worker),
 * forgetting, on the database of the run.
 */
final class GateTest extends KernelTestCase
{
    private DateTimeImmutable $now;

    #[Test]
    public function eachLimitRefusesWithItsReason(): void
    {
        $gate = $this->gate();
        // One ticket at a time.
        $place = $gate->enter($this->claim('bob', 'a1', 't1'));
        self::assertGreaterThan(0, $place);
        self::assertSame(DownloadRefusedException::TICKET, $this->refusal(fn (): int => $gate->enter($this->claim('bob', 'a1', 't1'))));
        self::assertFalse($gate->released('t1'));
        $gate->leave($place, $this->now);
        self::assertTrue($gate->released('t1'));
        self::assertFalse($gate->released('unknown'));
        // Per artifact: total 8 → 4 at once on one artifact.
        $gate->enter($this->claim('bob', 'a1', 't2'));
        $gate->enter($this->claim('carol', 'a1', 't3'));
        $gate->enter($this->claim('dave', 'a1', 't4'));
        $gate->enter($this->claim('erin', 'a1', 't5'));
        self::assertSame(DownloadRefusedException::ARTIFACT, $this->refusal(fn (): int => $gate->enter($this->claim('frank', 'a1', 't6'))));
        // Per person: 4.
        $gate->enter($this->claim('bob', 'a2', 't7'));
        $gate->enter($this->claim('bob', 'a3', 't8'));
        $gate->enter($this->claim('bob', 'a4', 't9'));
        self::assertSame(DownloadRefusedException::PERSON, $this->refusal(fn (): int => $gate->enter($this->claim('bob', 'a5', 't10'))));
        // Total: 8.
        $gate->enter($this->claim('carol', 'a6', 't11'));
        self::assertSame(DownloadRefusedException::TOTAL, $this->refusal(fn (): int => $gate->enter($this->claim('zoe', 'a7', 't12'))));
        // The starts of one ticket.
        self::assertFalse($gate->exhausted('t1', 3));
        self::assertTrue($gate->exhausted('t1', 1));
        self::assertSame(DownloadRefusedException::TICKET, $this->refusal(fn (): int => $gate->enter($this->claim('bob', 'a1', 't1', 1))));
        // A killed worker: the places free themselves after downloads.seconds + 30.
        $this->now = $this->now->modify('+91 seconds');
        self::assertGreaterThan(0, $gate->enter($this->claim('zoe', 'a7', 't12')));
        $gate->enter($this->claim('amy', 'a8', 't13'));
        self::assertSame(1, $gate->forgetSubject('person', 'zoe'));
        self::assertSame(0, $gate->forget($this->now));
        self::assertSame(1, $gate->forget($this->now->modify('+1 day')));
    }

    private function gate(): DbalDownloadGate
    {
        $this->boot([], ['memory_store' => true]);
        $this->now = new DateTimeImmutable('2026-12-21 10:00:00');

        return $this->service(DbalDownloadGate::class, DbalDownloadGate::class);
    }

    private function claim(string $person, string $artifact, string $ticket, int $maxStarts = 3): DownloadClaim
    {
        $until = $this->now->modify('+90 seconds');

        return new DownloadClaim('person', $person, $artifact, $ticket, $maxStarts, $this->now, $until, $until, 4, 4, 8);
    }

    /**
     * @param callable(): mixed $call
     */
    private function refusal(callable $call): string
    {
        try {
            $call();
        } catch (DownloadRefusedException $refused) {
            return $refused->limit;
        }

        return 'none';
    }
}
