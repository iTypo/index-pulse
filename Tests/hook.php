<?php
declare(strict_types=1);

// Run as a standalone process. Test doubles simulate a DataHandler edit.
namespace TYPO3\CMS\Core\DataHandling {
    final class DataHandler
    {
        public array $substNEWwithIDs = [];
    }
}
namespace TYPO3\CMS\Core\Log {
    final class LogManager
    {
        public int $calls = 0;
        public function getLogger(string $class): self { return $this; }
        public function warning(string $message, array $context): void { ++$this->calls; }
    }
}
namespace RS\IndexPulse\Service {
    final class ChangeTarget
    {
        public function resolve(string $table, int $uid): ?array { return null; }
    }
    final class NewsTarget
    {
        public const TABLE = 'tx_news_domain_model_news';
        public array $targets = [];
        public bool $fail = false;
        public function resolve(int $uid): array
        {
            if ($this->fail) {
                throw new \RuntimeException('Simulated routing error');
            }
            return $this->targets;
        }
    }
    final class QueueService
    {
        public array $added = [];
        public function add(object $site, array $urls): void
        {
            if ($urls[0] === 'broken') {
                throw new \RuntimeException('Invalid target');
            }
            $this->added[] = $urls[0];
        }
    }
}
namespace {
    use TYPO3\CMS\Core\DataHandling\DataHandler;
    use TYPO3\CMS\Core\Log\LogManager;
    use RS\IndexPulse\Service\{ChangeTarget, NewsTarget, QueueService};
    use RS\IndexPulse\Hook\ChangeHook;

    require dirname(__DIR__) . '/Classes/Hook/ChangeHook.php';
    $site = new class {
        public function getIdentifier(): string { return 'demo'; }
    };
    $handler = new DataHandler();
    $news = new NewsTarget();
    $queue = new QueueService();
    $logger = new LogManager();
    $hook = new ChangeHook(new ChangeTarget(), $news, $queue, $logger);
    $table = NewsTarget::TABLE;
    $news->targets = ['list' => [$site, 'list'], 'detail' => [$site, 'old']];
    $hook->processDatamap_preProcessFieldArray([], $table, 7, $handler);
    $news->targets['detail'] = [$site, 'new'];
    $hook->processDatamap_afterDatabaseOperations('update', $table, 7, [], $handler);
    if ($queue->added !== ['list', 'old', 'new']) {
        throw new RuntimeException('Lost slug change or duplicate list');
    }
    $queue->added = [];
    $hook->processDatamap_preProcessFieldArray([], $table, 7, $handler);
    $news->fail = true;
    $hook->processDatamap_afterDatabaseOperations('update', $table, 7, [], $handler);
    if ($queue->added !== ['list', 'new'] || $logger->calls !== 1) {
        throw new RuntimeException('Lost previous targets on routing failure');
    }
    $queue->added = [];
    $news->fail = false;
    $news->targets['list'] = [$site, 'broken'];
    $hook->processDatamap_afterDatabaseOperations('update', $table, 7, [], $handler);
    if ($queue->added !== ['new'] || $logger->calls !== 2) {
        throw new RuntimeException('One target blocked another');
    }
    $queue->added = [];
    // Two edits may overlap on the same DataHandler.
    foreach ([7, 8] as $uid) {
        $news->targets = [[$site, 'old-' . $uid]];
        $hook->processDatamap_preProcessFieldArray([], $table, $uid, $handler);
    }
    $news->targets = [];
    foreach ([7, 7, 8, 8] as $uid) {
        $hook->processDatamap_afterDatabaseOperations('update', $table, $uid, [], $handler);
    }
    if ($queue->added !== ['old-7', 'old-8'] || $logger->calls !== 2) {
        throw new RuntimeException('Previous targets must be consumed once per record');
    }
    $queue->added = [];
    $news->targets = [[$site, 'workspace']];
    $GLOBALS['BE_USER'] = (object)['workspace' => 1];
    $hook->processDatamap_afterDatabaseOperations('update', $table, 7, [], $handler);
    if ($queue->added) {
        throw new RuntimeException('Workspace change was queued');
    }
    echo "OK\n";
}
