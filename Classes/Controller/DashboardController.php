<?php
declare(strict_types=1);

namespace RS\IndexPulse\Controller;

use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use RS\IndexPulse\Domain\Repository\QueueRepository;
use RS\IndexPulse\Service\{DashboardData, QueueService, SetupOverview};
use RS\IndexPulse\Service\Diagnostics;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Site\SiteFinder;

final readonly class DashboardController
{
    private const TABS = ['dashboard', 'queue', 'history', 'submit', 'diagnostics', 'setup'];
    private const STATES = ['ready', 'waiting', 'leased', 'failed'];

    public function __construct(
        private ModuleTemplateFactory $templates,
        private SiteFinder $sites,
        private UriBuilder $uris,
        private DashboardData $data,
        private QueueRepository $repository,
        private QueueService $queue,
        private Diagnostics $diagnostics,
        private SetupOverview $overview,
    ) {}

    private function link(array $params): string
    {
        return (string)$this->uris->buildUriFromRoute('site_indexpulse', $params);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->templates->create($request);
        $view->setTitle('IndexPulse');
        $labels = [];
        foreach (explode(' ', 'dashboard queue history submit diagnostics ready waiting leased failed received pending errors test all status settings auto delay size retries key open empty hint days on off next previous remove retry add input help invalid saved stale confirm due attempts source duration nosite enabled paths chartNote manual disabled nositeQueue queueEnabled minute minutes actions noResponse noResults allTime batchHint testMode keyGenerated keyReady notAvailable anonymous validKey mismatch protectedKey missingFile redirected unreachable requestFailed noClient unsupportedHost noAddress notChecked checkNow checkNote previewRun liveRun completed runFailed noRun runNote dateFormat dueFormat timeZone invalidZone overdueWarning setup welcome intro openSites installed setName setHint setUnknown enableHint autoHint keyHint runHint liveHint newsTitle optional newsMissing newsOff newsHelp storage detailPage listPage notifyList checkPid needAuto newsEmpty newsSchema notEligible routeMissing routeError newsPreview previewHelp routed article listUrls goDiagnostics') as $id) {
            $labels[$id] = $GLOBALS['LANG']->sL('LLL:EXT:index_pulse/Resources/Private/Language/module.xlf:' . $id);
        }
        $view->assign('t', $labels);
        $q = $request->getQueryParams();
        $sites = [];
        foreach ($this->sites->getAllSites() as $candidate) {
            $sites[$candidate->getIdentifier()] = $candidate;
        }
        if (!$sites) {
            return $view->renderResponse('Dashboard');
        }
        if (isset($q['ipSite']) && !isset($sites[(string)$q['ipSite']])) {
            return (new \TYPO3\CMS\Core\Http\Response())->withStatus(404);
        }
        $site = $sites[(string)($q['ipSite'] ?? '')] ?? reset($sites);
        $id = $site->getIdentifier();
        $enabled = $site->getSettings()->get('indexPulse.enabled', false) === true;
        $tab = in_array($q['tab'] ?? '', self::TABS, true) ? $q['tab'] : ($enabled ? 'dashboard' : 'setup');
        $filter = in_array($q['stage'] ?? '', self::STATES, true) ? $q['stage'] : '';
        $days = in_array((int)($q['days'] ?? 0), [7, 30, 90], true) ? (int)$q['days'] : 30;
        $page = max(0, min(100000, (int)($q['p'] ?? 0)));
        $results = ['received', 'pending', 'errors'];
        $result = in_array($q['result'] ?? '', $results, true) ? $q['result'] : '';
        $range = $tab === 'history' && empty($q['range']) ? 0 : $days;
        $base = ['result' => $result, 'range' => $range, 'ipSite' => $id, 'tab' => $tab, 'stage' => $filter, 'days' => $days, 'p' => $page];
        $action = $this->link($base);
        $token = hash_hmac('sha256', 'indexpulse/backend/' . $id . '/' . $GLOBALS['BE_USER']->getSession()->getIdentifier(),
            $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey']);
        $settings = $site->getSettings();
        $dry = $settings->get('indexPulse.dryRun', true) !== false;
        $queueEnabled = $settings->get('indexPulse.queue.enabled', true) === true;
        $active = $enabled && $queueEnabled;
        $configuredZone = trim((string)$settings->get('indexPulse.timeZone', ''));
        $zoneError = false;
        try {
            $zone = new \DateTimeZone($configuredZone ?: date_default_timezone_get());
        } catch (\Exception) {
            $zone = new \DateTimeZone('UTC');
            $zoneError = true;
        }
        $zoneName = $zone->getName();
        $warnAfter = (int)$settings->get('indexPulse.queue.warnAfterMinutes', 15);
        $overdue = $tab !== 'setup' && $active && !$dry && $warnAfter > 0 && Diagnostics::overdue(
            $this->data->oldestReady($id), $this->diagnostics->lastLive($id), $warnAfter, time()
        );
        $notice = in_array($q['notice'] ?? '', ['saved', 'stale'], true) ? $labels[$q['notice']] : '';
        $invalid = false;
        $input = '';
        if ($request->getMethod() === 'POST') {
            $post = (array)$request->getParsedBody();
            if (!hash_equals($token, (string)($post['csrf'] ?? ''))) {
                return (new \TYPO3\CMS\Core\Http\Response())->withStatus(403);
            }
            $op = $post['op'] ?? '';
            try {
                if ($tab === 'diagnostics' && $op === 'check') {
                    $this->diagnostics->check($site);
                    return new RedirectResponse($action, 303);
                }
                if ($tab === 'submit' && $op === 'add') {
                    if (!$active) {
                        throw new \InvalidArgumentException();
                    }
                    $input = (string)($post['urls'] ?? '');
                    $this->queue->add($site, DashboardData::parseInput($input));
                    return new RedirectResponse($this->link(['ipSite' => $id, 'tab' => 'queue', 'notice' => 'saved']), 303);
                }
                if ($tab === 'queue' && ($op === 'retry' || ($op === 'remove' && isset($post['confirm'])))) {
                    $changed = $this->data->change($id, (int)$post['uid'], (string)$post['revision'], $op === 'remove');
                    return new RedirectResponse($this->link($base + ['notice' => $changed ? 'saved' : 'stale']), 303);
                }
                $invalid = true;
            } catch (\InvalidArgumentException) {
                $invalid = true;
            }
        }
        $tabs = $choices = $filters = $periods = [];
        foreach (self::TABS as $item) {
            $tabs[] = ['label' => $labels[$item], 'active' => $item === $tab,
                'url' => $this->link(['ipSite' => $id, 'tab' => $item, 'days' => $days])];
        }
        foreach ($sites as $other) {
            $choices[] = ['label' => $other->getIdentifier() . ' · ' . $other->getBase()->getHost(),
                'url' => $this->link(['ipSite' => $other->getIdentifier(), 'tab' => $tab])];
        }
        foreach (array_merge([''], self::STATES) as $state) {
            $filters[] = ['label' => $labels[$state ?: 'all'], 'active' => $state === $filter,
                'url' => $this->link(['ipSite' => $id, 'tab' => 'queue', 'stage' => $state])];
        }
        foreach ([7, 30, 90] as $span) {
            $periods[] = ['days' => $span, 'active' => $days === $span, 'url' => $this->link(['days' => $span] + $base)];
        }
        $historyLinks = $resultFilters = $ranges = [];
        foreach (array_merge([''], $results) as $type) {
            $historyLinks[$type] = $this->link([
                'ipSite' => $id, 'tab' => 'history', 'result' => $type, 'range' => $range, 'days' => $days,
            ]);
            $resultFilters[] = ['label' => $labels[$type ?: 'all'], 'active' => $result === $type,
                'url' => $historyLinks[$type]];
        }
        foreach ([0, 7, 30, 90] as $span) {
            $ranges[] = ['label' => $span ? $span . ' ' . $labels['days'] : $labels['allTime'],
                'active' => $range === $span, 'url' => $this->link(['range' => $span, 'days' => $span ?: 30, 'p' => 0] + $base)];
        }
        $delay = max(0, (int)$settings->get('indexPulse.queue.delay', 300));
        $duration = $delay && $delay % 60 === 0
            ? intdiv($delay, 60) . ' ' . $labels[$delay === 60 ? 'minute' : 'minutes']
            : $delay . ' s';
        $options = [
            ['label' => $labels['enabled'], 'value' => $labels[$enabled ? 'on' : 'off']],
            ['label' => $labels['queueEnabled'], 'value' => $labels[$queueEnabled ? 'on' : 'off']],
            ['label' => $labels['auto'], 'value' => $labels[$active && $settings->get('indexPulse.automatic', false) ? 'on' : 'off']],
            ['label' => $labels['delay'], 'value' => $duration],
            ['label' => $labels['size'], 'value' => $settings->get('indexPulse.queue.batchSize', 100)],
            ['label' => $labels['retries'], 'value' => $settings->get('indexPulse.queue.maxRetries', 5)],
        ];
        foreach ($options as $index => $option) {
            $options[$index]['state'] = $index > 2 ? '' : ($option['value'] === $labels['on'] ? 'on' : 'off');
        }
        $options[] = ['label' => $labels['timeZone'], 'value' => $zoneName, 'state' => ''];
        $uri = $site->getBase();
        $host = $uri->getHost() ?: (string)$uri;
        $example = rtrim((string)$uri, '/') . '/';
        $showChecks = in_array($tab, ['diagnostics', 'setup'], true);
        $keyUrl = $showChecks ? $this->diagnostics->keyUrl($site) : '';
        $checks = $showChecks ? $this->diagnostics->report($site, $keyUrl, $labels, $zone) : [];
        if ($tab === 'setup') {
            $direct = in_array('itypo/index-pulse', $site->getSets(), true);
            $automatic = $active && $settings->get('indexPulse.automatic', false) === true;
            $hasNews = \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::isLoaded('news');
            $newsEnabled = $hasNews && $settings->get('indexPulse.news.enabled', false) === true;
            $steps = [
                ['title' => $labels['installed'], 'color' => 'green', 'value' => $labels['keyReady']],
                ['title' => $labels['setName'], 'color' => $direct ? 'green' : 'gray',
                    'value' => $direct ? 'itypo/index-pulse' : $labels['setUnknown'], 'hint' => $labels['setHint']],
                ['title' => 'IndexPulse', 'color' => $enabled ? 'green' : 'gray',
                    'value' => $labels[$enabled ? 'on' : 'off'], 'hint' => $labels['enableHint']],
                ['title' => $labels['queueEnabled'], 'color' => $active ? 'green' : 'gray',
                    'value' => $labels[$active ? 'on' : 'off']],
                ['title' => $labels['auto'], 'color' => $automatic ? 'green' : 'gray',
                    'value' => $labels[$automatic ? 'on' : 'off'], 'hint' => $labels['autoHint']],
            ];
            foreach ($checks as $check) {
                $steps[] = $check + ['hint' => $check['title'] === $labels['anonymous'] ? $labels['keyHint'] : ''];
            }
            $steps[] = ['title' => $labels['newsTitle'] . ' · ' . $labels['optional'],
                'color' => $newsEnabled ? 'green' : 'gray', 'value' => $labels[$newsEnabled ? 'on' : 'off'],
                'hint' => $labels[$hasNews ? 'newsHelp' : 'newsMissing']];
            $siteUrl = (string)$this->uris->buildUriFromRoute('site_configuration');
            $diagnosticsUrl = $this->link(['ipSite' => $id, 'tab' => 'diagnostics']);
            $previewCommand = 'vendor/bin/typo3 indexpulse:queue:process ' . escapeshellarg($id) . ' --dry-run';
            $view->assignMultiple(compact('id', 'host', 'tab', 'tabs', 'choices', 'steps', 'active', 'dry',
                'siteUrl', 'diagnosticsUrl', 'previewCommand', 'zoneError'));
            return $view->renderResponse('Dashboard');
        }
        $news = $tab === 'diagnostics'
            ? $this->overview->news($site, $labels, $active && $settings->get('indexPulse.automatic', false) === true)
            : [];
        $limit = $tab === 'dashboard' ? 5 : 20;
        $rows = match ($tab) {
            'dashboard' => $this->data->queue($id, '', 0, $limit),
            'queue' => $this->data->queue($id, $filter, $page, $limit),
            'history' => $this->data->history($id, $page, $limit, $result, $range, $zone),
            default => [],
        };
        $next = count($rows) > $limit && $tab !== 'dashboard' ? $this->link(['p' => $page + 1] + $base) : '';
        $prev = $page > 0 ? $this->link(['p' => $page - 1] + $base) : '';
        $rows = array_slice($rows, 0, $limit);
        foreach ($rows as &$row) {
            if (isset($row['stage'])) {
                $row['label'] = $labels[$row['stage']];
                $row['due'] = (new \DateTimeImmutable('@' . (int)$row['due_at']))->setTimezone($zone)->format($labels['dueFormat']);
                $row['canRetry'] = in_array($row['stage'], ['waiting', 'failed'], true);
                $row['http'] = (int)$row['last_http'] ?: ((int)$row['attempts'] ? $labels['noResponse'] : '—');
                $row['editable'] = $row['stage'] !== 'leased';
            } else {
                $row['http'] = (int)$row['http_status'] ?: $labels['noResponse'];
                $row['date'] = (new \DateTimeImmutable('@' . (int)$row['submitted_at']))->setTimezone($zone)->format($labels['dateFormat']);
                $row['source'] = $labels[$row['channel'] === 'queue' ? 'queue' : 'manual'];
                $row['label'] = $labels[match ((int)$row['http_status']) {200 => 'received', 202 => 'pending', default => 'errors'}];
            }
        }
        unset($row);
        $chart = $tab === 'dashboard' ? $this->data->chart($id, $days, $zone) : [];
        $queueCount = array_sum($this->repository->counts($id));
        $queueUrl = $this->link(['ipSite' => $id, 'tab' => 'queue']);
        $view->assignMultiple(compact('news', 'zoneName', 'zoneError', 'warnAfter', 'overdue', 'historyLinks', 'resultFilters', 'ranges', 'host', 'example', 'id', 'uri', 'tab', 'tabs', 'choices', 'filters', 'periods', 'days',
            'active', 'dry', 'options', 'checks', 'keyUrl', 'rows', 'next', 'prev', 'chart', 'queueCount', 'queueUrl',
            'action', 'token', 'notice', 'invalid', 'input'));
        return $view->renderResponse('Dashboard');
    }
}
