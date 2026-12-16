<?php
declare(strict_types=1);

use RS\IndexPulse\Service\PageVisibility;

require dirname(__DIR__) . '/Classes/Service/PageVisibility.php';

$page = ['doktype' => 1, 'starttime' => 100, 'endtime' => 200];
if (!PageVisibility::indexable($page, 100)) {
    throw new RuntimeException('Expected an active page');
}
foreach (['doktype' => 254, 'hidden' => 1, 'deleted' => 1, 't3ver_wsid' => 1,
    'fe_group' => '3', 'no_index' => 1, 'starttime' => 101, 'endtime' => 100,
    'canonical_link' => 'https://example.org/'] as $field => $value) {
    if (PageVisibility::indexable([$field => $value] + $page, 100)) {
        throw new RuntimeException('Unexpectedly accepted ' . $field);
    }
}
echo "OK\n";
