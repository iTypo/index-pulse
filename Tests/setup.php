<?php
declare(strict_types=1);

use RS\IndexPulse\Service\SetupOverview;

require dirname(__DIR__) . '/Classes/Service/SetupOverview.php';

foreach (['' => [], ' 5, 6,5 ' => [5, 6], '7,0' => [], '8x' => [], '1,,3' => [], '-1' => []] as $input => $expected) {
    if (SetupOverview::storageIds((string)$input) !== $expected) {
        throw new RuntimeException('Unexpected storage selection');
    }
}
echo "OK\n";
