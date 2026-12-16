<?php
declare(strict_types=1);

namespace RS\IndexPulse\Domain\Repository;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

final readonly class QueueRepository
{
    private const TABLE = 'tx_indexpulse_queue';

    public function __construct(private ConnectionPool $pool) {}

    private function db(): Connection
    {
        return $this->pool->getConnectionForTable(self::TABLE);
    }

    public function enqueue(string $site, string $url, int $due): void
    {
        $hash = hash('sha256', $site . "\0" . $url);
        $data = [
            'revision' => bin2hex(random_bytes(16)), 'due_at' => $due,
            'attempts' => 0, 'failed' => 0, 'last_http' => 0, 'last_error' => '',
        ];
        $db = $this->db();
        // Keep any active lease. A new revision protects edits during a submission.
        for ($i = 0; $i < 3; ++$i) {
            if ($db->update(self::TABLE, $data, ['url_hash' => $hash]) === 1) {
                return;
            }
            try {
                $db->insert(self::TABLE, $data + [
                    'url_hash' => $hash, 'site_id' => $site, 'target_url' => $url,
                ]);
                return;
            } catch (UniqueConstraintViolationException $e) {
                if ($i === 2) {
                    throw $e;
                }
            }
        }
    }

    public function pending(string $site, int $limit, int $now, bool $preview): array
    {
        $db = $this->db();
        $rows = $db->fetchAllAssociative(
            'SELECT * FROM tx_indexpulse_queue WHERE ' . SiteScope::predicate($db) . ' AND failed = 0 AND lease_until <= ?'
            . ($preview ? '' : ' AND due_at <= ?')
            . ' ORDER BY due_at, uid LIMIT ' . max(1, min(10000, $limit)),
            $preview ? [$site, $now] : [$site, $now, $now]
        );
        $rows = array_values(array_filter($rows, static fn(array $row): bool => $row['site_id'] === $site));
        if ($preview) {
            return $rows;
        }
        $claimed = [];
        foreach ($rows as $row) {
            $token = bin2hex(random_bytes(16));
            if ($db->update(self::TABLE, ['revision' => $token, 'lease_until' => time() + 300],
                ['site_id' => $row['site_id'], 'uid' => (int)$row['uid'], 'revision' => $row['revision']]) === 1) {
                $row['revision'] = $token;
                $claimed[] = $row;
            }
        }
        return $claimed;
    }

    public function finish(array $row, ?array $changes): void
    {
        $where = ['site_id' => $row['site_id'], 'uid' => (int)$row['uid'], 'revision' => $row['revision']];
        if ($changes === null) {
            $this->db()->delete(self::TABLE, $where);
        } else {
            $this->db()->update(self::TABLE, $changes + [
                'revision' => bin2hex(random_bytes(16)), 'lease_until' => 0,
            ], $where);
        }
    }

    public function counts(string $site): array
    {
        $now = time();
        $counts = ['ready' => 0, 'waiting' => 0, 'leased' => 0, 'failed' => 0];
        $scope = SiteScope::predicate($this->db());
        $sql = "SELECT CASE WHEN failed = 1 THEN 'failed' WHEN lease_until > ? THEN 'leased'
                WHEN due_at > ? THEN 'waiting' ELSE 'ready' END AS bucket, COUNT(*) AS amount
                FROM tx_indexpulse_queue WHERE $scope GROUP BY 1";
        foreach ($this->db()->fetchAllAssociative($sql, [$now, $now, $site]) as $row) {
            $counts[$row['bucket']] = (int)$row['amount'];
        }
        return $counts;
    }
}
