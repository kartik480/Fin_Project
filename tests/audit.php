<?php
// php tests/audit.php    Runs every check on 29 invented statements: 2 originals and 27 altered copies, plus 7 files that must be refused.
declare(strict_types=1);
$dir = sys_get_temp_dir() . '/ft-audit-' . bin2hex(random_bytes(4)); mkdir($dir);
file_put_contents("$dir/config.php", '<?php return ' . var_export(['db' => ['dsn' => "sqlite:$dir/t.db", 'user' => '', 'pass' => ''], 'app_key' => base64_encode(random_bytes(32)), 'storage_dir' => $dir, 'max_upload_mb' => 15, 'retention_days' => 90, 'poppler_dir' => getenv('POPPLER_DIR') ?: (PHP_OS_FAMILY === 'Windows' ? glob(__DIR__ . '/../tools/poppler/*/Library/bin')[0] ?? '' : '')], true) . ';');
putenv("FINTRUST_CONFIG=$dir/config.php");
require __DIR__ . '/../src/bootstrap.php';
Db::createSchema();
$D = __DIR__ . '/audit'; $bad = 0; $t = ['caught' => 0, 'missed' => 0, 'clean' => 0, 'false alarm' => 0];
$who = ['created_by' => null, 'api_key_id' => null, 'actor' => 'audit'];
// Each file gets its own organisation. Otherwise a copy would be caught only because its original is there too.
$run = fn(string $f, string $pw = '') => Verification::create($who + ['tenant_id' => Db::insert('tenants', ['name' => 'Audit', 'created_at' => now()])], ['name' => $f, 'tmp_name' => "$D/$f", 'size' => filesize("$D/$f"), 'error' => 0], ['customer_ref' => "CASE-$f", 'legal_basis' => 'consent', 'consent_note' => 'Synthetic'], $pw);
foreach (json_decode(file_get_contents("$D/manifest.json"), true) as $c) {
    try {
        $v = (fn(string $ref) => Verification::find((int)Db::one('SELECT tenant_id FROM verifications WHERE reference=?', [$ref])['tenant_id'], $ref))($run($c['file'], preg_match('/pw-(\w+)\./', $c['file'], $m) ? $m[1] : ''));
        $f = Verification::findingsFor($v); $codes = [];
        foreach ($f as $x) if (in_array($x['result'], ['failed', 'warning'], true)) $codes[$x['reason_code']] = true;
        $codes = array_keys($codes); $final = Verification::finalStatus($f);
    } catch (Throwable $x) { $codes = ['ERROR: ' . $x->getMessage()]; $final = 'refused'; $v = ['status' => '-']; }
    // A payment pattern is not a sign of editing, so it cannot make an altered file count as caught. An original must have no flag at all.
    $flag = (bool)($c['altered'] ? array_diff($codes, Rules::CODES) : $codes); $want = !array_diff($c['expect'], $codes) && $flag === (bool)$c['expect'];
    $t[$c['altered'] ? ($flag ? 'caught' : 'missed') : ($flag ? 'false alarm' : 'clean')]++;
    if (!$want) $bad++;
    printf("%-5s %-38s %-24s %-15s %s\n", $want ? 'ok' : 'FAIL', $c['file'], $final, $v['status'], implode(' ', $codes) ?: 'nothing flagged' . ($c['altered'] ? ' (' . $c['note'] . ')' : ''));
}
foreach (glob("$D/r*") as $p) {
    try { $run(basename($p)); $msg = null; } catch (StatementError $x) { $msg = $x->getMessage(); } catch (Throwable $x) { $msg = null; echo get_class($x), ' '; }
    if ($msg === null) $bad++;
    printf("%-5s %-38s refused: %s\n", $msg === null ? 'FAIL' : 'ok', basename($p), $msg ?? 'NO');
}
foreach (glob("$dir/*") as $f) @unlink($f); @rmdir($dir);
echo "\nAltered files: {$t['caught']} caught, {$t['missed']} missed. Originals: {$t['clean']} clean, {$t['false alarm']} false alarm.\nUnexpected results: $bad\n";
exit($bad ? 1 : 0);
