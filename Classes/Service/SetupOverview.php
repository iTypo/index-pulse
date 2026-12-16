<?php
declare(strict_types=1);

namespace RS\IndexPulse\Service;

use Composer\InstalledVersions;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

final readonly class SetupOverview
{
    public function __construct(
        private ConnectionPool $pool,
        private SiteFinder $sites,
        private NewsTarget $targets,
    ) {}

    public static function storageIds(string $value): array
    {
        if (!preg_match('/^\s*[1-9][0-9]*(?:\s*,\s*[1-9][0-9]*)*\s*$/D', $value)) {
            return [];
        }
        return array_values(array_unique(array_map('intval', explode(',', $value))));
    }

    private function pageName(Site $site, int $pid): ?string
    {
        if ($pid < 1) {
            return null;
        }
        try {
            if ($this->sites->getSiteByPageId($pid)->getIdentifier() !== $site->getIdentifier()) {
                return null;
            }
            $title = $this->pool->getConnectionForTable('pages')
                ->select(['title'], 'pages', ['uid' => $pid, 'deleted' => 0])->fetchOne();
            return $title === false ? null : $title . ' [' . $pid . ']';
        } catch (\Throwable) {
            return null;
        }
    }

    public function news(Site $site, array $labels, bool $automatic): array
    {
        $settings = $site->getSettings();
        $report = ['rows' => [], 'options' => [], 'message' => $labels['newsMissing'], 'version' => ''];
        if (!ExtensionManagementUtility::isLoaded('news')) {
            return $report;
        }
        if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled('georgringer/news')) {
            $report['version'] = InstalledVersions::getPrettyVersion('georgringer/news') ?? '';
        }
        if ($settings->get('indexPulse.news.enabled', false) !== true) {
            $report['message'] = $labels['newsOff'];
            return $report;
        }
        $ids = self::storageIds((string)$settings->get('indexPulse.news.storagePids', ''));
        $detail = (int)$settings->get('indexPulse.news.detailPid', 0);
        $list = (int)$settings->get('indexPulse.news.listPid', 0);
        $notify = $settings->get('indexPulse.news.notifyListPage', true) === true;
        $valid = $ids !== [];
        $pages = [];
        foreach ($ids as $pid) {
            $title = $this->pageName($site, $pid);
            $valid = $valid && $title !== null;
            $pages[] = $title ?? ('[' . $pid . '] ' . $labels['checkPid']);
        }
        $report['options'][] = ['name' => $labels['storage'], 'value' => implode(', ', $pages) ?: $labels['checkPid']];
        foreach (['detailPage' => $detail, 'listPage' => $list] as $name => $pid) {
            $title = $this->pageName($site, $pid);
            $optional = $name === 'listPage' && !$notify;
            $valid = $valid && ($optional || $title !== null);
            $report['options'][] = ['name' => $labels[$name],
                'value' => $title ?? ($optional ? '—' : '[' . $pid . '] ' . $labels['checkPid'])];
        }
        $report['options'][] = ['name' => $labels['notifyList'], 'value' => $labels[$notify ? 'on' : 'off']];
        if (!$valid || !$automatic) {
            $report['message'] = $labels[$valid ? 'needAuto' : 'checkPid'];
            return $report;
        }
        $report['message'] = $labels['newsEmpty'];
        try {
            $db = $this->pool->getConnectionForTable(NewsTarget::TABLE);
            $records = $db->executeQuery(
                'SELECT uid,title FROM tx_news_domain_model_news WHERE pid IN (' . implode(',', $ids) . ')'
                . ' AND deleted = 0 AND t3ver_wsid = 0 ORDER BY uid DESC LIMIT 20'
            )->fetchAllAssociative();
        } catch (\Throwable) {
            $report['message'] = $labels['newsSchema'];
            return $report;
        }
        $links = [];
        foreach ($records as $record) {
            $uid = (int)$record['uid'];
            $row = ['uid' => $uid, 'title' => $record['title'], 'url' => '', 'reason' => $labels['notEligible']];
            try {
                $targets = $this->targets->resolve($uid);
                foreach ($targets as $name => [$owner, $url]) {
                    if ($owner->getIdentifier() !== $site->getIdentifier()) {
                        continue;
                    }
                    if ($name === 'detail') {
                        $row['url'] = $url;
                    } elseif ($name === 'list') {
                        $links[$url] = $url;
                        $row['reason'] = $labels['routeMissing'];
                    }
                }
            } catch (\Throwable) {
                $row['reason'] = $labels['routeError'];
            }
            $report['rows'][] = $row;
        }
        $report['lists'] = array_values($links);
        $report['routed'] = count(array_filter(array_column($report['rows'], 'url')));
        $report['total'] = count($records);
        return $report;
    }
}
