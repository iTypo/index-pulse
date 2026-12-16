<?php
declare(strict_types=1);

namespace RS\IndexPulse\Command;

use RS\IndexPulse\Service\IndexNowService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

#[AsCommand(name: 'indexpulse:submit', description: 'Validate or submit URLs for a TYPO3 site')]
final class SubmitCommand extends Command
{
    public function __construct(private readonly SiteFinder $sites, private readonly IndexNowService $service)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('site', InputArgument::REQUIRED, 'Site identifier')
            ->addArgument('urls', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'Absolute URLs')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Validate without sending');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $site = $this->sites->getSiteByIdentifier($input->getArgument('site'));
            $result = $this->service->submit($site, $input->getArgument('urls'), $input->getOption('dry-run'));
        } catch (\Exception $exception) {
            $output->writeln('Error: ' . $exception->getMessage(), OutputInterface::OUTPUT_RAW);
            return self::FAILURE;
        }
        $prefix = $result->status === null ? '' : 'HTTP ' . $result->status . ' - ';
        $output->writeln($prefix . $result->message() . ' | URLs: ' . count($result->urls));
        if ($result->status === null) {
            $output->writeln($result->urls, OutputInterface::OUTPUT_RAW);
        }
        return $result->successful() ? self::SUCCESS : self::FAILURE;
    }
}
