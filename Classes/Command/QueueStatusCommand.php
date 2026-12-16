<?php
declare(strict_types=1);

namespace RS\IndexPulse\Command;

use RS\IndexPulse\Domain\Repository\QueueRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface};
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

#[AsCommand(name: 'indexpulse:queue:status', description: 'Count queue entries by state')]
final class QueueStatusCommand extends Command
{
    public function __construct(private readonly SiteFinder $sites, private readonly QueueRepository $worker)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('site', InputArgument::REQUIRED, 'Site identifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $site = $this->sites->getSiteByIdentifier($input->getArgument('site'));
            $output->writeln(json_encode($this->worker->counts($site->getIdentifier()), JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } catch (\Exception $exception) {
            $output->writeln('Error: ' . $exception->getMessage(), OutputInterface::OUTPUT_RAW);
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
