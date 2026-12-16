<?php
declare(strict_types=1);

namespace RS\IndexPulse\Command;

use RS\IndexPulse\Domain\Repository\SubmissionLog;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

#[AsCommand(name: 'indexpulse:log', description: 'Show site submission history in UTC or explicitly prune old entries')]
final class LogCommand extends Command
{
    public function __construct(private readonly SiteFinder $sites, private readonly SubmissionLog $log)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('site', InputArgument::REQUIRED, 'Site identifier')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Number of batches (1-100)', '20')
            ->addOption('paths', null, InputOption::VALUE_NONE, 'Include submitted paths without query strings')
            ->addOption('prune-days', null, InputOption::VALUE_REQUIRED, 'Delete history older than this many days');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $site = $this->sites->getSiteByIdentifier($input->getArgument('site'))->getIdentifier();
        $days = $input->getOption('prune-days');
        if ($days !== null) {
            if (!ctype_digit((string)$days)) {
                throw new \InvalidArgumentException('Expected an integer number of days.');
            }
            $output->writeln('Deleted batches: ' . $this->log->prune($site, (int)$days));
            return self::SUCCESS;
        }
        $rows = $this->log->recent($site, (int)$input->getOption('limit'));
        if (!$rows) {
            $output->writeln('No submission history for ' . $site, OutputInterface::OUTPUT_RAW);
        }
        foreach ($rows as $row) {
            $output->writeln(sprintf('%s UTC | %s | %s | HTTP %s | URLs: %d | %d ms | %s',
                gmdate('Y-m-d H:i:s', (int)$row['submitted_at']), $row['channel'], $row['outcome'],
                $row['http_status'] ?: '-', $row['url_count'], $row['duration_ms'], $row['detail']
            ), OutputInterface::OUTPUT_RAW);
            if ($input->getOption('paths')) {
                $output->writeln(json_decode($row['url_paths'], true, 512, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
            }
        }
        return self::SUCCESS;
    }
}
