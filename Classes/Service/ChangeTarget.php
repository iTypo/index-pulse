<?php
declare(strict_types=1);

namespace RS\IndexPulse\Service;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

final readonly class ChangeTarget
{
    public function __construct(private ConnectionPool $pool, private SiteFinder $sites) {}

    private function record(string $table, int $uid): array
    {
        return $this->pool->getConnectionForTable($table)
            ->select(['*'], $table, ['uid' => $uid])->fetchAssociative() ?: [];
    }

    public function resolve(string $table, int $uid, ?int $pageLanguage = null): ?array
    {
        if ($uid < 1 || !in_array($table, ['pages', 'tt_content'], true)) {
            return null;
        }
        $now = time();
        $row = $this->record($table, $uid);
        if (!$row || !PageVisibility::visible($row, $now)) {
            return null;
        }
        $language = (int)$row['sys_language_uid'];
        if ($language < 0) {
            return null;
        }
        $pageId = $table === 'tt_content' ? (int)$row['pid']
            : ($language === 0 ? $uid : (int)$row['l10n_parent']);
        if ($pageLanguage !== null) {
            $pageId = $uid;
            $language = $pageLanguage;
        }
        if ($pageId < 1) {
            return null;
        }
        try {
            $site = $this->sites->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            return null;
        }
        $settings = $site->getSettings();
        if ($settings->get('indexPulse.automatic', false) !== true
            || $settings->get('indexPulse.enabled', false) !== true
            || $settings->get('indexPulse.queue.enabled', true) !== true) {
            return null;
        }
        $lang = $site->getLanguageById($language);
        if (!$lang->enabled()) {
            return null;
        }
        $page = $this->record('pages', $pageId);
        if (!PageVisibility::indexable($page, $now)) {
            return null;
        }
        if ($language > 0) {
            $translated = $table === 'pages' && $pageLanguage === null ? $row : $this->pool->getConnectionForTable('pages')
                ->select(['*'], 'pages', [
                    'l10n_parent' => $pageId, 'sys_language_uid' => $language,
                    'deleted' => 0, 't3ver_wsid' => 0,
                ])->fetchAssociative();
            if (!$translated || !PageVisibility::indexable($translated, $now)) {
                return null;
            }
        }
        $ancestor = $page;
        $seen = [];
        while ((int)$ancestor['uid'] !== $site->getRootPageId()) {
            $parent = (int)$ancestor['pid'];
            if ($parent < 1 || isset($seen[$parent])) {
                return null;
            }
            $seen[$parent] = true;
            $ancestor = $this->record('pages', $parent);
            if (!$ancestor || !PageVisibility::visible($ancestor, $now)) {
                return null;
            }
        }
        $uri = $site->getRouter()->generateUri($pageId, ['_language' => $lang]);
        if ($uri->getQuery() !== '' || $uri->getHost() !== $site->getBase()->getHost()) {
            return null;
        }
        return [$site, (string)$uri];
    }
}
