<?php
declare(strict_types=1);

namespace RS\IndexPulse\Service;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

final readonly class NewsTarget
{
    public const TABLE = 'tx_news_domain_model_news';

    public function __construct(
        private ConnectionPool $pool,
        private SiteFinder $sites,
        private ChangeTarget $pages,
    ) {}

    public static function eligible(array $row, string $storage, int $now): bool
    {
        $pids = array_map('trim', explode(',', $storage));
        return (int)($row['pid'] ?? 0) > 0
            && in_array((string)$row['pid'], $pids, true)
            && (int)($row['type'] ?? -1) === 0
            && (int)($row['sys_language_uid'] ?? -1) >= 0
            && empty($row['no_index'])
            && empty($row['exclude_from_search'])
            && PageVisibility::visible($row, $now);
    }

    public static function arguments(int $uid): array
    {
        return ['tx_news_pi1' => ['controller' => 'News', 'action' => 'detail', 'news' => $uid]];
    }

    public function resolve(int $uid): array
    {
        if ($uid < 1 || !ExtensionManagementUtility::isLoaded('news')) {
            return [];
        }
        $record = $this->pool->getConnectionForTable(self::TABLE)
            ->select(['*'], self::TABLE, ['uid' => $uid])->fetchAssociative();
        if (!$record || (int)$record['pid'] < 1) {
            return [];
        }
        $site = $this->sites->getSiteByPageId((int)$record['pid']);
        $settings = $site->getSettings();
        if ($settings->get('indexPulse.news.enabled', false) !== true
            || !self::eligible($record, (string)$settings->get('indexPulse.news.storagePids', ''), time())) {
            return [];
        }
        $language = (int)$record['sys_language_uid'];
        $detail = (int)$settings->get('indexPulse.news.detailPid', 0);
        $list = (int)$settings->get('indexPulse.news.listPid', 0);
        $result = [];
        if ($list > 0 && $settings->get('indexPulse.news.notifyListPage', true) === true) {
            $page = $this->pages->resolve('pages', $list, $language);
            if ($page && $page[0]->getIdentifier() === $site->getIdentifier()) {
                $result['list'] = $page;
            }
        }
        $page = $this->pages->resolve('pages', $detail, $language);
        if (!$page || $page[0]->getIdentifier() !== $site->getIdentifier()
            || trim((string)($record['path_segment'] ?? '')) === '') {
            return $result;
        }
        $parentField = $GLOBALS['TCA'][self::TABLE]['ctrl']['transOrigPointerField'] ?? 'l10n_parent';
        $newsId = $language > 0 ? (int)($record[$parentField] ?? 0) : $uid;
        if ($newsId < 1) {
            return $result;
        }
        $args = self::arguments($newsId);
        $args['_language'] = $site->getLanguageById($language);
        $uri = $site->getRouter()->generateUri($detail, $args);
        $base = $site->getBase();
        if ($uri->getQuery() === '' && $uri->getFragment() === ''
            && $uri->getAuthority() === $base->getAuthority() && $uri->getScheme() === $base->getScheme()
            && rtrim((string)$uri, '/') !== rtrim($page[1], '/')) {
            $result['detail'] = [$site, (string)$uri];
        }
        return $result;
    }
}
