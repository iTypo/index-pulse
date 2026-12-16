<?php
declare(strict_types=1);

namespace RS\IndexPulse\Command;

use RS\IndexPulse\SiteKey;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

#[AsCommand(name: 'indexpulse:status', description: 'List sites and IndexNow key URLs without sending data')]
final class StatusCommand extends Command
{
    public function __construct(private readonly SiteFinder $sites, private readonly SiteKey $keys)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach ($this->sites->getAllSites() as $site) {
            $id = $site->getIdentifier();
            $base = $site->getBase();
            $status = 'disabled';
            if ($site->getSettings()->get('indexPulse.enabled', false)) {
                $status = $base->getHost() && in_array($base->getScheme(), ['http', 'https'], true)
                    && trim($base->getPath(), '/') === ''
                    ? (string)$base->withPath('/' . $this->keys->forSite($id) . '.txt')
                    : 'requires an absolute domain root base';
            }
            $output->writeln($id . ' | ' . $base . ' | ' . $status, OutputInterface::OUTPUT_RAW);
        }
        return Command::SUCCESS;
    }
}
