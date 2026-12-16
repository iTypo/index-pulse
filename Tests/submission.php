<?php
declare(strict_types=1);

use RS\IndexPulse\Service\IndexNowService;
use RS\IndexPulse\Domain\Model\SubmissionResult;

require dirname(__DIR__) . '/Classes/Service/IndexNowService.php';
require dirname(__DIR__) . '/Classes/Domain/Model/SubmissionResult.php';

$base = 'https://example.org';
if (IndexNowService::validateUrls($base, [$base, "$base/", "$base/news"]) !== ["$base/", "$base/news"]) {
    throw new RuntimeException('Unexpected URL list');
}
foreach (['/relative', "$base.evil.test/", "$base@evil.test/", "$base/#x", 'http://example.org/'] as $url) {
    try {
        IndexNowService::validateUrls($base, [$base, $url]);
        throw new RuntimeException('Unexpectedly accepted ' . $url);
    } catch (InvalidArgumentException) {}
}
foreach ([200, 202, 403, 429, 500] as $status) {
    if ((new SubmissionResult([], $status))->successful() !== ($status < 300)) {
        throw new RuntimeException('Unexpected response classification');
    }
}
echo "OK\n";
