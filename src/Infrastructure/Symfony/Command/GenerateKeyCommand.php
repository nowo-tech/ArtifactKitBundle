<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function base64_encode;
use function random_bytes;

/**
 * `nowo:artifact-kit:generate-key`: prints a new ticket key (base64 of 32 random bytes) for
 * `ARTIFACT_KIT_TICKET_KEY`. To rotate: move the current value to `ARTIFACT_KIT_TICKET_KEY_PREVIOUS` first.
 */
final class GenerateKeyCommand extends Command
{
    /**
     * {@inheritDoc}
     */
    protected function configure(): void
    {
        $this->setDescription('Prints a new ticket key for ARTIFACT_KIT_TICKET_KEY (keep it in the environment only).');
    }

    /**
     * {@inheritDoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(base64_encode(random_bytes(32)));

        return Command::SUCCESS;
    }
}
