<?php
declare(strict_types=1);

use RS\IndexPulse\Service\DashboardData;
use RS\IndexPulse\Service\Diagnostics;

require dirname(__DIR__) . '/Classes/Service/DashboardData.php';
require dirname(__DIR__) . '/Classes/Service/Diagnostics.php';

$zone = new DateTimeZone('Europe/Berlin');
foreach (['2026-03-29', '2026-10-25'] as $day) {
    $start = new DateTimeImmutable($day . ' 00:00:00', $zone);
    $next = $start->modify('+1 day')->getTimestamp();
    $chart = DashboardData::aggregate([
        ['submitted_at' => $next - 1, 'http_status' => 200, 'url_count' => 2],
        ['submitted_at' => $next, 'http_status' => 202, 'url_count' => 3],
    ], $start->getTimestamp(), 2, $zone);
    if (array_column($chart['bars'], 'total') !== [2, 3]) {
        throw new RuntimeException('Calendar boundary failed: ' . $day);
    }
}
foreach ([[null, 0, 15, false], [100, 0, 15, true], [101, 0, 15, false],
          [100, 999, 15, false], [100, 0, 0, false]] as [$due, $last, $minutes, $expected]) {
    if (Diagnostics::overdue($due, $last, $minutes, 1000) !== $expected) {
        throw new RuntimeException('Queue warning test failed');
    }
}
echo "OK\n";
