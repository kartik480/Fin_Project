<?php
// php tests/validate.php          Measures accuracy on the statements listed in validation/cases.csv. See validation/README.md.
// php tests/validate.php --demo   Same measurements on invented files, to try the tool.
// php tests/validate.php --values Also writes figures.csv: the true value beside the value read. PRIVATE, it holds figures of the statement.
// Runs the same engine as the website on a throwaway database. The other result files hold no names, account numbers or descriptions.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$demo = in_array('--demo', $argv, true);
$root = dirname(__DIR__); $base = $demo ? (getenv('FINTRUST_VALIDATION_IN') ?: "$root/tests/validation-demo") : "$root/validation"; // the tests bring their own invented files
$own = !$demo && is_file("$root/config.php") ? require "$root/config.php" : [];
$dir = sys_get_temp_dir() . '/ft-valid-' . bin2hex(random_bytes(6)); mkdir($dir, 0700);
register_shutdown_function(function () use ($dir) { foreach (array_diff(@scandir($dir) ?: [], ['.', '..']) as $f) @unlink("$dir/$f"); @rmdir($dir); });
file_put_contents("$dir/config.php", '<?php return ' . var_export(['db' => ['dsn' => "sqlite:$dir/t.db", 'user' => '', 'pass' => ''], 'app_key' => base64_encode(random_bytes(32)), 'storage_dir' => $dir, 'max_upload_mb' => $own['max_upload_mb'] ?? 15, 'retention_days' => 1,
    'poppler_dir' => getenv('POPPLER_DIR') ?: ($own['poppler_dir'] ?? '') ?: (PHP_OS_FAMILY === 'Windows' ? glob("$root/tools/poppler/*/Library/bin")[0] ?? '' : ''),
    'tesseract_dir' => getenv('TESSERACT_DIR') ?: ($own['tesseract_dir'] ?? '') ?: (is_file('C:/Program Files/Tesseract-OCR/tesseract.exe') ? 'C:/Program Files/Tesseract-OCR' : '')], true) . ';');
putenv("FINTRUST_CONFIG=$dir/config.php");
require "$root/src/bootstrap.php";

/** Set these BEFORE a run, not after seeing the results. Rates are in percent. */
const TARGETS = [
    'files_per_bank' => 30,     // genuine files of one bank, and altered files of one bank
    'figures_right'  => 100.0,  // genuine files read: count, opening, closing and both totals all exact
    'rows_right'     => 99.9,   // genuine rows with date, debit, credit and balance all exact
    'reconciled'     => 100.0,  // files where "adds up" or "does not add up" was judged correctly
    'false_alarms'   => 5.0,    // at most
    'caught'         => 90.0,   // altered files
    'refused'        => 5.0,    // genuine files that could not be read, at most
];
// These warnings describe reading quality or the customer's payments. They do not count as catching an alteration.
const NOT_ALARM = ['ROWS_UNREAD', 'COLUMNS_INFERRED', 'SCAN_AMOUNT_UNSURE', 'REPEAT_FILE', 'SAME_ROWS_OTHER_CUSTOMER', ...Rules::CODES];
// These depend on reading correctly, so a misread file does not count as caught when they are the only signs.
const ARITHMETIC = ['BALANCE_BREAK', 'BALANCE_BREAK_MORE', 'CLOSING_MISMATCH', 'TOTALS_MISMATCH', 'DATES_OUT_OF_ORDER', 'DUPLICATE_ROW', 'FUTURE_DATE'];
const SUMS = ['BALANCE_BREAK', 'BALANCE_BREAK_MORE', 'CLOSING_MISMATCH', 'TOTALS_MISMATCH'];

// ---- Read and check the register ----
$COLS = ['id', 'bank', 'kind', 'file', 'locked', 'consent', 'checked_by', 'transactions', 'opening', 'closing', 'debits', 'credits', 'adds_up', 'change', 'rows_file'];
$MORE = ['bank_shown', 'account_last4', 'ifsc_shown', 'period_from', 'period_to', 'salary_rows', 'emi_rows']; // optional: registers made before these columns still work
$reg = "$base/cases.csv";
if (!is_file($reg)) exit("No register yet. Copy validation/cases.example.csv to validation/cases.csv and follow validation/README.md.\n");
$raw = preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents($reg));
$fh = fopen('php://temp', 'r+'); fwrite($fh, $raw); rewind($fh);
$head = array_map('trim', fgetcsv($fh, 0, ',', '"', '') ?: []);
if (!in_array($head, [$COLS, [...$COLS, ...array_slice($MORE, 0, 3)], [...$COLS, ...$MORE]], true)) exit("The first line of cases.csv must be:\n" . implode(',', [...$COLS, ...$MORE]) . "\nThe last seven columns may be left out, or only the last four.\n");
$cases = []; $problems = []; $line = 1; $ids = []; $shas = [];
while (($c = fgetcsv($fh, 0, ',', '"', '')) !== false) {
    $line++;
    if ($c === [null] || implode('', $c) === '') continue;
    if (count($c) !== count($head)) { $problems[] = "Line $line: " . count($c) . ' columns instead of ' . count($head) . '. Put quotes around amounts with commas.'; continue; }
    $c = array_combine($head, array_map('trim', $c)) + array_fill_keys($MORE, ''); $bad = [];
    if (!preg_match('/^[A-Za-z0-9-]{1,30}$/', $c['id']) || preg_match('/\d{6}/', $c['id'])) $bad[] = 'id must be a short code such as HDFC-001, not an account number';
    if (isset($ids[$c['id']])) $bad[] = 'id is used twice';
    $ids[$c['id']] = true;
    if ($c['bank'] === '') $bad[] = 'bank is empty';
    if (!in_array($c['kind'], ['genuine', 'altered'], true)) $bad[] = 'kind must be genuine or altered';
    foreach (['locked', 'adds_up'] as $k) if (!in_array($c[$k], ['yes', 'no'], true)) $bad[] = "$k must be yes or no";
    if ($c['consent'] === '') $bad[] = 'consent record is missing';
    if ($c['checked_by'] === '') $bad[] = 'checked_by is empty';
    if (!ctype_digit($c['transactions'])) $bad[] = 'transactions must be a whole number';
    foreach (['opening', 'closing', 'debits', 'credits'] as $k) if (Money::parse($c[$k]) === null && !($k === 'opening' && $c[$k] === '')) $bad[] = "$k is not an amount";
    if ($c['kind'] === 'altered' && $c['change'] === '') $bad[] = 'say what was changed';
    if ($c['account_last4'] !== '' && !preg_match('/^\d{4}$/', $c['account_last4'])) $bad[] = 'account_last4 must be exactly 4 digits. Excel removes zeros at the front; format the column as text';
    if ($c['ifsc_shown'] !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $c['ifsc_shown'])) $bad[] = 'ifsc_shown must look like ABCD0123456';
    if ($c['bank_shown'] !== '' && !in_array($c['bank_shown'], Statement::BANKS, true)) $bad[] = 'bank_shown must be one of: ' . implode(', ', Statement::BANKS) . '. Leave it empty for another bank';
    foreach (['period_from', 'period_to'] as $k) if ($c[$k] !== '' && !Statement::date($c[$k])) $bad[] = "$k is not a date";
    foreach (['salary_rows', 'emi_rows'] as $k) if (!preg_match('/^(none|\d+( \d+)*)?$/', $c[$k])) $bad[] = "$k must be transaction numbers with spaces between, such as 3 14 27, or none";
    foreach (['file', 'rows_file'] as $k) if ($c[$k] !== '' || $k === 'file') {
        if (basename($c[$k]) !== $c[$k] || !is_file("$base/files/{$c[$k]}")) $bad[] = "$k was not found in the files folder";
    }
    if (!$bad) {
        $c['sha'] = hash_file('sha256', "$base/files/{$c['file']}");
        if (isset($shas[$c['sha']])) $bad[] = 'same file as ' . $shas[$c['sha']];
        $shas[$c['sha']] = $c['id'];
    }
    foreach ($bad as $b) $problems[] = "Line $line ({$c['id']}): $b.";
    $cases[] = $c;
}
if ($problems) { echo "Fix cases.csv first:\n" . implode("\n", $problems) . "\n"; exit(2); }
if (!$cases) exit("cases.csv has no cases.\n");

// ---- Run each case ----
Db::createSchema();
$tenant = Db::insert('tenants', ['name' => 'Validation', 'created_at' => now()]);
$who = ['tenant_id' => $tenant, 'created_by' => null, 'api_key_id' => null, 'actor' => 'validation'];

/**
 * Pairs true rows with read rows and counts how often each field is right. The closest pairs are made first.
 * A row that shares neither its balance nor both date and amount with a read row counts as wrong in every field.
 */
function fields(array $want, array $got): array
{
    $n = array_fill_keys(['row', 'date', 'amounts', 'balance', 'narration'], 0);
    foreach ([['date', 'amounts', 'balance', 'narration'], ['date', 'amounts', 'balance'], ['date', 'amounts', 'narration'], ['amounts', 'balance'], ['date', 'balance'], ['date', 'amounts'], ['balance']] as $same) {
        $key = fn(array $r) => implode('|', array_map(fn($k) => $r[$k], $same)); $free = [];
        foreach ($got as $i => $r) $free[$key($r)][] = $i;
        foreach ($want as $j => $r) {
            if (empty($free[$key($r)])) continue;
            $i = array_shift($free[$key($r)]); $ok = array_filter(array_keys($r), fn($k) => $r[$k] === $got[$i][$k]);
            foreach ($ok as $k) $n[$k]++;
            if (!array_diff(['date', 'amounts', 'balance'], $ok)) $n['row']++;
            unset($want[$j], $got[$i]);
        }
    }
    return $n;
}
// Spaces and capitals are ignored in descriptions, because a PDF breaks long ones over lines.
$plain = fn(string $date, int $dr, int $cr, int $bal, string $text) => ['date' => $date, 'amounts' => "$dr/$cr", 'balance' => $bal, 'narration' => mb_strtolower(preg_replace('/\s+/u', '', $text))];
$out = []; $values = [['case', 'figure', 'true value', 'program read', 'equal']];
foreach ($cases as $n => $c) {
    $note = function (string $k, string $true, string $read, bool $same) use (&$values, $c) { $values[] = [$c['id'], $k, $true, $read, $same ? 'yes' : 'no']; };
    $path = "$base/files/{$c['file']}"; $pw = '';
    if ($c['locked'] === 'yes') { echo "Password for {$c['id']} (used once, not saved): "; $pw = rtrim((string)fgets(STDIN), "\r\n"); }
    $r = ['id' => $c['id'], 'bank' => $c['bank'], 'kind' => $c['kind'], 'sha256' => $c['sha'], 'format' => strtoupper(pathinfo($c['file'], PATHINFO_EXTENSION)), 'type' => null, 'outcome' => 'read', 'message' => '', 'seconds' => null, 'pages' => null,
        'figures' => [], 'figures_right' => null, 'rows_expected' => null, 'rows_right' => null, 'rows_extra' => null, 'fields_right' => [], 'named_right' => [], 'scan_confidence' => null, 'adds_up_right' => null, 'alarm' => null, 'signs' => [], 'result' => '', 'checks' => null, 'pass' => false];
    $t = hrtime(true);
    try {
        $ref = Verification::create($who, ['name' => $c['file'], 'tmp_name' => $path, 'size' => filesize($path), 'error' => 0], ['customer_ref' => "CASE-$n", 'legal_basis' => 'consent', 'consent_note' => 'Validation'], $pw);
        $r['seconds'] = round((hrtime(true) - $t) / 1e9, 2);
        $v = Verification::find($tenant, $ref); $tx = Verification::transactions($v); $f = Verification::findingsFor($v);
        $r['type'] = in_array('SCAN_READ', array_column($f, 'reason_code'), true) ? 'scan' : $v['file_type'];
        $r['pages'] = max(array_map('intval', array_column($tx, 'page_no')));
        $r['figures'] = ['transactions' => count($tx) === (int)$c['transactions']]; $note('transactions', $c['transactions'], (string)count($tx), $r['figures']['transactions']);
        foreach (['opening' => 'opening_balance', 'closing' => 'closing_balance', 'debits' => 'total_debits', 'credits' => 'total_credits'] as $k => $col) if ($c[$k] !== '') { $r['figures'][$k] = Money::parse($c[$k]) === Money::parse((string)$v[$col]); $note($k, $c[$k], (string)$v[$col], $r['figures'][$k]); }
        $r['figures_right'] = !in_array(false, $r['figures'], true);
        // Only right or wrong is kept here. The value itself goes only to figures.csv, with --values.
        $said = array_column($f, 'evidence', 'reason_code');
        $ifsc = preg_match('/IFSC code (\w{11})/', $said['BANK_NAMED'] ?? '', $x) ? $x[1] : '';
        foreach (['bank_shown' => (string)$v['bank_name'], 'account_last4' => substr((string)$v['account_mask'], -4), 'ifsc_shown' => $ifsc] as $k => $x) if ($c[$k] !== '') { $r['named_right'][$k] = $c[$k] === $x; $note($k, $c[$k], $x, $r['named_right'][$k]); }
        $p = json_decode($v['summary_json'], true)['printed_period'] ?? [$v['period_from'], $v['period_to']];
        foreach (['period_from', 'period_to'] as $i => $k) if ($c[$k] !== '') { $r['named_right'][$k] = Statement::date($c[$k]) === $p[$i]; $note($k, Statement::date($c[$k]), (string)$p[$i], $r['named_right'][$k]); }
        foreach (['salary_rows' => ['salary', 'likely_salary'], 'emi_rows' => ['emi', 'likely_emi']] as $k => $x) if ($c[$k] !== '') { $got = implode(' ', array_column(array_filter($tx, fn($t) => in_array($t['category'], $x, true)), 'seq')) ?: 'none'; $r['named_right'][$k] = $c[$k] === $got; $note($k, $c[$k], $got, $r['named_right'][$k]); }
        if (preg_match('/Lowest confidence (\d+)%, average (\d+)%/', $said['SCAN_READ'] ?? '', $x)) $r['scan_confidence'] = ['lowest' => (int)$x[1], 'average' => (int)$x[2]];
        $signs = array_values(array_unique(array_column(array_filter($f, fn($x) => in_array($x['result'], ['failed', 'warning'], true)), 'reason_code')));
        $r['signs'] = $signs; $alarm = array_diff($signs, NOT_ALARM);
        $r['alarm'] = (bool)$alarm;
        $r['adds_up_right'] = !array_intersect($signs, SUMS) === ($c['adds_up'] === 'yes'); $note('adds_up', $c['adds_up'], array_intersect($signs, SUMS) ? 'no' : 'yes', $r['adds_up_right']);
        if ($c['kind'] === 'genuine') $r['result'] = $alarm ? 'false alarm' : 'clean';
        else $r['result'] = !$alarm ? 'missed' : (!$r['figures_right'] && !array_diff($alarm, ARITHMETIC) ? 'unclear' : 'caught');
        if ($c['rows_file'] !== '') {
            $p = "$base/files/{$c['rows_file']}";
            $truth = Statement::read($p, strtolower(pathinfo($p, PATHINFO_EXTENSION)) === 'xlsx' ? 'xlsx' : 'csv');
            if ($truth['skipped']) throw new LogicException('rows_file has lines that cannot be read: ' . implode(', ', array_slice($truth['skipped'], 0, 5)));
            $right = fields(array_map(fn($x) => $plain($x['date'], $x['debit'], $x['credit'], $x['balance'], $x['narration']), $truth['rows']),
                array_map(fn($x) => $plain($x['txn_date'], Money::parse((string)$x['debit']), Money::parse((string)$x['credit']), Money::parse((string)$x['balance']), $x['narration']), $tx));
            $r['rows_expected'] = count($truth['rows']); $r['rows_right'] = $right['row']; $r['rows_extra'] = count($tx) - $right['row'];
            unset($right['row']); $r['fields_right'] = $right;
        }
        // One case: how many of its checks are right. A row check is right only when it is right in every row.
        $done = [...array_values($r['named_right']), ...array_values($r['figures']), ...array_map(fn($x) => $x === $r['rows_expected'], array_values($r['fields_right'])), $r['adds_up_right']];
        $r['checks'] = ['right' => count(array_filter($done)), 'of' => count($done)];
        $r['pass'] = $c['kind'] === 'altered' ? $r['result'] === 'caught' : $r['result'] === 'clean' && !in_array(false, $done, true) && !$r['rows_extra'];
    } catch (StatementError $x) { $r['outcome'] = 'refused'; $r['message'] = $x->getMessage(); $r['result'] = 'refused'; $r['seconds'] = round((hrtime(true) - $t) / 1e9, 2); }
    catch (Throwable $x) { $r['outcome'] = 'error'; $r['message'] = $x instanceof LogicException ? $x->getMessage() : get_class($x) . ' in ' . basename($x->getFile()) . ' line ' . $x->getLine(); $r['result'] = 'error'; }
    if ($r['outcome'] !== 'read') $note('file', '', $r['outcome'], false);
    $out[] = $r;
    printf("%-14s %-8s %-12s %-20s %s\n", $r['id'], $r['kind'], $r['result'], $r['figures_right'] === null ? '' : ($r['figures_right'] ? 'figures right' : 'figures WRONG'), $r['message'] ?: implode(' ', $r['signs']));
}

// ---- Measure ----
/** Share in percent with a 95% Wilson range. */
function share(int $k, int $n): array
{
    if (!$n) return ['k' => 0, 'n' => 0, 'rate' => null, 'low' => null, 'high' => null];
    $z = 1.96; $p = $k / $n; $d = 1 + $z * $z / $n; $m = $p + $z * $z / (2 * $n); $w = $z * sqrt($p * (1 - $p) / $n + $z * $z / (4 * $n * $n));
    return ['k' => $k, 'n' => $n, 'rate' => 100 * $p, 'low' => max(0, 100 * ($m - $w) / $d), 'high' => min(100, 100 * ($m + $w) / $d)];
}
function measure(array $set): array
{
    $g = array_filter($set, fn($r) => $r['kind'] === 'genuine'); $a = array_filter($set, fn($r) => $r['kind'] === 'altered');
    $read = array_filter($g, fn($r) => $r['outcome'] === 'read'); $all = array_filter($set, fn($r) => $r['outcome'] === 'read');
    $sec = array_filter(array_column($all, 'seconds'), fn($s) => $s !== null); sort($sec); $q = fn(float $x) => $sec ? $sec[(int)ceil($x * count($sec)) - 1] : null;
    $n = fn(array $s, callable $f) => count(array_filter($s, $f));
    $fields = []; $rows = (int)array_sum(array_column($read, 'rows_expected'));
    foreach (['bank_shown', 'account_last4', 'ifsc_shown'] as $k) { $x = array_column(array_column($read, 'named_right'), $k); $fields[$k] = share(count(array_filter($x)), count($x)); }
    foreach (['period_from', 'period_to', 'salary_rows', 'emi_rows'] as $k) if ($x = array_column(array_column($read, 'named_right'), $k)) $fields[$k] = share(count(array_filter($x)), count($x));
    foreach (['transactions', 'opening', 'closing', 'debits', 'credits'] as $k) { $x = array_column(array_column($read, 'figures'), $k); $fields[$k] = share(count(array_filter($x)), count($x)); }
    foreach (['date', 'amounts', 'balance', 'narration'] as $k) $fields[$k] = share((int)array_sum(array_column(array_column($read, 'fields_right'), $k)), $rows);
    return [
        'genuine' => count($g), 'altered' => count($a),
        'figures_right' => share($n($read, fn($r) => $r['figures_right']), count($read)),
        'rows_right' => share((int)array_sum(array_column($read, 'rows_right')), (int)(array_sum(array_column($read, 'rows_expected')) + array_sum(array_column($read, 'rows_extra')))),
        'reconciled' => share($n($all, fn($r) => $r['adds_up_right']), count($all)),
        'false_alarms' => share($n($read, fn($r) => $r['alarm']), count($read)),
        'caught' => share($n($a, fn($r) => $r['result'] === 'caught'), count($a)),
        'refused' => share($n($g, fn($r) => $r['outcome'] !== 'read'), count($g)),
        'fields' => $fields,
        'seconds_typical' => $q(0.5), 'seconds_slowest_5_percent' => $q(0.95),
    ];
}
function verdict(string $k, array $m): string
{
    $x = $m[$k]; $files = $k === 'caught' ? $m['altered'] : ($k === 'reconciled' ? min($m['genuine'], $m['altered']) : $m['genuine']);
    if (!$x['n']) return 'not measured';
    // A miss is already a miss with few files. A pass needs enough of them.
    if (in_array($k, ['false_alarms', 'refused'], true) ? $x['rate'] > TARGETS[$k] : $x['rate'] < TARGETS[$k]) return 'target missed';
    return $files < TARGETS['files_per_bank'] ? 'too few files' : 'target met';
}
$MEASURES = ['figures_right' => 'Genuine files with every figure right', 'rows_right' => 'Rows exactly right', 'reconciled' => 'Adding-up judged correctly', 'false_alarms' => 'Genuine files with a false alarm', 'caught' => 'Altered files caught', 'refused' => 'Genuine files that could not be read'];
$FIELDS = ['bank_shown' => 'Bank', 'account_last4' => 'Account number, last 4 digits', 'ifsc_shown' => 'IFSC', 'period_from' => 'Start of the period', 'period_to' => 'End of the period', 'salary_rows' => 'Salary rows, all found and no others', 'emi_rows' => 'EMI rows, all found and no others', 'transactions' => 'Number of transactions', 'opening' => 'Opening balance', 'closing' => 'Closing balance', 'debits' => 'Total debits', 'credits' => 'Total credits', 'date' => 'Date of each row', 'amounts' => 'Debit and credit of each row', 'balance' => 'Balance of each row', 'narration' => 'Description of each row'];
$banks = []; foreach ($out as $r) $banks[$r['bank']][] = $r;
ksort($banks); $m = array_map('measure', $banks); $verdicts = [];
foreach ($m as $b => $x) foreach ($MEASURES as $k => $_) $verdicts[$b][$k] = verdict($k, $x);
$types = []; foreach ($out as $r) $types[$r['type'] ?? 'not read'][] = $r;
$code = hash_init('sha256'); foreach (glob("$root/src/*.php") as $f) hash_update($code, str_replace("\r\n", "\n", file_get_contents($f)));
$ver = fn(string $s) => preg_match('/(\d+\.[\d.]+)/', $s, $x) ? $x[1] : 'not found';
$tess = config('tesseract_dir'); $tess = $tess === '' ? 'tesseract' : "$tess/tesseract" . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
$tv = Statement::run([$tess, '--version']); $pv = Statement::run([Statement::tool('pdftotext'), '-v']);
$facts = ['Run at' => ist(now()), 'Files used' => $demo ? 'INVENTED FILES. Not evidence about real statements.' : 'Files listed in validation/cases.csv', 'Program code (SHA-256)' => hash_final($code), 'Register (SHA-256)' => hash('sha256', $raw),
    'System' => PHP_OS_FAMILY . ', PHP ' . PHP_VERSION . ', Poppler ' . $ver($pv[1] . $pv[2]) . ', Tesseract ' . $ver($tv[1] . $tv[2])];

// ---- Write the evidence ----
$to = getenv('FINTRUST_VALIDATION_OUT') ? getenv('FINTRUST_VALIDATION_OUT') . '/v' : ($demo ? "$root/validation/results/demo-" : "$base/results/") . gmdate('Ymd-His'); mkdir($to, 0700, true);
file_put_contents("$to/results.json", json_encode(['facts' => $facts, 'targets' => TARGETS, 'by_bank' => $m, 'verdicts' => $verdicts, 'by_file_type' => array_map('measure', $types), 'cases' => $out], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
if (in_array('--values', $argv, true)) { $fh = fopen("$to/figures.csv", 'w'); foreach ($values as $x) fputcsv($fh, $x, ',', '"', ''); fclose($fh); }
$pc = fn(array $x) => $x['n'] ? number_format($x['rate'], $x['rate'] > 99 && $x['rate'] < 100 ? 2 : 1) . '% <small>' . "{$x['k']} of {$x['n']}; likely " . number_format($x['low'], 1) . '–' . number_format($x['high'], 1) . '%</small>' : '–';
$css = 'body{font:15px/1.5 "Segoe UI",system-ui,sans-serif;color:#14233a;max-width:1080px;margin:2rem auto;padding:0 1.5rem}h1{font-size:1.6rem;margin:0}h2{font-size:1.15rem;margin:2rem 0 .5rem}h3{font-size:1rem;margin:1.2rem 0 .3rem}table{border-collapse:collapse;width:100%}th,td{text-align:left;padding:.45rem .6rem;border-bottom:1px solid #d9dfe8;vertical-align:top}th{color:#53627a}small{display:block;color:#53627a}.met,.caught,.clean{color:#15803D}.missed,.false,.unclear,.error,.refused{color:#B91C1C}.few,.not{color:#9a5200}.demo{border:2px solid #B91C1C;color:#B91C1C;padding:.7rem 1rem;font-weight:600}code{font-size:.8rem;overflow-wrap:anywhere}.wide{overflow-x:auto}tr{break-inside:avoid}';
$h = '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Validation results</title><style>' . $css . '</style><h1>Bank statement validation results</h1><p>YEEDI FINTRUST AI, ' . e($facts['Run at']) . '</p>';
if ($demo) $h .= '<p class="demo">These files are invented. This run shows that the measuring tool works. It says nothing about real bank statements.</p>';
foreach ($m as $b => $x) {
    $h .= '<h2>' . e($b) . "</h2><p>{$x['genuine']} genuine and {$x['altered']} altered files." . ($x['seconds_typical'] !== null ? " Typical time {$x['seconds_typical']} s; 95% finished within {$x['seconds_slowest_5_percent']} s." : '') . '</p><table><tr><th>Measure</th><th>Result</th><th>Target</th><th>Verdict</th></tr>';
    foreach ($MEASURES as $k => $label) { $vd = $verdicts[$b][$k]; $h .= "<tr><td>$label</td><td>" . $pc($x[$k]) . '</td><td>' . (in_array($k, ['false_alarms', 'refused'], true) ? 'at most ' : ($k === 'rows_right' || $k === 'caught' ? 'at least ' : '')) . TARGETS[$k] . '%</td><td class="' . ['target met' => 'met', 'target missed' => 'missed', 'too few files' => 'few', 'not measured' => 'not'][$vd] . '">' . ucfirst($vd) . '</td></tr>'; }
    $h .= '</table><h3>Each field on its own</h3><table><tr><th>Field</th><th>Right in genuine files that were read</th></tr>';
    foreach ($FIELDS as $k => $label) $h .= "<tr><td>$label</td><td>" . (($x['fields'][$k]['n'] ?? 0) ? $pc($x['fields'][$k]) : 'not measured') . '</td></tr>';
    $h .= '</table>';
}
$h .= '<h2>By kind of file</h2><table><tr><th>Kind</th><th>Files</th><th>Figures right</th><th>False alarms</th><th>Caught</th></tr>';
foreach ($types as $k => $set) { $x = measure($set); $h .= '<tr><td>' . e($k) . '</td><td>' . count($set) . '</td><td>' . $pc($x['figures_right']) . '</td><td>' . $pc($x['false_alarms']) . '</td><td>' . $pc($x['caught']) . '</td></tr>'; }
$h .= '</table><h2>Every case</h2><div class="wide"><table><tr><th>Case</th><th>Format</th><th>Kind</th><th>Outcome</th><th>Pass</th><th>Checks right</th><th>Fields wrong</th><th>Rows right</th><th>Signs found</th><th>Time</th></tr>';
foreach ($out as $r) $h .= '<tr><td>' . e($r['id']) . '<small><code>' . substr($r['sha256'], 0, 16) . '</code></small></td><td>' . e($r['format']) . '</td><td>' . e($r['kind']) . ($r['scan_confidence'] ? "<small>scan, confidence {$r['scan_confidence']['average']}% average, {$r['scan_confidence']['lowest']}% lowest</small>" : '') . '</td><td class="' . strtok($r['result'], ' ') . '">' . e(ucfirst($r['result'])) . ($r['message'] ? '<small>' . e($r['message']) . '</small>' : '') . '</td><td>' . ($r['pass'] ? 'Pass' : 'Fail') . '</td><td>' . ($r['checks'] ? "{$r['checks']['right']} of {$r['checks']['of']}" : '–') . '</td><td>' . e(implode(', ', array_map(fn($k) => $FIELDS[$k], array_keys($r['named_right'] + $r['figures'], false, true))) ?: '–') . '</td><td>' . ($r['rows_expected'] === null ? 'not measured' : "{$r['rows_right']} of {$r['rows_expected']}" . ($r['rows_extra'] ? ", {$r['rows_extra']} extra" : '')) . '</td><td>' . e(implode(', ', array_map('words', array_map('strtolower', $r['signs']))) ?: 'none') . '</td><td>' . ($r['seconds'] ?? '–') . ' s</td></tr>';
$h .= '</table></div><h2>How to read this</h2><ul><li>“Likely” is the 95% range for files like these. Few files give a wide range. Files from one customer are alike, so the true range is wider.</li><li>A pass needs at least ' . TARGETS['files_per_bank'] . ' genuine and ' . TARGETS['files_per_bank'] . ' altered files of that bank.</li><li>“Unclear” means a warning appeared, but only because the file was misread. It counts as not caught.</li><li>“Each field on its own” has no targets. A row counts as wrong in every field if neither its balance nor its date and amount together match a row that was read. Extra rows count only in “Rows exactly right”.</li><li>Scan confidence is the text reader’s own opinion. It is not proof that a figure is right.</li><li>The altered files are ones people chose to make. Real fraud may use other methods, and a fully rebuilt statement can pass.</li><li>The issuing banks did not take part.</li></ul><h2>Run details</h2><table>';
foreach ($facts as $k => $x) $h .= '<tr><th>' . e($k) . '</th><td><code>' . e($x) . '</code></td></tr>';
file_put_contents("$to/report.html", $h . '</table></html>');

echo "\n";
foreach ($m as $b => $x) { echo "$b: {$x['genuine']} genuine, {$x['altered']} altered\n"; foreach ($MEASURES as $k => $label) printf("  %-40s %-22s %s\n", $label, $x[$k]['n'] ? number_format($x[$k]['rate'], 1) . "% ({$x[$k]['k']} of {$x[$k]['n']})" : '-', $verdicts[$b][$k]); echo "  Each field on its own:\n"; foreach ($FIELDS as $k => $label) printf("  %-40s %s\n", $label, ($x['fields'][$k]['n'] ?? 0) ? number_format($x['fields'][$k]['rate'], 1) . "% ({$x['fields'][$k]['k']} of {$x['fields'][$k]['n']})" : 'not measured'); }
if (is_file("$to/figures.csv")) echo "\nPRIVATE: figures.csv in the same folder holds figures of the statements. Keep it on this PC and delete it with them.\n";
echo ($demo ? "\nINVENTED FILES: this is not evidence about real statements." : '') . "\nReport: " . realpath("$to/report.html") . "\n";
exit(array_intersect(array_merge(...array_map('array_values', array_values($verdicts))), ['target missed']) ? 1 : 0);
