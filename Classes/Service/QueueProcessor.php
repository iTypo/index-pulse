<?php
declare(strict_types=1);

namespace RS\IndexPulse\Service;

use RS\IndexPulse\Domain\Repository\QueueRepository;
use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class QueueProcessor
{
    public function __construct(private QueueRepository $repository, private IndexNowService $service) {}

    public static function failure(int $attempts, int $code, int $retries, int $delay, int $now): array
    {
        $retryable = in_array($code, [0, 408, 429], true) || $code >= 500;
        return [
            'failed' => (int)(!$retryable || $attempts >= $retries),
            'attempts' => $attempts + 1,
            'last_http' => $code,
            'due_at' => $now + max(1, $delay),
        ];
    }

    public static function partition(string $origin, array $rows): array
    {
        $valid = $rejected = [];
        foreach ($rows as $row) {
            try {
                IndexNowService::validateUrls($origin, [$row['target_url']]);
                $valid[] = $row;
            } catch (\InvalidArgumentException) {
                $rejected[] = $row;
            }
        }
        return [$valid, $rejected];
    }

    public function process(Site $site, bool $dryRun): string
    {
        QueueService::check($site);
        $settings = $site->getSettings();
        $preview = $dryRun || $settings->get('indexPulse.dryRun', true) !== false;
        $size = (int)$settings->get('indexPulse.queue.batchSize', 100);
        $max = (int)$settings->get('indexPulse.queue.maxRetries', 5);
        $delay = (int)$settings->get('indexPulse.queue.retryDelay', 900);
        $origin = IndexNowService::origin($site);
        $timeout = (int)$settings->get('indexPulse.timeout', 10);
        if ($size < 1 || $size > 10000 || $max < 0 || $delay < 1 || $timeout < 1 || $timeout > 60) {
            throw new \InvalidArgumentException('Check batch size, retry settings and timeout before processing.');
        }
        $rows = $this->repository->pending($site->getIdentifier(), $size, time(), $preview);
        if (!$rows) {
            return $preview ? 'DRY RUN - no pending URLs' : 'No URLs due';
        }
        [$rows, $rejected] = self::partition($origin, $rows);
        $urls = array_column($rows, 'target_url');
        $warning = $rejected ? ' | Invalid URLs: ' . count($rejected) : '';
        if ($preview) {
            return "DRY RUN - includes waiting URLs; queue unchanged" . $warning . "\n" . implode("\n", $urls);
        }
        foreach ($rejected as $row) {
            $this->repository->finish($row, [
                'failed' => 1, 'last_http' => 0, 'last_error' => 'Invalid URL or changed site origin',
            ]);
        }
        if (!$rows) {
            throw new \RuntimeException('No valid URLs' . $warning);
        }
        try {
            $result = $this->service->submit($site, $urls, false, 'queue');
            $code = $result->status ?? 0;
            $message = $result->message();
        } catch (\Exception $exception) {
            $code = 0;
            $message = 'Submission failed: ' . get_class($exception);
        }
        $ok = in_array($code, [200, 202], true);
        foreach ($rows as $row) {
            $changes = $ok ? null : self::failure((int)$row['attempts'], $code, $max, $delay, time())
                + ['last_error' => substr($message, 0, 255)];
            $this->repository->finish($row, $changes);
        }
        $summary = 'URLs: ' . count($rows) . ' | HTTP ' . $code . ' | ' . $message . $warning;
        if (!$ok || $rejected) {
            throw new \RuntimeException($summary);
        }
        return $summary;
    }
}
