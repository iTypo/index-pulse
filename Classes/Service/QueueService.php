<?php
declare(strict_types=1);

namespace RS\IndexPulse\Service;

use RS\IndexPulse\Domain\Repository\QueueRepository;
use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class QueueService
{
    public function __construct(private QueueRepository $repository, private IndexNowService $service) {}

    public static function check(Site $site): void
    {
        if ($site->getSettings()->get('indexPulse.enabled', false) !== true
            || $site->getSettings()->get('indexPulse.queue.enabled', true) !== true) {
            throw new \RuntimeException('IndexPulse or its queue is disabled.');
        }
    }

    public function add(Site $site, array $urls): string
    {
        self::check($site);
        $validated = $this->service->submit($site, $urls, true)->urls;
        $delay = max(0, (int)$site->getSettings()->get('indexPulse.queue.delay', 300));
        $due = time() + $delay;
        foreach ($validated as $url) {
            $this->repository->enqueue($site->getIdentifier(), $url, $due);
        }
        return 'Added or refreshed: ' . count($validated) . ' | Delay: ' . $delay . 's';
    }
}
