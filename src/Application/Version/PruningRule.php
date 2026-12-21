<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application\Version;

use DateTimeImmutable;
use Nowo\ArtifactKitBundle\Domain\Artifact\VersionRecord;

use function array_slice;
use function count;
use function in_array;
use function rsort;
use function usort;

/**
 * Which old versions go (contract 3.3, deviation 1 of the design, accepted in ZOG-v):
 *
 * 1. A version that **was the current one** for 24 hours or more is protected for 90 days after it was replaced,
 *    whoever made it.
 * 2. Of the others, 50 stay. The first to go: made with a token, then the shortest time as current. The 10 newest never
 *    go, and none goes in the transaction that replaces it. The current version never goes.
 *
 * So an artifact holds about 141 versions at most and no publish is ever refused for the count. Pure and stateless.
 */
final readonly class PruningRule
{
    /** Seconds as current that protect a version (24 hours). */
    public const STABLE_SECONDS = 86400;

    /** Days a stable version stays after it was replaced. */
    public const STABLE_DAYS = 90;

    /** Unprotected versions that stay. */
    public const KEEP_OTHERS = 50;

    /** Newest versions that never go. */
    public const KEEP_NEWEST = 10;

    /**
     * The versions to delete now.
     *
     * @param list<VersionRecord> $versions every version of the artifact, after this transaction's insert and replace
     * @param int|null $replacedNow the number this transaction replaced (never pruned now)
     *
     * @return list<VersionRecord>
     */
    public function prune(array $versions, ?int $replacedNow, DateTimeImmutable $now): array
    {
        $numbers = [];
        foreach ($versions as $version) {
            $numbers[] = $version->number;
        }
        rsort($numbers);
        $newest     = array_slice($numbers, 0, self::KEEP_NEWEST);
        $stableFrom = $now->getTimestamp() - self::STABLE_DAYS * 86400;

        $others = [];
        foreach ($versions as $version) {
            if ($version->replacedAt === null) {
                continue;
            }
            $stable = $version->secondsCurrent($now) >= self::STABLE_SECONDS && $version->replacedAt->getTimestamp() > $stableFrom;
            if (!$stable) {
                $others[] = $version;
            }
        }
        $excess = count($others) - self::KEEP_OTHERS;
        if ($excess <= 0) {
            return [];
        }
        $removable = [];
        foreach ($others as $version) {
            if ($version->number !== $replacedNow && !in_array($version->number, $newest, true)) {
                $removable[] = $version;
            }
        }
        usort($removable, static fn (VersionRecord $a, VersionRecord $b): int => [$a->byToken() ? 0 : 1, $a->secondsCurrent($now), $a->number] <=> [$b->byToken() ? 0 : 1, $b->secondsCurrent($now), $b->number]);

        return array_slice($removable, 0, $excess);
    }
}
