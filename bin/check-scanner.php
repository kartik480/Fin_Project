<?php
// Proves that the malware scanner answers and finds the harmless EICAR test text: php bin/check-scanner.php [seconds to wait for it to start]
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
$end = time() + (int)($argv[1] ?? 0);
while (($why = Malware::problem()) !== null && time() < $end) sleep(5);
echo $why ?? 'The malware scanner works.', "\n";
exit($why === null ? 0 : 1);
