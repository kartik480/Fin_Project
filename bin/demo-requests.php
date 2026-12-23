<?php
// Lists the last 50 demonstration requests from the website: php bin/demo-requests.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
$rows = Db::all('SELECT * FROM demo_requests ORDER BY id DESC LIMIT 50');
foreach ($rows as $r) echo preg_replace('/[^\P{C}\n]/u', ' ', ist($r['created_at']) . "  {$r['name']}, {$r['organisation']}, {$r['email']}\n    {$r['message']}\n");
if (!$rows) echo "No requests yet.\n";
