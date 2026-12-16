<?php
declare(strict_types=1);

namespace RS\IndexPulse\Domain\Repository;

use RS\IndexPulse\Domain\Model\SubmissionResult;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Log\LogManager;

final readonly class SubmissionLog
{
    private const TABLE = 'tx_indexpulse_log';

    public function __construct(private ConnectionPool $pool, private LogManager $logs) {}

    public function record(string $site, string $channel, SubmissionResult $result, int $duration): void
    {
        if ($result->status === null) {
            return;
        }
        try {
            $paths = array_map(static fn(string $url): string => (string)parse_url($url, PHP_URL_PATH), $result->urls);
            $this->pool->getConnectionForTable(self::TABLE)->insert(self::TABLE, [
                'site_id' => $site,
                'submitted_at' => time(),
                'channel' => $channel,
                'url_count' => count($paths),
                'url_paths' => json_encode($paths, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                'http_status' => $result->status,
                'outcome' => match ($result->status) {
                    200 => 'received',
                    202 => 'pending_verification',
                    0 => 'transport_error',
                    default => 'http_error',
                },
                'detail' => $result->status === 0 ? 'No HTTP response' : $result->message(),
                'duration_ms' => $duration,
            ]);
        } catch (\Throwable $error) {
            // A logging failure must never resubmit a successful request.
            try {
                $this->logs->getLogger(self::class)->error('IndexPulse history write failed for {site}: {type}', [
                    'site' => $site, 'type' => get_class($error),
                ]);
            } catch (\Throwable) {
                error_log('IndexPulse: history and fallback logger unavailable');
            }
        }
    }

    public function recent(string $site, int $limit): array
    {
        $db = $this->pool->getConnectionForTable(self::TABLE);
        return $db->fetchAllAssociative(
            'SELECT * FROM tx_indexpulse_log WHERE ' . SiteScope::predicate($db) . ' ORDER BY submitted_at DESC, uid DESC LIMIT '
            . max(1, min(100, $limit)), [$site]
        );
    }

    public function prune(string $site, int $days): int
    {
        if ($days < 1 || $days > 3650) {
            throw new \InvalidArgumentException('Retention must be between 1 and 3650 days.');
        }
        $db = $this->pool->getConnectionForTable(self::TABLE);
        return (int)$db->executeStatement(
            'DELETE FROM tx_indexpulse_log WHERE ' . SiteScope::predicate($db) . ' AND submitted_at < ?',
            [$site, time() - $days * 86400]
        );
    }
}
