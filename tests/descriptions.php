<?php
// Part of run.php: descriptions are encrypted, can be removed, and the database change goes both ways. Invented data only.
$cmd = fn(string $name, string ...$more) => Statement::run([PHP_BINARY, __DIR__ . "/../bin/$name.php", ...$more]);
$was = $GLOBALS['config']; $GLOBALS['config']['description_days'] = 90; $scanner(''); // also writes the settings file the commands read
$o = $B['officer']; $tid = (int)$o['tenant_id']; $texts = fn(array $v) => array_column(Verification::transactions($v), 'narration');
$raw = fn(array $v) => Db::all('SELECT * FROM statement_transactions WHERE tenant_id=? AND verification_id=? ORDER BY seq', [$tid, $v['id']]);
$plain = fn(array $v) => array_filter(array_column($raw($v), 'narration'), fn($x) => $x !== null);
// Every value of every table, as a person with the database could read it
$everything = function (): string {
    $names = array_column(Db::all(Db::isMysql() ? 'SELECT table_name AS n FROM information_schema.tables WHERE table_schema=DATABASE()' : "SELECT name AS n FROM sqlite_master WHERE type='table'"), 'n'); $s = '';
    foreach ($names as $t) foreach (Db::all("SELECT * FROM $t") as $r) $s .= implode("\n", $r) . "\n";
    return $s;
};
$words = function (array $texts): array { preg_match_all('/\b[A-Z]{6,}\b/', implode(' ', $texts), $m); return array_values(array_unique($m[0])); };
$readable = function () use ($everything, $words): array {
    $all = []; foreach (Db::all('SELECT id, tenant_id FROM verifications') as $v) array_push($all, ...array_filter(array_column(Verification::transactions($v), 'narration'), fn($x) => $x !== null));
    $db = $everything(); $look = [...$words($all), ...array_filter(array_unique($all), fn($x) => strlen($x) >= 8)];
    return count($look) < 10 ? ['too few words to search for'] : array_values(array_filter($look, fn($w) => str_contains($db, $w)));
};

$want = array_column(Statement::read("$S/clean.csv", 'csv')['rows'], 'narration');
$c = $up($o, 'clean.csv', 'LOAN-T1');
ok('descriptions are read back exactly, and no table holds a readable one', count($want) === 25 && $texts($c) === $want && !$plain($c) && $readable() === []);
$r = $raw($c); $r[0]['narration_enc'] = $r[1]['narration_enc']; $x = false; try { Verification::openText($r[0]); } catch (RuntimeException) { $x = true; }
$long = str_repeat('😀', 500); $enc = Verification::lockText(1, 1, $long);
ok('a description cannot be moved to another row, and the longest one fits', $x && strlen($enc) <= 2800 && Verification::openText(['verification_id' => 1, 'seq' => 1, 'narration' => null, 'narration_enc' => $enc]) === $long);

// Rows from before the change, enough of them to stop the command half way
$old = $up($o, 'clean.csv', 'LOAN-T2'); $one = $raw($old)[0]; unset($one['id']); $many = 3000;
$ins = Db::pdo()->prepare('INSERT INTO statement_transactions (' . implode(',', array_keys($one)) . ') VALUES (' . implode(',', array_fill(0, count($one), '?')) . ')');
Db::pdo()->beginTransaction();
foreach ($want as $i => $t) Db::q('UPDATE statement_transactions SET narration=?, narration_enc=NULL WHERE verification_id=? AND seq=?', [$t, $old['id'], $i + 1]);
for ($i = 26; $i <= $many; $i++) $ins->execute(array_values(array_merge($one, ['seq' => $i, 'narration' => "NEFT INVENTED PAYER $i", 'narration_enc' => null])));
Db::pdo()->commit();
$all = [...$want, ...array_map(fn($i) => "NEFT INVENTED PAYER $i", range(26, $many))];
ok('the search and the data check notice readable descriptions', $readable() !== [] && str_contains($cmd('check-data')[1], "$many transaction description(s) are not encrypted"));
$p = proc_open([PHP_BINARY, __DIR__ . '/../bin/encrypt-descriptions.php'], [['pipe', 'r'], ['pipe', 'w'], ['file', "$dir/enc.log", 'w']], $io, null, null, ['bypass_shell' => true]);
fgets($io[1]); proc_terminate($p, 9); fclose($io[0]); fclose($io[1]); proc_close($p);
$left = count($plain($old)); $mixed = $texts($old) === $all;
[$code, $said] = $cmd('encrypt-descriptions');
ok('encryption stopped half way loses nothing, and continues', $left > 0 && $left < $many && $mixed && $code === 0 && !$plain($old) && $texts($old) === $all && $readable() === [] && !str_contains($said, 'NEFT'));
ok('running it again changes nothing', $cmd('encrypt-descriptions')[0] === 0 && $texts($old) === $all && $cmd('encrypt-descriptions', 'x')[0] === 1);

if (Db::isMysql()) { // SQLite cannot change a column like this
    // Only the change for descriptions, because "down" always undoes the newest one.
    mkdir("$dir-m1"); foreach (glob(__DIR__ . '/../database/migrations/001_*.sql') as $f) copy($f, "$dir-m1/" . basename($f)); putenv("FINTRUST_MIGRATIONS=$dir-m1");
    $cmd('migrate', 'mark'); $before = $raw($c);
    $no = $cmd('migrate', 'down'); $same = $raw($c) == $before && $texts($old) === $all;
    ok('the database change is not undone while descriptions are encrypted', $no[0] === 1 && $same);
    $cmd('encrypt-descriptions', 'undo'); $back = count($plain($old)) === $many && $texts($c) === $want;
    $down = $cmd('migrate', 'down'); $x = Db::one('SELECT * FROM statement_transactions LIMIT 1');
    ok('undo, then down, gives the old table with every description', $back && $down[0] === 0 && !array_key_exists('narration_enc', $x) && array_column($raw($old), 'narration') === $all);
    $u2 = $cmd('migrate', 'up'); $half = $texts($old) === $all; $cmd('encrypt-descriptions');
    ok('up, then the command, encrypts them again', $u2[0] === 0 && $half && $texts($old) === $all && $texts($c) === $want && !$plain($c) && $readable() === []);
    Db::pdo()->exec('DROP TABLE schema_migrations'); putenv('FINTRUST_MIGRATIONS'); array_map('unlink', glob("$dir-m1/*")); rmdir("$dir-m1");
}

// Findings and reports from before this change could quote the page
$quote = '"NEFT INVENTED PAYEE" and "5,000.00" share one place, 10 points from the left and 20 from the top.'; $unsure = 'UPI/9876543210.INVENTED (41%); 18,45O.50 (57%)';
foreach (['TEXT_OVERLAP' => $quote, 'SCAN_AMOUNT_UNSURE' => $unsure] as $k => $t) Db::insert('findings', ['tenant_id' => $tid, 'verification_id' => $c['id'], 'dimension' => 'document_integrity', 'reason_code' => $k, 'result' => 'warning', 'severity' => 'low', 'confidence' => 'low', 'title' => 'Old', 'evidence' => $t, 'explanation' => 'x']);
Verification::decide($B['reviewer'], Verification::find($tid, $c['reference']), 'returned', 'Invented question'); $rep = Verification::report($c);
$f = Forensics::pdf(__DIR__ . '/audit/07-white-box-new-figure.pdf', ''); $f = array_values(array_filter($f, fn($x) => $x['code'] === 'TEXT_OVERLAP'));
if ($has !== 127) {
    $saved = fn(string $e) => [['title' => $f[0][4], 'evidence' => $e, 'reason_code' => 'TEXT_OVERLAP', 'page_no' => $f[0][7]]];
    $boxes = fn(string $e) => Forensics::evidence(__DIR__ . '/audit/07-white-box-new-figure.pdf', $saved($e), []);
    $worded = $titles($pdf($put(50, 700, 'NEFT INVENTED PAYEE') . $put(50, 700, '9,000.00', 'F2')))['Text sits on top of other text'][5];
    ok('a finding about overlapping text names figures but no words, and is still marked on the page', str_contains($worded, '[text]') && str_contains($worded, '"9,000.00"') && !str_contains($worded, 'INVENTED') && $f && $boxes($f[0][5]));
    $t = "$dir/worded.pdf"; file_put_contents($t, $pdf($put(50, 700, 'NEFT INVENTED PAYEE') . $put(50, 700, '9,000.00', 'F2')));
    $mark = fn(string $e) => Forensics::evidence($t, [['title' => 'Text sits on top of other text', 'evidence' => $e, 'reason_code' => 'TEXT_OVERLAP', 'page_no' => 1]], []);
    ok('an older finding that quotes words is marked on the page as well', $mark($worded) && $mark($worded) == $mark(str_replace('[text]', '"NEFT INVENTED PAYEE"', $worded)));
}
ok('unclear amounts hide letters and long numbers', Scan::figure($unsure) === '???/?.???????? (41%); 18,45?.50 (57%)');

// Removal after description_days
$aged = gmdate('Y-m-d H:i:s', time() - 100 * 86400); foreach ([$c, $old] as $v) Db::q('UPDATE verifications SET created_at=? WHERE id=?', [$aged, $v['id']]);
unset($GLOBALS['config']['description_days']); $scanner(''); $x = $cmd('purge');
ok('without the setting nothing is removed, and purge says so', $x[0] === 0 && str_contains($x[1], 'no description was removed') && $texts($c) === $want);
$GLOBALS['config']['description_days'] = 90; $scanner(''); $young = $up($o, 'clean.csv', 'LOAN-T3');
$late = str_contains($cmd('check-data')[1], '2 case(s) keep descriptions past'); $keep = array_map(fn($r) => array_diff_key($r, ['narration' => 1, 'narration_enc' => 1]), $raw($c));
$x = $cmd('purge'); $now = Verification::transactions($c);
ok('old descriptions are removed, and dates, amounts and balances stay', $late && str_contains($x[1], 'descriptions of 2 case(s)') && array_unique($texts($c)) === [null] && !array_filter(array_column($raw($c), 'narration_enc')) && array_map(fn($r) => array_diff_key($r, ['narration' => 1, 'narration_enc' => 1]), $raw($c)) == $keep && $texts($young) === $want);
$log = Db::one("SELECT detail FROM audit_events WHERE tenant_id=? AND action='descriptions_removed' AND target=?", [$tid, $c['reference']]);
ok('removal is in the audit log, and a second run finds nothing', $log && $log['detail'] === 'older than 90 days' && audit_broken_at($tid) === null && str_contains($cmd('purge')[1], 'descriptions of 0 case(s)') && !str_contains($cmd('check-data')[1], 'keep descriptions past'));
$ev = array_column(Verification::findingsFor($c), 'evidence', 'reason_code'); $rep2 = Verification::report($c);
ok('old quotes leave the findings, while the sealed report is untouched and passes its check code', str_starts_with($ev['TEXT_OVERLAP'], '[text] and "5,000.00" share one place, 10 points') && !str_contains($ev['SCAN_AMOUNT_UNSURE'], 'INVENTED') && $rep2 === $rep && str_contains($rep['snapshot_json'], 'INVENTED PAYEE') && Verification::checkReport($c['reference'], Verification::code($rep['seal']))['latest'] === true);

// Pages and checks without descriptions
$code = Auth::enableTwoStep($me($o['id']), $secret, $at(0))[0]; $signin($o['email']); $go('/login/code'); $go('/login/code', ['code' => $code]); $p = "/app/verifications/{$c['reference']}"; $gone = Verification::REMOVED;
$page = $go($p) === '200' && substr_count($body, $gone) >= 25; $csv = $go("$p/transactions") === '200' && substr_count($body, "[$gone]") === 25; $rp = $go("$p/report") === '200';
ok('case page, CSV and report open, and say that descriptions were removed', $page && $csv && $rp);
$go("$p/income"); $x = $go("$p/income", ['applicant' => 'A', 'employer' => 'Zenith Example', 'salary' => '99,000', 'basis' => 'net']);
ok('the income report does not hold missing descriptions against the applicant', $x === '200' && str_contains($body, 'Inconclusive') && str_contains($body, 'descriptions were removed after the retention period'));
$t = array_map(fn($m) => ['seq' => $m, 'txn_date' => "2026-0$m-01", 'credit' => '70000.00', 'narration' => null, 'category' => 'likely_salary'], range(1, 6)); $r = Income::compare($t, 'Example Mills', 7000000, 'net', '2026-01-01', '2026-06-30');
ok('credits that lost their description are shown as not compared', $r['hidden'] && $r['result'] === 'inconclusive' && $r['other']['count'] === 6 && str_contains($r['text'], 'could not be matched'));
file_put_contents("$dir/again.csv", file_get_contents("$S/clean.csv") . "\n"); $c2 = Verification::find($tid, Verification::create($who($o), ['name' => 'again.csv', 'tmp_name' => "$dir/again.csv", 'size' => filesize("$dir/again.csv"), 'error' => 0], ['customer_ref' => 'LOAN-T1'] + $meta, ''));
$m = array_values(array_filter(Verification::findingsFor($c2), fn($x) => $x['reason_code'] === 'MATCHES_EARLIER_FILE'))[0] ?? null;
ok('comparison with such an earlier file still works, and says what it could not compare', $m && str_contains($m['explanation'], 'only dates, amounts and balances were compared'));
Auth::disableTwoStep($me($o['id']), 'test');
$GLOBALS['config'] = $was;
