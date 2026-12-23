<?php
// Changes the database step by step: php bin/migrate.php status | up | down      See database/migrations/README.md
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../src/bootstrap.php';
foreach (['user', 'pass'] as $k) if (($x = getenv('FINTRUST_DB_' . strtoupper($k))) !== false) $GLOBALS['config']['db'][$k] = $x;
$dir = getenv('FINTRUST_MIGRATIONS') ?: APP_ROOT . '/database/migrations'; // the tests use their own
$do = $argv[1] ?? 'status';
if (!in_array($do, ['status', 'up', 'down', 'mark'], true)) { echo "Use status, up or down.\n"; exit(1); }

$files = array_map(fn($f) => basename($f, '.up.sql'), glob("$dir/*.up.sql")); sort($files);
foreach ($files as $f) if (!preg_match('/^\d{3}_\w+$/', $f) || !is_file("$dir/$f.down.sql")) { echo "$f needs a name like 001_short_name and a .down.sql file.\n"; exit(1); }
try { $done = array_column(Db::all('SELECT name FROM schema_migrations ORDER BY name'), 'name'); }
catch (PDOException) {
    $done = [];
    if ($do !== 'status') Db::pdo()->exec('CREATE TABLE schema_migrations (name VARCHAR(100) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL)' . (Db::isMysql() ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : ''));
}
$run = function (string $file) { foreach (array_filter(array_map('trim', explode(';', preg_replace('/^\s*--.*$/m', '', file_get_contents($file))))) as $sql) Db::pdo()->exec($sql); };
$mark = fn(string $f) => Db::insert('schema_migrations', ['name' => $f, 'applied_at' => now()]);
$todo = array_diff($files, $done);

try {
    if ($do === 'status') { foreach ($files as $f) echo in_array($f, $done, true) ? 'done    ' : 'waiting ', "$f\n"; echo count($todo) . " change(s) waiting.\n"; }
    elseif ($do === 'mark') array_map($mark, $todo); // a new installation already has them, from schema.sql
    elseif ($do === 'up') { foreach ($todo as $f) { $run("$dir/$f.up.sql"); $mark($f); echo "Done: $f\n"; } if (!$todo) echo "Nothing to do.\n"; }
    elseif (!$done) echo "Nothing to undo.\n";
    else {
        $f = end($done);
        if (!is_file("$dir/$f.down.sql")) { echo "$f.down.sql is missing. Nothing was changed.\n"; exit(1); }
        $run("$dir/$f.down.sql"); Db::q('DELETE FROM schema_migrations WHERE name=?', [$f]); echo "Undone: $f\n";
    }
} catch (PDOException $e) {
    echo 'Stopped' . (isset($f) ? " at $f" : '') . ": {$e->getMessage()}\nPart of this change may have run. Compare the table with the file before trying again.\n"; exit(1);
}
