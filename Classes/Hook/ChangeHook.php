<?php
declare(strict_types=1);

namespace RS\IndexPulse\Hook;

use TYPO3\CMS\Core\Log\LogManager;
use RS\IndexPulse\Service\ChangeTarget;
use RS\IndexPulse\Service\QueueService;
use TYPO3\CMS\Core\DataHandling\DataHandler;

final class ChangeHook
{
    private \WeakMap $before;

    public function __construct(
        private readonly ChangeTarget $targets,
        private readonly QueueService $queue,
        private readonly LogManager $logger,
    ) {
        $this->before = new \WeakMap();
    }

    public function processDatamap_preProcessFieldArray(array $fields, string $table, mixed $id, DataHandler $handler): void
    {
        $this->track($handler, $table, $id, true);
    }

    public function processDatamap_afterDatabaseOperations(string $status, string $table, mixed $id, array $fields, DataHandler $handler): void
    {
        $this->track($handler, $table, $id, false);
    }

    public function processCmdmap_preProcess(string $command, string $table, mixed $id, mixed $value, DataHandler $handler): void
    {
        if (in_array($command, ['move', 'delete', 'undelete'], true)) {
            $this->track($handler, $table, $id, true);
        }
    }

    public function processCmdmap_postProcess(string $command, string $table, mixed $id, mixed $value, DataHandler $handler): void
    {
        if (in_array($command, ['move', 'delete', 'undelete'], true)) {
            $this->track($handler, $table, $id, false);
        }
    }

    private function track(DataHandler $handler, string $table, mixed $id, bool $before): void
    {
        if (!in_array($table, ['pages', 'tt_content'], true)
            || (int)($GLOBALS['BE_USER']->workspace ?? 0) !== 0) {
            return;
        }
        try {
            $uid = (int)($handler->substNEWwithIDs[$id] ?? $id);
            $key = $table . ':' . $uid;
            if ($before) {
                if ($uid > 0) {
                    $this->before[$handler] ??= [];
                    $this->before[$handler][$key] = $this->targets->resolve($table, $uid);
                }
                return;
            }
            $old = $this->before[$handler][$key] ?? null;
            if (isset($this->before[$handler])) {
                unset($this->before[$handler][$key]);
            }
            $new = $this->targets->resolve($table, $uid);
            foreach ([$old, $new === $old ? null : $new] as $target) {
                if ($target !== null) {
                    $this->queue->add($target[0], [$target[1]]);
                }
            }
        } catch (\Throwable $error) {
            $this->logger->getLogger(self::class)->warning('IndexPulse could not queue {table} record {id}: {reason}', [
                'table' => $table, 'id' => $id, 'reason' => $error->getMessage(),
            ]);
        }
    }
}
