<?php
declare(strict_types=1);

namespace RS\IndexPulse\Command;

use RS\IndexPulse\Service\QueueProcessor;
use RS\IndexPulse\Service\Diagnostics;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

#[AsCommand(name: 'indexpulse:queue:process', description: 'Process one batch or preview pending URLs')]
final class QueueProcessCommand extends Command
{
    public function __construct(private readonly SiteFinder $sites, private readonly QueueProcessor $worker, private readonly Diagnostics $diagnostics)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('site', InputArgument::REQUIRED, 'Site identifier');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview including waiting URLs');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $site = $this->sites->getSiteByIdentifier($input->getArgument('site'));
            $preview = $input->getOption('dry-run') || $site->getSettings()->get('indexPulse.dryRun', true) !== false;
            $success = false;
            try {
                $summary = $this->worker->process($site, $preview);
                $success = true;
            } finally {
                $this->diagnostics->noteRun($site, $preview, $success);
            }
            $output->writeln($summary, OutputInterface::OUTPUT_RAW);
        } catch (\Exception $exception) {
            $output->writeln('Error: ' . $exception->getMessage(), OutputInterface::OUTPUT_RAW);
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
