<?php
declare(strict_types=1);

namespace RS\IndexPulse\Hook;

use TYPO3\CMS\Core\Log\LogManager;
use RS\IndexPulse\Service\ChangeTarget;
use RS\IndexPulse\Service\QueueService;
use RS\IndexPulse\Service\NewsTarget;
use TYPO3\CMS\Core\DataHandling\DataHandler;

final class ChangeHook
{
    private \WeakMap $before;

    public function __construct(
        private readonly ChangeTarget $targets,
        private readonly NewsTarget $news,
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

    private function resolveTargets(string $table, int $uid): array
    {
        if ($table === NewsTarget::TABLE) {
            return $this->news->resolve($uid);
        }
        $target = $this->targets->resolve($table, $uid);
        return $target === null ? [] : [$target];
    }

    private function track(DataHandler $handler, string $table, mixed $id, bool $before): void
    {
        if (!in_array($table, ['pages', 'tt_content', NewsTarget::TABLE], true)
            || (int)($GLOBALS['BE_USER']->workspace ?? 0) !== 0) {
            return;
        }
        try {
            $uid = (int)($handler->substNEWwithIDs[$id] ?? $id);
            $key = $table . ':' . $uid;
            $pending = $this->before[$handler] ?? [];
            $old = $pending[$key] ?? [];
            // Consume only this record, even if resolving its URLs fails.
            if (isset($pending[$key])) {
                unset($pending[$key]);
                if ($pending === []) {
                    unset($this->before[$handler]);
                } else {
                    $this->before[$handler] = $pending;
                }
            }
            if ($before) {
                if ($uid > 0) {
                    $targets = $this->resolveTargets($table, $uid);
                    $pending = $this->before[$handler] ?? [];
                    $pending[$key] = $targets;
                    $this->before[$handler] = $pending;
                }
                return;
            }
            $unique = [];
            try {
                $current = $this->resolveTargets($table, $uid);
            } catch (\Throwable $error) {
                $current = [];
                $this->warn($table, $id, $error);
            }
            foreach (array_merge(array_values($old), array_values($current)) as [$site, $url]) {
                $unique[$site->getIdentifier() . '|' . $url] = [$site, $url];
            }
            foreach ($unique as [$site, $url]) {
                try {
                    $this->queue->add($site, [$url]);
                } catch (\Throwable $error) {
                    $this->warn($table, $id, $error);
                }
            }
        } catch (\Throwable $error) {
            $this->warn($table, $id, $error);
        }
    }

    private function warn(string $table, mixed $id, \Throwable $error): void
    {
        try {
            $this->logger->getLogger(self::class)->warning('IndexPulse could not queue {table} record {id}: {reason}', [
                'table' => $table, 'id' => $id, 'reason' => get_class($error),
            ]);
        } catch (\Throwable) {
            error_log('IndexPulse: change tracking and TYPO3 logging failed.');
        }
    }
}
