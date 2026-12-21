<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Application;

use Nowo\ArtifactKitBundle\Domain\Port\ArtifactContentStoreInterface;
use Nowo\ArtifactKitBundle\Domain\Port\ArtifactRepositoryInterface;
use Nowo\ArtifactKitBundle\Domain\Port\DownloadGateInterface;
use Psr\Clock\ClockInterface;

use function array_diff;
use function array_values;
use function count;
use function end;
use function key;

/**
 * The daily command (contract 3.2 rule 5, 3.4, 5.2): `keep()` for every reference in use **first**, then expire what
 * this installation wrote more than 24 hours ago and no version uses, then the trash timer, then the gate rows whose
 * ticket ended. Stateless.
 */
final readonly class Maintenance
{
    /** References per page. */
    private const PAGE = 500;

    /**
     * Dependencies.
     */
    public function __construct(
        private ArtifactRepositoryInterface $artifacts,
        private ArtifactContentStoreInterface $store,
        private DownloadGateInterface $gate,
        private ArtifactOperations $operations,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Runs every step and returns the counts: kept, expired, purged, forgotten.
     *
     * @return array{kept: int, expired: int, purged: int, forgotten: int}
     */
    public function run(): array
    {
        $kept  = 0;
        $after = 0;
        do {
            $page = $this->artifacts->referencesAfter($after, self::PAGE);
            if ($page !== []) {
                $this->store->keep(array_values($page));
                $kept += count($page);
                end($page);
                $after = (int) key($page);
            }
        } while (count($page) === self::PAGE);

        $expired = 0;
        $before  = $this->clock->now()->modify('-24 hours');
        $cursor  = null;
        do {
            $written = $this->store->olderThan($before, $cursor);
            if ($written !== []) {
                $unused = array_values(array_diff($written, $this->artifacts->referencesInUse($written)));
                if ($unused !== []) {
                    $this->store->expire($unused);
                    $expired += count($unused);
                }
                $cursor = $written[count($written) - 1];
            }
        } while ($written !== []);

        $purged = $this->operations->purgeExpiredTrash();

        return ['kept' => $kept, 'expired' => $expired, 'purged' => $purged, 'forgotten' => $this->gate->forget($this->clock->now())];
    }
}
