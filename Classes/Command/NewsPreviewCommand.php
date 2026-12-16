<?php
declare(strict_types=1);

namespace RS\IndexPulse\Command;

use RS\IndexPulse\Service\NewsTarget;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface};
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

#[AsCommand(name: 'indexpulse:news:preview', description: 'Inspect routed news URLs without queueing or sending')]
final class NewsPreviewCommand extends Command
{
    public function __construct(
        private readonly SiteFinder $sites,
        private readonly ConnectionPool $pool,
        private readonly NewsTarget $targets,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('site', InputArgument::REQUIRED, 'Site identifier')
            ->addArgument('uid', InputArgument::OPTIONAL, 'News UID, defaults to the latest 20 records per storage PID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!ExtensionManagementUtility::isLoaded('news')) {
            $output->writeln('EXT:news is not installed.');
            return self::FAILURE;
        }
        $site = $this->sites->getSiteByIdentifier($input->getArgument('site'));
        $settings = $site->getSettings();
        $storage = (string)$settings->get('indexPulse.news.storagePids', '');
        $output->writeln(sprintf('PREVIEW | storage %s | detail %d | list %d', $storage,
            $settings->get('indexPulse.news.detailPid', 0), $settings->get('indexPulse.news.listPid', 0)));
        if (!$settings->get('indexPulse.news.enabled', false) || trim($storage) === '') {
            $output->writeln('Check news settings.');
            return self::FAILURE;
        }
        $db = $this->pool->getConnectionForTable(NewsTarget::TABLE);
        $found = 0;
        foreach (array_unique(array_map('intval', explode(',', $storage))) as $pid) {
            if ($pid < 1) {
                continue;
            }
            $where = ['pid' => $pid, 'deleted' => 0, 't3ver_wsid' => 0];
            if ($input->getArgument('uid') !== null) {
                $where['uid'] = (int)$input->getArgument('uid');
            }
            $rows = $db->select(['uid'], NewsTarget::TABLE, $where, [], ['uid' => 'DESC'], 20);
            foreach ($rows->fetchFirstColumn() as $uid) {
                $targets = $this->targets->resolve((int)$uid);
                if (!$targets) {
                    $output->writeln('#' . $uid . ' skipped: check visibility, site and settings');
                }
                foreach ($targets as $name => [$owner, $url]) {
                    if ($owner->getIdentifier() === $site->getIdentifier()) {
                        $output->writeln('#' . $uid . ' ' . $name . ' ' . $url, OutputInterface::OUTPUT_RAW);
                        $found += (int)($name === 'detail');
                    }
                }
            }
        }
        if (!$found) {
            $output->writeln('No detail URL. Check records, path_segment, detail page and route enhancer.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
