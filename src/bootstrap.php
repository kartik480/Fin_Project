<?php
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

$configFile = getenv('FINTRUST_CONFIG') ?: APP_ROOT . '/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    exit("Not installed yet. Run: php bin/install.php\n");
}
$GLOBALS['config'] = require $configFile;
// Commands that need more rights than the website has can use another database login.
if (PHP_SAPI === 'cli') foreach (['user', 'pass'] as $k) if (($x = getenv('FINTRUST_DB_' . strtoupper($k))) !== false) $GLOBALS['config']['db'][$k] = $x;

foreach (['helpers', 'Db', 'Totp', 'Auth', 'Money', 'Xlsx', 'Scan', 'Statement', 'Analyzer', 'Figures', 'Rules', 'Income', 'Forensics', 'Vault', 'Malware', 'Verification', 'ReportPdf', 'NumberCheck', 'BankId', 'NameMatch', 'AccountCheck', 'Provider', 'providers/Cashfree'] as $f) {
    require_once __DIR__ . "/$f.php";
}
