<?php
// php -d extension=gd -d extension=zip tests/phase1.php     Writes tests/phase1-results.json and prints a table.
// Makes INVENTED statements in the style of three banks, in every format, with known answers, and measures the program with tests/validate.php.
// The styles follow what the developer knows of the banks' layouts. They were NOT compared with real files, so this is no evidence of accuracy on real statements.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
foreach (['gd', 'zip'] as $x) if (!extension_loaded($x)) exit("Run: php -d extension=gd -d extension=zip tests/phase1.php\n");
$root = dirname(__DIR__); $W = sys_get_temp_dir() . '/ft-phase1-' . bin2hex(random_bytes(4)); mkdir($W, 0700);
$poppler = getenv('POPPLER_DIR') ?: (glob("$root/tools/poppler/*/Library/bin")[0] ?? '');
file_put_contents("$W/config.php", '<?php return ' . var_export(['db' => ['dsn' => "sqlite:$W/t.db", 'user' => '', 'pass' => ''], 'app_key' => base64_encode(random_bytes(32)), 'storage_dir' => $W, 'max_upload_mb' => 15, 'retention_days' => 1, 'poppler_dir' => $poppler,
    'tesseract_dir' => getenv('TESSERACT_DIR') ?: (is_file('C:/Program Files/Tesseract-OCR/tesseract.exe') ? 'C:/Program Files/Tesseract-OCR' : '')], true) . ';');
putenv("FINTRUST_CONFIG=$W/config.php");
require "$root/src/bootstrap.php";

require __DIR__ . '/statements.php';

// ---- Make every case ----
$COLS = explode(',', 'id,bank,kind,file,locked,consent,checked_by,transactions,opening,closing,debits,credits,adds_up,change,rows_file,bank_shown,account_last4,ifsc_shown,period_from,period_to,salary_rows,emi_rows');
$dup = [];
foreach ($BANKS as $code => $b) {
    $in = "$W/$code"; $F = "$in/files"; mkdir($F, 0700, true); $reg = [$COLS];
    /** $shown: the rows a person sees. $p: the period printed. */
    $add = function (string $id, string $file, array $shown, string $change = '', bool $adds = true, array $p = ['2026-04-01', '2026-06-30'], ?int $close = null) use (&$reg, $F, $b, $code) {
        $truth = [['Date', 'Description', 'Debit', 'Credit', 'Balance']]; foreach ($shown as $x) $truth[] = [$x['date'], $x['text'], Money::dec($x['dr']), Money::dec($x['cr']), Money::dec($x['bal'])]; csv_file("$F/$id-truth.csv", $truth);
        $nums = fn(string $k) => implode(' ', array_map(fn($i) => $i + 1, array_keys(array_filter($shown, fn($x) => $x['kind'] === $k)))) ?: 'none';
        $reg[] = ["$code-$id", $b['name'], $change ? 'altered' : 'genuine', $file, 'no', 'INVENTED', 'generator', count($shown), '25000.00', Money::dec($close ?? end($shown)['bal']), Money::dec(total($shown, 'dr')), Money::dec(total($shown, 'cr')), $adds ? 'yes' : 'no', $change, "$id-truth.csv", $b['name'], substr($b['acct'], -4), $b['ifsc'], $p[0], $p[1], $nums('salary'), $nums('emi')];
    };
    $two = rows($b, 11 + strlen($code), 60); $one = rows($b, 77 + strlen($code), 24);
    [$pg] = draw($code, $two); pdf("$F/native.pdf", $pg); $add('PDF', 'native.pdf', $two);
    $scan = pictures("$F/native.pdf", 'jpeg'); pdf("$F/scan.pdf", [], $scan); $add('SCAN', 'scan.pdf', $two);
    [$pg1] = draw($code, $one); pdf("$W/$code-one.pdf", $pg1);
    file_put_contents("$F/page.png", pictures("$W/$code-one.pdf", 'png')[0]); $add('PNG', 'page.png', $one);
    $jpg = pictures("$W/$code-one.pdf", 'jpeg')[0]; file_put_contents("$F/page.jpg", $jpg); $add('JPG', 'page.jpg', $one);
    file_put_contents("$F/photo-good.jpg", photo($jpg, false)); $add('PHOTO-GOOD', 'photo-good.jpg', $one);
    file_put_contents("$F/photo-poor.jpg", photo($jpg, true)); $add('PHOTO-POOR', 'photo-poor.jpg', $one);
    xlsx_file("$F/sheet.xlsx", cells($code, $two)); $add('XLSX', 'sheet.xlsx', $two);
    csv_file("$F/sheet.csv", cells($code, $two)); $add('CSV', 'sheet.csv', $two);
    if ($code === 'SBI') { [$x] = draw($code, $two, ['wrap' => true]); pdf("$F/wrapped.pdf", $x); $add('PDF-DATE-2-LINES', 'wrapped.pdf', $two); csv_file("$F/sheet.xls", cells($code, $two), "\t"); $add('XLS-TEXT', 'sheet.xls', $two); }

    // Altered copies of the native PDF
    $sal = 20; $up = $two; $up[$sal]['cr'] += 4000000; $c0 = end($two)['bal'];
    [$x] = draw($code, $up, ['printed' => $two]); pdf("$F/a1.pdf", $x); $add('ALT-AMOUNT', 'a1.pdf', $up, 'One salary raised by 40,000', false);
    $redo = balances($up);
    // Only the totals still give it away. SBI's style prints none, so there this equals ALT-REBUILT.
    if ($code !== 'SBI') { [$x] = draw($code, $redo, ['printed' => $two]); pdf("$F/a2.pdf", $x); $add('ALT-BALANCES', 'a2.pdf', $redo, 'Salary raised, every balance redone, printed totals left', false, close: $code === 'HDFC' ? $c0 : null); } // ICICI's style prints it only in the total line, without a name
    $less = $two; unset($less[42]); $less = balances(array_values($less)); // the third EMI
    [$x] = draw($code, $less, ['printed' => $two]); pdf("$F/a3.pdf", $x); $add('ALT-ROW-GONE', 'a3.pdf', $less, $code === 'SBI' ? 'One EMI removed, balances redone' : 'One EMI removed, balances redone, printed totals left', $code === 'SBI', close: $code === 'HDFC' ? $c0 : null);
    [$x] = draw($code, $two, ['box' => [$sal, '1,02,000.00']]); pdf("$F/a4.pdf", $x); $add('ALT-WHITE-BOX', 'a4.pdf', $up, 'White box over a salary, new figure typed on it', false);
    [$x] = draw($code, $redo); pdf("$F/a5.pdf", $x); $add('ALT-REBUILT', 'a5.pdf', $redo, 'Whole statement rebuilt with a higher salary; everything adds up');
    pdf("$F/a6.pdf", [], pictures("$F/a5.pdf", 'jpeg')); $add('ALT-REBUILT-SCAN', 'a6.pdf', $redo, 'The rebuilt statement printed and scanned');
    [$x] = draw($code, $two, ['period' => ['2026-01-01', '2026-06-30']]); pdf("$F/a7.pdf", $x); $add('ALT-PERIOD', 'a7.pdf', $two, 'Printed period changed from 3 to 6 months', true, ['2026-01-01', '2026-06-30']);
    // Altered pictures: a strip in slightly different grey is pasted over figures
    [$x, $spot] = draw($code, $one); $sal1 = 8; $up1 = $one; $up1[$sal1]['cr'] += 4000000;
    $paste = function (array $changes, string $file) use ($jpg, $spot) { $g = imagecreatefromstring($jpg); $k = 200 / 72; $bg = imagecolorallocate($g, 246, 246, 244); $ink = imagecolorallocate($g, 20, 20, 20); $font = getenv('WINDIR') . '/Fonts/arial.ttf';
        foreach ($changes as $at => $t) { [, $x, $y, $w] = $spot[$at]; $r = ($x + $w) * $k; $l = min($x, $x + $w - wide($t, 7.5)) * $k - 6; imagefilledrectangle($g, (int)$l, (int)(($y - 7) * $k), (int)$r + 4, (int)(($y + 2) * $k), $bg); $bx = imagettfbbox(7.5 * $k * 0.75, 0, $font, $t); imagettftext($g, 7.5 * $k * 0.75, 0, (int)($r - $bx[2]), (int)($y * $k), $ink, $font, $t); }
        file_put_contents($file, jpeg($g, 90)); };
    $M = fn(int $x) => Money::rupees(Money::dec($x));
    $paste(["{$sal1}cr" => $M($up1[$sal1]['cr'])], "$F/i1.jpg"); $add('ALT-PHOTO-AMOUNT', 'i1.jpg', $up1, 'Figure pasted over a salary in a picture', false);
    $all = balances($up1); $ch = ["{$sal1}cr" => $M($up1[$sal1]['cr'])]; foreach ($all as $i => $r) if ($i >= $sal1) $ch["{$i}bal"] = $M($r['bal']);
    $paste($ch, "$F/i2.jpg"); $add('ALT-PHOTO-BALANCES', 'i2.jpg', $all, $code === 'SBI' ? 'Salary and every later balance pasted in a picture' : 'Salary and every later balance pasted in a picture, printed totals left', $code === 'SBI', close: $code === 'HDFC' ? end($one)['bal'] : null);
    csv_file("$F/a8.csv", cells($code, $redo)); $add('ALT-CSV', 'a8.csv', $redo, 'CSV edited: salary raised, balances redone');
    csv_file("$in/cases.csv", $reg);
    // Duplicates: the same content as another file, and for another customer
    [$x] = draw($code, $two); $same = file_get_contents("$F/native.pdf"); file_put_contents("$W/$code-resaved.pdf", str_replace('(Invented sample)', '(Invented Sample)', $same));
    $dup[$code] = [["$F/native.pdf", 'A', null, 'First upload'], ["$F/native.pdf", 'A', 'REPEAT_FILE', 'Same file, same customer'], ["$F/native.pdf", 'B', 'REPEAT_FILE', 'Same file, another customer'],
        ["$F/a5.pdf", 'A', 'DIFFERS_FROM_EARLIER_FILE', 'Rebuilt statement, same customer sent the original before'], ["$W/$code-resaved.pdf", 'C', '*', 'Same statement with one byte changed, another customer'], ["$F/scan.pdf", 'D', '*', 'Scan of the same statement, another customer']];
}
if (in_array('--files-only', $argv, true)) exit("$W\n");

// ---- Measure: the three banks at the same time ----
$jobs = []; $t0 = microtime(true);
foreach ($BANKS as $code => $_) {
    mkdir("$W/$code/out"); $log = fopen("$W/$code/log.txt", 'w');
    $jobs[$code] = proc_open([PHP_BINARY, __DIR__ . '/validate.php', '--demo'], [['pipe', 'r'], $log, $log], $pipes, null, ['FINTRUST_VALIDATION_IN' => "$W/$code", 'FINTRUST_VALIDATION_OUT' => "$W/$code/out", 'OMP_THREAD_LIMIT' => '1'] + getenv(), ['bypass_shell' => true]);
}
foreach ($jobs as $j) proc_close($j);
$res = ['about' => 'INVENTED FILES in the style of three banks. Not evidence about real statements.', 'banks' => []];
foreach ($BANKS as $code => $_) { $f = glob("$W/$code/out/v*/results.json")[0] ?? exit("$code failed:\n" . file_get_contents("$W/$code/log.txt")); $x = json_decode(file_get_contents($f), true); $res['facts'] ??= $x['facts']; $res['banks'][$code] = ['measures' => array_values($x['by_bank'])[0], 'cases' => $x['cases']]; }
unset($res['facts']['Register (SHA-256)']);
Db::createSchema(); $who = ['tenant_id' => Db::insert('tenants', ['name' => 'Phase 1', 'created_at' => now()]), 'created_by' => null, 'api_key_id' => null, 'actor' => 'phase1'];
foreach ($dup as $code => $list) foreach ($list as $i => [$path, $cust, $want, $what]) {
    $t = microtime(true); $v = Verification::find($who['tenant_id'], Verification::create($who, ['name' => basename($path), 'tmp_name' => $path, 'size' => filesize($path), 'error' => 0], ['customer_ref' => "$code-$cust", 'legal_basis' => 'consent', 'consent_note' => 'Invented'], ''));
    $got = array_values(array_intersect(array_column(Verification::findingsFor($v), 'reason_code'), ['REPEAT_FILE', 'DIFFERS_FROM_EARLIER_FILE', 'MATCHES_EARLIER_FILE', 'SAME_ROWS_OTHER_CUSTOMER']));
    $res['duplicates'][] = ['id' => "$code-DUP-$i", 'what' => $what, 'signs' => $got, 'pass' => $want === null ? !$got : ($want === '*' ? (bool)$got : in_array($want, $got, true)), 'seconds' => round(microtime(true) - $t, 2)];
}
file_put_contents(__DIR__ . '/phase1-results.json', json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
foreach ($res['banks'] as $x) foreach ($x['cases'] as $r) printf("%-26s %-5s %-4s %-12s %-6s %-9s %5ss  %s\n", $r['id'], $r['format'], $r['pass'] ? 'PASS' : 'FAIL', $r['result'], $r['checks'] ? "{$r['checks']['right']}/{$r['checks']['of']}" : '-', $r['rows_expected'] ? "{$r['rows_right']}/{$r['rows_expected']}" : '-', $r['seconds'], implode(' ', [...array_map(fn($k) => "wrong:$k", array_keys($r['named_right'] + $r['figures'], false, true)), $r['message'], ...$r['signs']]));
foreach ($res['duplicates'] as $r) printf("%-26s %-4s %-60s %s\n", $r['id'], $r['pass'] ? 'PASS' : 'FAIL', $r['what'], implode(' ', $r['signs']) ?: 'nothing');
printf("\nINVENTED FILES. Measured in %.0f s. Files and reports: %s\n", microtime(true) - $t0, $W);
