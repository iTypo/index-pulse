<?php
declare(strict_types=1);

use RS\IndexPulse\Service\QueueProcessor;

require dirname(__DIR__) . '/Classes/Service/QueueProcessor.php';

foreach ([0, 408, 429, 500, 503, 400, 403, 422] as $code) {
    $change = QueueProcessor::failure(0, $code, 5, 900, 1000);
    $expected = in_array($code, [400, 403, 422], true) ? 1 : 0;
    if ($change['failed'] !== $expected || $change['attempts'] !== 1 || $change['due_at'] !== 1900) {
        throw new RuntimeException('Unexpected retry decision for ' . $code);
    }
}
if (QueueProcessor::failure(5, 429, 5, 900, 1000)['failed'] !== 1
    || QueueProcessor::failure(0, 503, 0, 900, 1000)['failed'] !== 1) {
    throw new RuntimeException('Retry limit ignored');
}
echo "OK\n";
