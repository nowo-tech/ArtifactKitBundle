<?php

declare(strict_types=1);

namespace Nowo\ArtifactKitBundle\Infrastructure\Symfony\Command;

use JsonException;
use Nowo\ArtifactKitBundle\Application\PersonalData;
use Nowo\ArtifactKitBundle\Domain\Model\ArtifactSubject;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function base64_encode;
use function in_array;
use function is_string;
use function json_encode;
use function sprintf;

use const DATE_ATOM;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * `nowo:artifact-kit:personal-data export|erase <personKey>` (contract 3.5). Export prints one JSON line per version
 * the person published (title, dates, numbers, the bytes in base64). Erase removes the person from authors, creators,
 * "deleted by", "blocked by" and token labels; the artifacts stay, shown with "Unknown person" (O4). StorageKit's own export
 * and eraser must run too. Hosts usually call {@see PersonalData} from their own GDPR flow instead.
 */
final class PersonalDataCommand extends Command
{
    /**
     * @param PersonalData $personalData export and erasure
     */
    public function __construct(private readonly PersonalData $personalData)
    {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    protected function configure(): void
    {
        $this
            ->setDescription('Exports (JSON lines) or erases the personal data of a person key.')
            ->addArgument('action', InputArgument::REQUIRED, 'export or erase')
            ->addArgument('person', InputArgument::REQUIRED, 'The person key')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Needed to erase');
    }

    /**
     * {@inheritDoc}
     *
     * @throws JsonException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $action = $input->getArgument('action');
        $person = $input->getArgument('person');
        if (!is_string($action) || !in_array($action, ['export', 'erase'], true) || !is_string($person) || !ArtifactSubject::isKey($person)) {
            $output->writeln('<error>Usage: nowo:artifact-kit:personal-data export|erase <personKey></error>');

            return Command::INVALID;
        }
        if ($action === 'erase') {
            if (!$input->getOption('force')) {
                $output->writeln('<error>Add --force to erase.</error>');

                return Command::INVALID;
            }
            $output->writeln(sprintf('%d record(s) changed.', $this->personalData->erase($person)));

            return Command::SUCCESS;
        }
        foreach ($this->personalData->export($person) as $version) {
            $output->writeln(json_encode([
                'artifact' => $version->artifactId,
                'title'    => $version->title,
                'version'  => $version->number,
                'kind'     => $version->kind->value,
                'created'  => $version->createdAt->format(DATE_ATOM),
                'base64'   => base64_encode($version->bytes),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return Command::SUCCESS;
    }
}
