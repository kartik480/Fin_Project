<?php
// Sends waiting account checks to the providers and asks for their results. It is the only program that calls a provider.
//   php bin/account-worker.php          keeps running, for one hour; the server starts it again
//   php bin/account-worker.php once     one round
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
if (Provider::mode() === '') { echo "provider_mode is empty in config.php, so no provider is called.\n"; exit; }
if (!extension_loaded('curl')) { echo "The PHP extension curl is missing.\n"; exit(1); }
$end = time() + 3600;
do {
    $n = Provider::pass();
    if (($argv[1] ?? '') === 'once' || array_sum($n)) echo implode(', ', array_map(fn($k, $v) => str_replace('_', ' ', $k) . " $v", array_keys($n), $n)), "\n";
    if (($argv[1] ?? '') === 'once') break;
    sleep(2);
} while (time() < $end);
