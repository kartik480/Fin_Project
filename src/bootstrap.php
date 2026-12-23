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

foreach (['helpers', 'Db', 'Totp', 'Auth', 'Money', 'Xlsx', 'Scan', 'Statement', 'Analyzer', 'Figures', 'Rules', 'Income', 'Forensics', 'Vault', 'Verification', 'ReportPdf'] as $f) {
    require_once __DIR__ . "/$f.php";
}
