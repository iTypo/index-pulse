<?php
declare(strict_types=1);

use RS\IndexPulse\Service\Diagnostics;

require dirname(__DIR__) . '/Classes/Service/Diagnostics.php';

$key = str_repeat('a', 64);
foreach ([
    [200, $key, 'validKey'], [200, $key . "\r\n", 'validKey'], [200, '<html>', 'mismatch'],
    [200, $key . 'x', 'mismatch'], [401, '', 'protectedKey'], [403, '', 'protectedKey'],
    [404, '', 'missingFile'], [301, '', 'redirected'], [0, '', 'unreachable'], [500, '', 'requestFailed'],
] as [$code, $body, $expected]) {
    if (Diagnostics::classify($code, $body, $key) !== $expected) {
        throw new RuntimeException('Unexpected key check result for ' . $code);
    }
}
echo "OK\n";
