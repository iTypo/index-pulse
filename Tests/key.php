<?php
require dirname(__DIR__) . '/Classes/SiteKey.php';
$keys = new RS\IndexPulse\SiteKey();
$a = $keys->generate('a', 'test');
if (!preg_match('/^[a-f0-9]{64}$/D', $a) || $a !== $keys->generate('a', 'test')
    || $a === $keys->generate('b', 'test') || $a === $keys->generate('a', 'changed')) {
    throw new RuntimeException('Key test failed');
}
try {
    $keys->generate('a', '');
    throw new RuntimeException('Empty secret accepted');
} catch (InvalidArgumentException) {}
echo "OK\n";
