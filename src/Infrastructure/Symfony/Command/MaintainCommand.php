<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Command;

use Nowo\ArtifactKitBundle\Application\Maintenance;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * `nowo:artifact-kit:maintain`, daily (contract 5.2, 3.4, 4.6): `keep()` for every reference in use, then expire what
 * this installation stored more than 24 hours ago and no version uses, purge the trash that `trash_days` allows (never
 * a blocked artifact), and forget the open reads whose ticket ended.
 */
final class MaintainCommand extends Command
{
    /**
     * @param Maintenance $maintenance the daily work
     */
    public function __construct(private readonly Maintenance $maintenance)
    {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    protected function configure(): void
    {
        $this->setDescription('Daily maintenance: keep references in use, expire unused stored bytes, purge the expired trash, forget ended reads.');
    }

    /**
     * {@inheritDoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $done = $this->maintenance->run();
        $output->writeln(sprintf('kept %d, expired %d, purged %d, forgotten %d', $done['kept'], $done['expired'], $done['purged'], $done['forgotten']));

        return Command::SUCCESS;
    }
}
