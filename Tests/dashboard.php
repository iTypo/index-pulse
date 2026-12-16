<?php
declare(strict_types=1);

use RS\IndexPulse\Service\DashboardData;

require dirname(__DIR__) . '/Classes/Service/DashboardData.php';

$rows = [];
foreach ([200, 202, 429, 0] as $i => $code) {
    $rows[] = ['submitted_at' => 86400 * $i, 'http_status' => $code, 'url_count' => $i + 1];
}
$chart = DashboardData::aggregate($rows, 0, 7);
if ($chart['totals'] !== ['received' => 1, 'pending' => 2, 'errors' => 7] || $chart['max'] !== 4
    || DashboardData::aggregate([], 0, 30)['max'] !== 0) {
    throw new RuntimeException('Unexpected chart totals');
}
if (DashboardData::parseInput('<urlset xmlns="https://example.org/xml"><url><loc>https://example.org/</loc></url></urlset>') !== ['https://example.org/']) {
    throw new RuntimeException('Sitemap import failed');
}
foreach (['<sitemapindex/>', '<!DOCTYPE urlset><urlset/>', '<urlset>'] as $bad) {
    try {
        DashboardData::parseInput($bad);
        throw new RuntimeException('Unexpected XML accepted');
    } catch (InvalidArgumentException) {}
}
echo "OK\n";
