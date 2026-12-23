<?php
// php tests/validate.php          Measures accuracy on the statements listed in validation/cases.csv. See validation/README.md.
// php tests/validate.php --demo   Same measurements on invented files, to try the tool.
// Runs the same engine as the website on a throwaway database. The result files hold no names, account numbers or descriptions.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$demo = in_array('--demo', $argv, true);
$root = dirname(__DIR__); $base = $demo ? "$root/tests/validation-demo" : "$root/validation";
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
const NOT_ALARM = ['ROWS_UNREAD', 'COLUMNS_INFERRED', 'SCAN_AMOUNT_UNSURE', 'RETURNED_PAYMENT', 'REPEAT_FILE'];
// These depend on reading correctly, so a misread file does not count as caught when they are the only signs.
const ARITHMETIC = ['BALANCE_BREAK', 'BALANCE_BREAK_MORE', 'CLOSING_MISMATCH', 'TOTALS_MISMATCH', 'DATES_OUT_OF_ORDER', 'DUPLICATE_ROW', 'FUTURE_DATE'];
const SUMS = ['BALANCE_BREAK', 'BALANCE_BREAK_MORE', 'CLOSING_MISMATCH', 'TOTALS_MISMATCH'];

// ---- Read and check the register ----
$COLS = ['id', 'bank', 'kind', 'file', 'locked', 'consent', 'checked_by', 'transactions', 'opening', 'closing', 'debits', 'credits', 'adds_up', 'change', 'rows_file'];
$reg = "$base/cases.csv";
if (!is_file($reg)) exit("No register yet. Copy validation/cases.example.csv to validation/cases.csv and follow validation/README.md.\n");
$raw = preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents($reg));
$fh = fopen('php://temp', 'r+'); fwrite($fh, $raw); rewind($fh);
$head = array_map('trim', fgetcsv($fh, 0, ',', '"', '') ?: []);
if ($head !== $COLS) exit("The first line of cases.csv must be:\n" . implode(',', $COLS) . "\n");
$cases = []; $problems = []; $line = 1; $ids = []; $shas = [];
while (($c = fgetcsv($fh, 0, ',', '"', '')) !== false) {
    $line++;
    if ($c === [null] || implode('', $c) === '') continue;
    if (count($c) !== count($COLS)) { $problems[] = "Line $line: " . count($c) . ' columns instead of ' . count($COLS) . '. Put quotes around amounts with commas.'; continue; }
    $c = array_combine($COLS, array_map('trim', $c)); $bad = [];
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
$key = fn(array $r) => implode('|', [$r['date'], $r['debit'], $r['credit'], $r['balance']]);
$out = [];
foreach ($cases as $n => $c) {
    $path = "$base/files/{$c['file']}"; $pw = '';
    if ($c['locked'] === 'yes') { echo "Password for {$c['id']} (used once, not saved): "; $pw = rtrim((string)fgets(STDIN), "\r\n"); }
    $r = ['id' => $c['id'], 'bank' => $c['bank'], 'kind' => $c['kind'], 'sha256' => $c['sha'], 'type' => null, 'outcome' => 'read', 'message' => '', 'seconds' => null, 'pages' => null,
        'figures' => [], 'figures_right' => null, 'rows_expected' => null, 'rows_right' => null, 'rows_extra' => null, 'adds_up_right' => null, 'alarm' => null, 'signs' => [], 'result' => ''];
    $t = hrtime(true);
    try {
        $ref = Verification::create($who, ['name' => $c['file'], 'tmp_name' => $path, 'size' => filesize($path), 'error' => 0], ['customer_ref' => "CASE-$n", 'legal_basis' => 'consent', 'consent_note' => 'Validation'], $pw);
        $r['seconds'] = round((hrtime(true) - $t) / 1e9, 2);
        $v = Verification::find($tenant, $ref); $tx = Verification::transactions($v); $f = Verification::findingsFor($v);
        $r['type'] = in_array('SCAN_READ', array_column($f, 'reason_code'), true) ? 'scan' : $v['file_type'];
        $r['pages'] = max(array_map('intval', array_column($tx, 'page_no')));
        $r['figures'] = ['transactions' => count($tx) === (int)$c['transactions']];
        foreach (['opening' => 'opening_balance', 'closing' => 'closing_balance', 'debits' => 'total_debits', 'credits' => 'total_credits'] as $k => $col) if ($c[$k] !== '') $r['figures'][$k] = Money::parse($c[$k]) === Money::parse((string)$v[$col]);
        $r['figures_right'] = !in_array(false, $r['figures'], true);
        $signs = array_values(array_unique(array_column(array_filter($f, fn($x) => in_array($x['result'], ['failed', 'warning'], true)), 'reason_code')));
        $r['signs'] = $signs; $alarm = array_diff($signs, NOT_ALARM);
        $r['alarm'] = (bool)$alarm;
        $r['adds_up_right'] = !array_intersect($signs, SUMS) === ($c['adds_up'] === 'yes');
        if ($c['kind'] === 'genuine') $r['result'] = $alarm ? 'false alarm' : 'clean';
        else $r['result'] = !$alarm ? 'missed' : (!$r['figures_right'] && !array_diff($alarm, ARITHMETIC) ? 'unclear' : 'caught');
        if ($c['rows_file'] !== '') {
            $p = "$base/files/{$c['rows_file']}";
            $truth = Statement::read($p, strtolower(pathinfo($p, PATHINFO_EXTENSION)) === 'xlsx' ? 'xlsx' : 'csv');
            if ($truth['skipped']) throw new LogicException('rows_file has lines that cannot be read: ' . implode(', ', array_slice($truth['skipped'], 0, 5)));
            $want = array_count_values(array_map($key, $truth['rows']));
            $got = array_count_values(array_map(fn($x) => $key(['date' => $x['txn_date'], 'debit' => Money::parse((string)$x['debit']), 'credit' => Money::parse((string)$x['credit']), 'balance' => Money::parse((string)$x['balance'])]), $tx));
            $right = 0; foreach ($want as $k => $m) $right += min($m, $got[$k] ?? 0);
            $r['rows_expected'] = array_sum($want); $r['rows_right'] = $right; $r['rows_extra'] = array_sum($got) - $right;
        }
    } catch (StatementError $x) { $r['outcome'] = 'refused'; $r['message'] = $x->getMessage(); $r['result'] = 'refused'; $r['seconds'] = round((hrtime(true) - $t) / 1e9, 2); }
    catch (Throwable $x) { $r['outcome'] = 'error'; $r['message'] = $x instanceof LogicException ? $x->getMessage() : get_class($x) . ' in ' . basename($x->getFile()) . ' line ' . $x->getLine(); $r['result'] = 'error'; }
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
    return [
        'genuine' => count($g), 'altered' => count($a),
        'figures_right' => share($n($read, fn($r) => $r['figures_right']), count($read)),
        'rows_right' => share((int)array_sum(array_column($read, 'rows_right')), (int)(array_sum(array_column($read, 'rows_expected')) + array_sum(array_column($read, 'rows_extra')))),
        'reconciled' => share($n($all, fn($r) => $r['adds_up_right']), count($all)),
        'false_alarms' => share($n($read, fn($r) => $r['alarm']), count($read)),
        'caught' => share($n($a, fn($r) => $r['result'] === 'caught'), count($a)),
        'refused' => share($n($g, fn($r) => $r['outcome'] !== 'read'), count($g)),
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
$pc = fn(array $x) => $x['n'] ? number_format($x['rate'], $x['rate'] > 99 && $x['rate'] < 100 ? 2 : 1) . '% <small>' . "{$x['k']} of {$x['n']}; likely " . number_format($x['low'], 1) . '–' . number_format($x['high'], 1) . '%</small>' : '–';
$css = 'body{font:15px/1.5 "Segoe UI",system-ui,sans-serif;color:#14233a;max-width:1080px;margin:2rem auto;padding:0 1.5rem}h1{font-size:1.6rem;margin:0}h2{font-size:1.15rem;margin:2rem 0 .5rem}table{border-collapse:collapse;width:100%}th,td{text-align:left;padding:.45rem .6rem;border-bottom:1px solid #d9dfe8;vertical-align:top}th{color:#53627a}small{display:block;color:#53627a}.met,.caught,.clean{color:#15803D}.missed,.false,.unclear,.error,.refused{color:#B91C1C}.few,.not{color:#9a5200}.demo{border:2px solid #B91C1C;color:#B91C1C;padding:.7rem 1rem;font-weight:600}code{font-size:.8rem;overflow-wrap:anywhere}.wide{overflow-x:auto}tr{break-inside:avoid}';
$h = '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Validation results</title><style>' . $css . '</style><h1>Bank statement validation results</h1><p>YEEDI FINTRUST AI, ' . e($facts['Run at']) . '</p>';
if ($demo) $h .= '<p class="demo">These files are invented. This run shows that the measuring tool works. It says nothing about real bank statements.</p>';
foreach ($m as $b => $x) {
    $h .= '<h2>' . e($b) . "</h2><p>{$x['genuine']} genuine and {$x['altered']} altered files." . ($x['seconds_typical'] !== null ? " Typical time {$x['seconds_typical']} s; 95% finished within {$x['seconds_slowest_5_percent']} s." : '') . '</p><table><tr><th>Measure</th><th>Result</th><th>Target</th><th>Verdict</th></tr>';
    foreach ($MEASURES as $k => $label) { $vd = $verdicts[$b][$k]; $h .= "<tr><td>$label</td><td>" . $pc($x[$k]) . '</td><td>' . (in_array($k, ['false_alarms', 'refused'], true) ? 'at most ' : ($k === 'rows_right' || $k === 'caught' ? 'at least ' : '')) . TARGETS[$k] . '%</td><td class="' . ['target met' => 'met', 'target missed' => 'missed', 'too few files' => 'few', 'not measured' => 'not'][$vd] . '">' . ucfirst($vd) . '</td></tr>'; }
    $h .= '</table>';
}
$h .= '<h2>By kind of file</h2><table><tr><th>Kind</th><th>Files</th><th>Figures right</th><th>False alarms</th><th>Caught</th></tr>';
foreach ($types as $k => $set) { $x = measure($set); $h .= '<tr><td>' . e($k) . '</td><td>' . count($set) . '</td><td>' . $pc($x['figures_right']) . '</td><td>' . $pc($x['false_alarms']) . '</td><td>' . $pc($x['caught']) . '</td></tr>'; }
$h .= '</table><h2>Every case</h2><div class="wide"><table><tr><th>Case</th><th>Kind</th><th>Outcome</th><th>Figures wrong</th><th>Rows right</th><th>Signs found</th><th>Time</th></tr>';
foreach ($out as $r) $h .= '<tr><td>' . e($r['id']) . '<small><code>' . substr($r['sha256'], 0, 16) . '</code></small></td><td>' . e($r['kind']) . '</td><td class="' . strtok($r['result'], ' ') . '">' . e(ucfirst($r['result'])) . ($r['message'] ? '<small>' . e($r['message']) . '</small>' : '') . '</td><td>' . e(implode(', ', array_keys($r['figures'], false, true)) ?: '–') . '</td><td>' . ($r['rows_expected'] === null ? 'not measured' : "{$r['rows_right']} of {$r['rows_expected']}" . ($r['rows_extra'] ? ", {$r['rows_extra']} extra" : '')) . '</td><td>' . e(implode(', ', array_map('words', array_map('strtolower', $r['signs']))) ?: 'none') . '</td><td>' . ($r['seconds'] ?? '–') . ' s</td></tr>';
$h .= '</table></div><h2>How to read this</h2><ul><li>“Likely” is the 95% range for files like these. Few files give a wide range. Files from one customer are alike, so the true range is wider.</li><li>A pass needs at least ' . TARGETS['files_per_bank'] . ' genuine and ' . TARGETS['files_per_bank'] . ' altered files of that bank.</li><li>“Unclear” means a warning appeared, but only because the file was misread. It counts as not caught.</li><li>The altered files are ones people chose to make. Real fraud may use other methods, and a fully rebuilt statement can pass.</li><li>The issuing banks did not take part.</li></ul><h2>Run details</h2><table>';
foreach ($facts as $k => $x) $h .= '<tr><th>' . e($k) . '</th><td><code>' . e($x) . '</code></td></tr>';
file_put_contents("$to/report.html", $h . '</table></html>');

echo "\n";
foreach ($m as $b => $x) { echo "$b: {$x['genuine']} genuine, {$x['altered']} altered\n"; foreach ($MEASURES as $k => $label) printf("  %-40s %-22s %s\n", $label, $x[$k]['n'] ? number_format($x[$k]['rate'], 1) . "% ({$x[$k]['k']} of {$x[$k]['n']})" : '-', $verdicts[$b][$k]); }
echo ($demo ? "\nINVENTED FILES: this is not evidence about real statements." : '') . "\nReport: " . realpath("$to/report.html") . "\n";
exit(array_intersect(array_merge(...array_map('array_values', array_values($verdicts))), ['target missed']) ? 1 : 0);
