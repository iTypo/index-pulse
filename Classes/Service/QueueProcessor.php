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

    public function process(Site $site, bool $dryRun): string
    {
        QueueService::check($site);
        $settings = $site->getSettings();
        $preview = $dryRun || $settings->get('indexPulse.dryRun', true) !== false;
        $size = (int)$settings->get('indexPulse.queue.batchSize', 100);
        $max = (int)$settings->get('indexPulse.queue.maxRetries', 5);
        $delay = (int)$settings->get('indexPulse.queue.retryDelay', 900);
        $rows = $this->repository->pending($site->getIdentifier(), $size, time(), $preview);
        if (!$rows) {
            return $preview ? 'DRY RUN - no pending URLs' : 'No URLs due';
        }
        $urls = array_column($rows, 'target_url');
        if ($preview) {
            $result = $this->service->submit($site, $urls, true);
            return "DRY RUN - includes waiting URLs; queue unchanged\n" . implode("\n", $result->urls);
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
        $summary = 'URLs: ' . count($rows) . ' | HTTP ' . $code . ' | ' . $message;
        if (!$ok) {
            throw new \RuntimeException($summary);
        }
        return $summary;
    }
}
