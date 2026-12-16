<?php
declare(strict_types=1);

namespace RS\IndexPulse\Command;

use RS\IndexPulse\Service\QueueService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface};
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

#[AsCommand(name: 'indexpulse:queue:add', description: 'Add or refresh URLs without submitting them')]
final class QueueAddCommand extends Command
{
    public function __construct(private readonly SiteFinder $sites, private readonly QueueService $worker)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('site', InputArgument::REQUIRED, 'Site identifier');
        $this->addArgument('urls', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'Absolute URLs');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $site = $this->sites->getSiteByIdentifier($input->getArgument('site'));
            $output->writeln($this->worker->add($site, $input->getArgument('urls')), OutputInterface::OUTPUT_RAW);
        } catch (\Exception $exception) {
            $output->writeln('Error: ' . $exception->getMessage(), OutputInterface::OUTPUT_RAW);
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
