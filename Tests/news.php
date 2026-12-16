<?php
declare(strict_types=1);

use RS\IndexPulse\Service\NewsTarget;

require dirname(__DIR__) . '/Classes/Service/PageVisibility.php';
require dirname(__DIR__) . '/Classes/Service/NewsTarget.php';

$row = ['pid' => 19, 'type' => 0, 'sys_language_uid' => 0];
if (!NewsTarget::eligible($row, '20, 19', 100)
    || NewsTarget::eligible($row, '', 100)
    || NewsTarget::arguments(77)['tx_news_pi1']['news'] !== 77) {
    throw new RuntimeException('Unexpected news selection or route arguments');
}
foreach (['pid' => 119, 'type' => 1, 'hidden' => 1, 'deleted' => 1, 'starttime' => 101,
          'endtime' => 100, 'fe_group' => '2', 't3ver_wsid' => 1, 'no_index' => 1] as $field => $value) {
    if (NewsTarget::eligible([$field => $value] + $row, '19', 100)) {
        throw new RuntimeException('Unexpectedly accepted ' . $field);
    }
}
echo "OK\n";
