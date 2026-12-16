<?php
declare(strict_types=1);

namespace RS\IndexPulse\Service;

use RS\IndexPulse\Domain\Repository\SiteScope;
use TYPO3\CMS\Core\Database\ConnectionPool;

final readonly class DashboardData
{
    public function __construct(private ConnectionPool $pool) {}

    public static function parseInput(string $input): array
    {
        $input = trim($input);
        if ($input === '' || strlen($input) > 2000000) {
            throw new \InvalidArgumentException();
        }
        if (!str_starts_with($input, '<')) {
            return preg_split('/\s+/', $input, -1, PREG_SPLIT_NO_EMPTY);
        }
        if (stripos($input, '<!DOCTYPE') !== false || str_contains($input, "\0")) {
            throw new \InvalidArgumentException();
        }
        $xml = new \DOMDocument();
        if (!@$xml->loadXML($input, LIBXML_NONET) || $xml->doctype || $xml->documentElement->localName !== 'urlset') {
            throw new \InvalidArgumentException();
        }
        $urls = [];
        foreach ((new \DOMXPath($xml))->query('/*/*[local-name()="url"]/*[local-name()="loc"]') as $node) {
            $urls[] = trim($node->textContent);
        }
        return $urls;
    }

    public function queue(string $site, string $filter, int $page, int $limit): array
    {
        $now = time();
        $state = "CASE WHEN failed = 1 THEN 'failed' WHEN lease_until > $now THEN 'leased'
            WHEN due_at > $now THEN 'waiting' ELSE 'ready' END";
        $db = $this->pool->getConnectionForTable('tx_indexpulse_queue');
        $sql = "SELECT uid,revision,target_url,due_at,attempts,last_http,$state AS stage
            FROM tx_indexpulse_queue WHERE " . SiteScope::predicate($db);
        $params = [$site];
        if ($filter !== '') {
            $sql .= " AND ($state) = ?";
            $params[] = $filter;
        }
        $rows = $db->fetchAllAssociative(
            $sql . ' ORDER BY due_at DESC,uid DESC LIMIT ' . ($limit + 1) . ' OFFSET ' . ($page * $limit), $params
        );
        foreach ($rows as &$row) {
            $row['path'] = parse_url($row['target_url'], PHP_URL_PATH) ?: '/';
        }
        return $rows;
    }

    public static function historyCondition(string $result): string
    {
        return match ($result) {
            'received' => ' AND http_status = 200',
            'pending' => ' AND http_status = 202',
            'errors' => ' AND http_status NOT IN (200, 202)',
            default => '',
        };
    }

    public static function periodStart(int $days, ?\DateTimeZone $zone = null): int
    {
        return (new \DateTimeImmutable('today', $zone ?? new \DateTimeZone('UTC')))
            ->modify('-' . ($days - 1) . ' days')->getTimestamp();
    }

    public function oldestReady(string $site): ?int
    {
        $now = time();
        $db = $this->pool->getConnectionForTable('tx_indexpulse_queue');
        $due = $db->fetchOne(
            'SELECT MIN(due_at) FROM tx_indexpulse_queue WHERE ' . SiteScope::predicate($db) . ' AND failed = 0 AND lease_until <= ? AND due_at <= ?',
            [$site, $now, $now]
        );
        return is_numeric($due) ? (int)$due : null;
    }

    public function history(string $site, int $page, int $limit, string $result = '', int $days = 0, ?\DateTimeZone $zone = null): array
    {
        $db = $this->pool->getConnectionForTable('tx_indexpulse_log');
        $sql = 'SELECT * FROM tx_indexpulse_log WHERE ' . SiteScope::predicate($db) . self::historyCondition($result);
        $params = [$site];
        if ($days > 0) {
            $sql .= ' AND submitted_at >= ?';
            $params[] = self::periodStart($days, $zone);
        }
        $rows = $db->fetchAllAssociative(
            $sql . ' ORDER BY submitted_at DESC,uid DESC LIMIT ' . ($limit + 1) . ' OFFSET ' . ($page * $limit),
            $params
        );
        foreach ($rows as &$row) {
            $row['paths'] = json_decode($row['url_paths'], true) ?: [];
        }
        return $rows;
    }

    public function change(string $site, int $uid, string $revision, bool $remove): bool
    {
        $db = $this->pool->getConnectionForTable('tx_indexpulse_queue');
        $where = ['site_id' => $site, 'uid' => $uid, 'revision' => $revision];
        $row = $db->select(['site_id', 'lease_until'], 'tx_indexpulse_queue', $where)->fetchAssociative();
        if (!$row || $row['site_id'] !== $site || (int)$row['lease_until'] > time()) {
            return false;
        }
        return 1 === ($remove ? $db->delete('tx_indexpulse_queue', $where)
            : $db->update('tx_indexpulse_queue', [
                'revision' => bin2hex(random_bytes(16)), 'failed' => 0, 'attempts' => 0,
                'lease_until' => 0, 'due_at' => time(), 'last_http' => 0, 'last_error' => '',
            ], $where));
    }

    public function chart(string $site, int $days, ?\DateTimeZone $zone = null): array
    {
        $start = self::periodStart($days, $zone);
        $db = $this->pool->getConnectionForTable('tx_indexpulse_log');
        $rows = $db->executeQuery(
            'SELECT submitted_at,url_count,http_status FROM tx_indexpulse_log WHERE ' . SiteScope::predicate($db) . ' AND submitted_at >= ?',
            [$site, $start]
        );
        return self::aggregate($rows->iterateAssociative(), $start, $days, $zone);
    }

    public static function aggregate(iterable $rows, int $start, int $days, ?\DateTimeZone $zone = null): array
    {
        $totals = ['received' => 0, 'pending' => 0, 'errors' => 0];
        $bars = $dates = [];
        $zone ??= new \DateTimeZone('UTC');
        $first = (new \DateTimeImmutable('@' . $start))->setTimezone($zone);
        for ($i = 0; $i < $days; $i++) {
            $date = $first->modify('+' . $i . ' days');
            $dates[$date->format('Y-m-d')] = $i;
            $bars[$i] = ['date' => $date->format('d.m.'), 'total' => 0] + $totals;
        }
        foreach ($rows as $row) {
            $date = (new \DateTimeImmutable('@' . (int)$row['submitted_at']))->setTimezone($zone);
            $day = $dates[$date->format('Y-m-d')] ?? -1;
            if (!isset($bars[$day])) {
                continue;
            }
            $type = match ((int)$row['http_status']) {200 => 'received', 202 => 'pending', default => 'errors'};
            $count = (int)$row['url_count'];
            $totals[$type] += $count;
            $bars[$day][$type] += $count;
            $bars[$day]['total'] += $count;
        }
        $max = max(array_column($bars, 'total'));
        foreach ($bars as &$bar) {
            foreach ($totals as $key => $unused) {
                $bar[$key . 'Height'] = (int)round(135 * $bar[$key] / max(1, $max));
            }
        }
        return compact('bars', 'totals', 'max');
    }
}
