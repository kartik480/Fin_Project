<?php
// php tests/run.php          Uses a throwaway SQLite file, never your database.
// FINTRUST_TEST_DSN / _USER / _PASS point it at an EMPTY MySQL test database instead.
declare(strict_types=1);
$dir = sys_get_temp_dir() . '/ft-test-' . bin2hex(random_bytes(4)); mkdir($dir);
$dsn = getenv('FINTRUST_TEST_DSN') ?: "sqlite:$dir/t.db";
file_put_contents("$dir/config.php", '<?php return ' . var_export(['db' => ['dsn' => $dsn, 'user' => getenv('FINTRUST_TEST_USER') ?: '', 'pass' => getenv('FINTRUST_TEST_PASS') ?: ''], 'app_key' => base64_encode(random_bytes(32)), 'storage_dir' => $dir, 'max_upload_mb' => 15, 'retention_days' => 90, 'review_all' => false, 'tesseract_dir' => getenv('TESSERACT_DIR') ?: (is_file('C:/Program Files/Tesseract-OCR/tesseract.exe') ? 'C:/Program Files/Tesseract-OCR' : ''), 'poppler_dir' => getenv('POPPLER_DIR') ?: (PHP_OS_FAMILY === 'Windows' ? glob(__DIR__ . '/../tools/poppler/*/Library/bin')[0] ?? '' : '')], true) . ';');
putenv("FINTRUST_CONFIG=$dir/config.php");
require __DIR__ . '/../src/bootstrap.php';
ini_set('session.use_cookies', '0'); session_cache_limiter(''); session_save_path($dir); session_start(); ob_start(); // buffered, so the sign-in tests can still change the session
Db::createSchema();
$pass = 0; $fail = 0;
function ok(string $n, bool $c): void { global $pass, $fail; $c ? $pass++ : $fail++; echo ($c ? 'ok    ' : 'FAIL  ') . "$n\n"; }
function throws(callable $f, string $has): bool { try { $f(); } catch (StatementError $e) { return str_contains($e->getMessage(), $has); } return false; }
$S = __DIR__ . '/../samples';

// Money and dates
foreach (['1,23,456.78' => 12345678, '0.05' => 5, '-12.5' => -1250, '100.00 Dr' => -10000, '(7.00)' => -700, '₹ 1,000' => 100000] as $in => $want) ok("money $in", Money::parse((string)$in) === $want);
ok('money rejects text', Money::parse('12.345') === null && Money::parse('abc') === null && Money::parse('') === null);
ok('money display', Money::rupees('1234567.8') === '12,34,567.80' && Money::show(-5) === '−0.05' && Money::rupees(42000) === '42,000.00' && Money::rupees(18450.5) === '18,450.50');
ok('dates are day first', Statement::date('03/04/2026') === '2026-04-03' && Statement::date('1 Jan 26') === '2026-01-01' && Statement::date('31/02/2026') === null);

// Reading and reconciliation
$csv = Statement::read("$S/clean.csv", 'csv'); $a = Analyzer::analyse($csv);
ok('csv rows, bank, masked account', count($csv['rows']) === 25 && $csv['bank'] === 'HDFC Bank' && $csv['account'] === 'XXXX1234');
ok('csv reconciles', !$a['breaks'] && $a['total_gap'] === 0 && $a['opening_stated']);
$b = Analyzer::analyse(Statement::read("$S/altered.csv", 'csv'));
ok('altered csv breaks at row 9 only', $b['breaks'] === [8] && $b['rows'][8]['balance'] - $b['rows'][8]['expected'] === -4000000);
ok('salary found, emi found', $a['summary']['categories']['salary']['count'] === 3 && $a['summary']['categories']['emi']['count'] === 3);
$rev = $csv; $lines = file("$S/clean.csv"); $r = array_reverse(array_slice($lines, 6));
$d = Analyzer::analyse($x = (function () use ($lines, $r) { $f = tempnam(sys_get_temp_dir(), 'ft'); file_put_contents($f, implode('', array_slice($lines, 0, 5)) . rtrim(implode('', $r)) . "\n"); $o = Statement::read($f, 'csv'); unlink($f); return $o; })());
ok('newest-first statement is put in order', !$d['breaks'] && $x['rows'][0]['date'] === '2026-04-01');
$dc = Statement::csv("Txn Date,Description,Amount,Dr/Cr,Balance\n01-Apr-2026,A,100.00,CR,100.00\n02-Apr-2026,B,40.00,DR,60.00\n03-Apr-2026,C,x,DR,60.00\n");
ok('amount with Dr/Cr column', $dc['rows'][1]['debit'] === 4000 && $dc['skipped'] === [4]);
// Payment patterns. Each line: date, description, amount (minus = paid out). The balance is worked out.
$pattern = function (string $lines, int $open = 2000000) {
    $csv = "Date,Description,Debit,Credit,Balance\n"; $b = $open;
    foreach (explode("\n", trim($lines)) as $l) { [$d, $t, $m] = array_map('trim', explode('|', $l)); $m = Money::parse($m); $b += $m; $csv .= "$d,$t," . ($m < 0 ? Money::dec(-$m) : '') . ',' . ($m > 0 ? Money::dec($m) : '') . ',' . Money::dec($b) . "\n"; }
    return array_column(Rules::check(Analyzer::analyse(Statement::csv($csv))), null, 'code');
};
$usual = "01/04/2026|NEFT ACME TOOLS SALARY|42000\n05/04/2026|RENT RAVI|-30000\n01/05/2026|NEFT ACME TOOLS SALARY|42000\n05/05/2026|RENT RAVI|-30000\n01/06/2026|NEFT ACME TOOLS SALARY|43500\n05/06/2026|RENT RAVI|-30000";
ok('an ordinary salary account raises no pattern', $pattern($usual) === [] && !array_filter(Rules::check($a), fn($f) => $f[1] === 'warning'));
$x = $pattern("$usual\n06/06/2026|HOSPITAL|-60000\n07/06/2026|RAVI|1000");
ok('balance below zero gives its lowest row', array_keys($x) === ['NEGATIVE_BALANCE'] && str_contains($x['NEGATIVE_BALANCE'][5], '2 transaction(s) end below zero. Lowest: −2,500.00 at transaction 7'));
$x = $pattern("$usual\n07/06/2026|CASH DEPOSIT BRANCH|900000"); ok('large share of cash is found', str_contains($x['CASH_DEPOSITS'][5] ?? '', '87% of all credits. Transactions 7.'));
$cash = fn(string $m, int $n) => isset($pattern("$usual\n01/06/2026|NEFT SHOP|900000\n" . implode("\n", array_map(fn($i) => "1$i/06/2026|CASH DEP|$m", range(1, $n))))['CASH_DEPOSITS']);
ok('three deposits just under 50,000 are found; two, or lower ones, are not', $cash('49000', 3) && $cash('45000', 3) && !$cash('49000', 2) && !$cash('44999.99', 3) && !$cash('50000', 3));
$trip = fn(string $t) => $pattern("$usual\n$t", 100000000)['ROUND_TRIP'] ?? null;
$x = $trip("10/06/2026|RTGS KIRAN TRADERS|-950000\n11/06/2026|RTGS KIRAN TRADERS|950000");
ok('money that leaves and returns is found, without naming anyone', str_contains($x[5], 'Transactions 7 and 8, 9,50,000.00, a name in common') && $x[3] === 'medium' && !str_contains(json_encode($x), 'KIRAN'));
ok('round trip limits hold', $trip("10/06/2026|AAAA|-50000\n13/06/2026|BBBB|50500")[3] === 'low' && !$trip("10/06/2026|AAAA|-50000\n13/06/2026|BBBB|50501") && !$trip("10/06/2026|AAAA|-50000\n14/06/2026|BBBB|50000") && !$trip("10/06/2026|AAAA|-49999\n10/06/2026|BBBB|49999"));
ok('refunds, sweeps and paying on received money are not round trips', !$trip("10/06/2026|SHOP|-60000\n11/06/2026|REFUND SHOP|60000") && !$trip("10/06/2026|SWEEP OUT|-60000\n11/06/2026|SWEEP IN|60000") && !$trip("10/06/2026|KIRAN|60000\n11/06/2026|HOSPITAL|-60000") && $trip("10/06/2026|KIRAN|60000\n11/06/2026|KIRAN|-60000"));
$x = $pattern("$usual\n25/06/2026|NEFT MEENA|300000\n28/06/2026|IMPS OTHER|-290000")['SUDDEN_CREDIT'];
ok('sudden credit says it came late and left again', $x[2] === 'medium' && str_contains($x[5], 'Transaction 7, 3,00,000.00, in the last 10 days, mostly paid out again within 7 days'));
ok('salary, loans and credits near the usual balance are not sudden', !isset($pattern("$usual\n25/06/2026|LOAN DISBURSED|300000")['SUDDEN_CREDIT']) && !isset($pattern("$usual\n25/06/2026|NEFT MEENA|60000")['SUDDEN_CREDIT']));
$x = $pattern(str_replace('SALARY|43500', 'SALARY|92000', $usual));
ok('salary jump is found', array_keys($x) === ['PAY_CHANGED'] && str_contains($x['PAY_CHANGED'][5], 'ransaction 5 is 92,000.00, usual 42,000.00') && !isset($pattern(str_replace('SALARY|43500', 'SALARY|62999', $usual))['PAY_CHANGED']));
ok('new salary sender is found', str_contains($pattern(str_replace("01/06/2026|NEFT ACME TOOLS", "01/06/2026|NEFT ZENITH", $usual))['PAY_CHANGED'][5] ?? '', 'name changes at transaction 5') && !str_contains(json_encode($pattern(str_replace("01/06/2026|NEFT ACME TOOLS", "01/06/2026|NEFT ZENITH", $usual))), 'ZENITH'));
$x = $pattern("01/01/2026|RENT RAVI|-300\n$usual"); ok('salary that starts late is found', str_contains($x['PAY_CHANGED'][5] ?? '', '90 days after the statement starts, at transaction 2'));
$back = fn(int $n) => $pattern("$usual\n10/06/2026|CHQ RETURN CHARGES GST|-590\n" . implode("\n", array_map(fn($i) => "1$i/06/2026|NACH RETURN SAMPLE FINANCE|-1", range(1, $n))))['RETURNED_PAYMENT'];
ok('three returns are frequent, and the fee is not a return', $back(2)[4] === '2 returned payment(s)' && $back(2)[2] === 'medium' && $back(3)[2] === 'high');
ok('misspelt or missing descriptions are found', str_contains($pattern("$usual\n08/06/2026|NEFT ACME SALRY|100\n09/06/2026|000123|100")['UNUSUAL_NARRATION'][5] ?? '', 'no words: transactions 8; a common word is misspelt: transactions 7'));
ok('short forms, plurals and customer notes are not mistakes', !isset($pattern("$usual\n08/06/2026|TRANSF PAYMENTS INTERES|100\n09/06/2026|UPI/RAVI/SALRY|100")['UNUSUAL_NARRATION']));
$x = $pattern("01/04/2026|RAVI|100\n02/04/2026|RAVI|100"); ok('a short statement says which patterns were not checked', $x['PATTERNS_NOT_CHECKED'][1] === 'not_checked' && str_contains($x['PATTERNS_NOT_CHECKED'][5], '30 days') && str_contains($x['PATTERNS_NOT_CHECKED'][5], '3 salary credits'));
$said = ''; foreach ([$pattern("01/01/2026|X|1\n$usual\n06/06/2026|CASH DEP|900000\n07/06/2026|Y|-900000\n08/06/2026|YZ|900000\n09/06/2026|NACH RTN|-1\n10/06/2026|12|-1000000"), $pattern(str_replace('SALARY|43500', 'SALARY|92000', $usual))] as $x) foreach ($x as $f) if ($f[1] === 'warning') { $said .= $f['code'] . ' '; if (!str_contains($f[6], 'Recommended: ') || strlen($f[6]) > 500 || $f[0] !== 'fraud_indicators') $said = 'bad '; }
ok('every pattern says what a person should do', !str_contains($said, 'bad') && count(array_unique(explode(' ', trim($said)))) === 7);

// Monthly figures, against answers worked out by hand. April: 10,000 for 9 days, 40,000 for 11, 28,000 for 10 = 27,000.00 on average.
$figures = function (string $lines, int $open = 1000000) {
    $csv = "Date,Description,Debit,Credit,Balance\n"; $b = $open;
    foreach (explode("\n", trim($lines)) as $l) { [$d, $t, $m] = array_map('trim', explode('|', $l)); $m = Money::parse($m); $b += $m; $csv .= "$d,$t," . ($m < 0 ? Money::dec(-$m) : '') . ',' . ($m > 0 ? Money::dec($m) : '') . ',' . Money::dec($b) . "\n"; }
    return Analyzer::analyse(Statement::csv("Opening Balance,,,," . Money::dec($open) . "\n$csv"))['summary']['figures'];
};
$x = $figures("01/04/2026|INTEREST|0.01\n01/04/2026|FEE|-0.01\n10/04/2026|NEFT ACME SALARY|30000\n21/04/2026|NACH SAMPLE FINANCE EMI 01|-12000\n30/04/2026|A|-0.01");
ok('average monthly balance is right to the day', $x['full_months'] === ['2026-04'] && $x['avg_balance'] === intdiv(9 * 1000000 + 11 * 4000000 + 9 * 2800000 + 2799999, 30));
$x = $figures("20/03/2026|NEFT ACME SALARY|30000\n10/04/2026|NEFT ACME SALARY|30000\n12/04/2026|CASH DEPOSIT|10000\n10/05/2026|NEFT ACME SALARY|32000\n15/05/2026|LOAN DISBURSED|100000\n16/05/2026|REFUND SHOP|500\n20/05/2026|HOSPITAL|-150000\n11/06/2026|NEFT ACME SALARY|34000\n30/06/2026|RENT|-1000");
ok('monthly averages use full months only', $x['full_months'] === ['2026-04', '2026-05', '2026-06'] && $x['avg_credits'] === intdiv(20650000, 3) && $x['avg_debits'] === intdiv(15100000, 3) && $x['months_paid_more'] === 1);
ok('income leaves out loans and refunds; its lowest month is a share', $x['income'] === intdiv(10600000, 3) && $x['lowest_income_percent'] === 90 && $x['loans'] === 1 && $x['loans_amount'] === 10000000 && $x['cash_percent'] === 7 && $x['largest_percent'] === 25);
ok('usual salary is the middle month', $x['salary'] === 3200000 && $x['salary_months'] === 3 && $x['salary_days'] === [10, 20]);
$x = $figures("05/04/2026|NACH SAMPLE FINANCE EMI 01|-1000\n07/04/2026|ACH D- INDEX FUND 77|-500\n10/04/2026|LOAN OLD BANK|-700\n05/05/2026|NACH SAMPLE FINANCE EMI 02|-1050\n07/05/2026|ACH D- INDEX FUND 78|-500\n10/05/2026|LOAN OLD BANK|-700\n06/06/2026|NACH SAMPLE FINANCE EMI 03|-1060\n07/06/2026|ACH D- INDEX FUND 79|-500\n09/06/2026|NACH SAMPLE FINANCE EMI X|-3000\n30/07/2026|NACH SAMPLE FINANCE EMI 04|-1061\n31/07/2026|A|-1");
ok('EMI follows a small rate change, and stopped or other mandates are not added', $x['emi'] === 106100 && array_map(fn($e) => [$e['amount'], $e['named'], $e['months'], $e['current']], $x['emis']) === [[300000, true, 1, false], [106100, true, 4, true], [70000, true, 2, false], [50000, false, 3, false]] && $x['emis'][1]['rows'] === [1, 4, 7, 10] && $x['emis'][1]['days'] === [5, 30]);
$x = $figures("05/04/2026|NACH SAMPLE FINANCE EMI|-1000\n25/04/2026|A|100"); $tb = array_column(Figures::table($x), 1, 0);
ok('too little data says so, and one EMI is not called zero', $x['full_months'] === [] && $x['avg_balance'] === null && $x['emi'] === null && $x['emi_once'] === 1 && $tb['Average monthly income seen'] === 'Not enough data' && $tb['EMIs each month'] === 'Not enough data' && $tb['Usual monthly salary'] === 'None found');
$x = $figures("01/04/2026|A|-100\n30/06/2026|B|-100"); ok('no income gives no percentages, and quiet months still count', $x['income'] === 0 && $x['emi_percent'] === null && $x['cash_percent'] === null && $x['lowest_income_percent'] === null && count($x['full_months']) === 3 && $x['avg_balance'] === intdiv(990000 + 990000 + intdiv(29 * 990000 + 980000, 30), 3));
ok('every figure comes with its method', count($tb) === 12 && !array_filter(Figures::table($x), fn($r) => strlen($r[2]) < 20));

// Scans and photos. Tesseract's own table is made here from a sample's word places, so these run without Tesseract.
$bb = Statement::run([Statement::tool('pdftotext'), '-bbox', '-enc', 'UTF-8', "$S/clean.pdf", '-'])[1];
$tsv = function (array $change = [], array $conf = []) use ($bb): array { // $change: read text => misread text; $conf: text => confidence
    $out = [];
    foreach (array_slice(explode('<page ', $bb), 1) as $p) {
        preg_match_all('/<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">(.*?)<\/word>/su', $p, $m, PREG_SET_ORDER); $t = "level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext\n";
        foreach ($m as $w) {
            [$x, $y, $r, $b] = array_map(fn($n) => (int)round($n * 4), array_slice($w, 1, 4)); $w = html_entity_decode($w[5], ENT_QUOTES | ENT_XML1, 'UTF-8');
            $t .= "4\t1\t1\t1\t1\t0\t$x\t$y\t" . ($r - $x) . "\t" . ($b - $y) . "\t-1\t\n5\t1\t1\t1\t1\t1\t$x\t" . ($y + 3) . "\t" . ($r - $x) . "\t" . ($b - $y - 6) . "\t" . ($conf[$w] ?? '96.4') . "\t" . ($change[$w] ?? $w) . "\n";
        }
        $out[] = $t;
    }
    return $out;
};
$pdfRows = Statement::read("$S/clean.pdf", 'pdf')['rows']; $scan = Statement::scan($tsv());
$money = fn(array $rows) => array_map(fn($r) => [$r['date'], $r['debit'], $r['credit'], $r['balance'], $r['page']], $rows);
ok('scan words give the same figures as the PDF', count($pdfRows) === 25 && $money($scan['rows']) === $money($pdfRows) && $scan['format'] === 'scan' && $scan['scan']['lowest'] === 96);
$bal = Money::dec($pdfRows[8]['balance']); $printed = Money::rupees($bal); $wrong = strtr($printed, [$printed[0] => $printed[0] === '9' ? '8' : '9']);
$mis = Statement::scan($tsv([$printed => $wrong], [$printed => '41.9'])); $ma = Analyzer::analyse($mis);
ok('misread balance is kept as read and breaks', in_array(8, $ma['breaks'], true) && $mis['rows'][8]['balance'] === Money::parse($wrong) && $mis['rows'][8]['balance'] !== $pdfRows[8]['balance']);
ok('low confidence amount is listed with its page', in_array("$wrong (41%)", $mis['scan']['unsure'][$pdfRows[8]['page']] ?? [], true) && $mis['scan']['lowest'] === 41);
$lost = Statement::scan($tsv([$printed => strtr($printed, '.', ',')]));
ok('unreadable amount leaves the row out and says so', count($lost['rows']) === 24 && count($lost['skipped']) === 1);
$sf = (new ReflectionMethod('Verification', 'findings'))->invoke(null, $mis, $ma, null, null, null); $by = array_column($sf, null, 'code');
ok('every scan goes to review with its confidence', $by['SCAN_READ'][1] === 'manual_review_required' && str_contains($by['SCAN_READ'][5], 'Lowest confidence 41%, average ') && $by['SCAN_AMOUNT_UNSURE'][7] === $pdfRows[8]['page'] && str_contains($by['SCAN_AMOUNT_UNSURE'][5], "$wrong (41%)"));
ok('picture is not said to be free of editing', $by['NOT_CHECKED'][1] === 'not_checked' && !array_filter($sf, fn($f) => $f[0] === 'document_integrity' && $f[1] === 'passed'));
ok('scan with no words is refused', throws(fn() => Statement::scan(["level\tpage_num\n"]), 'No text could be read'));

// Real pictures: pages drawn from the invented samples
Statement::run([Statement::tool('pdftocairo'), '-png', '-r', '300', '-f', '1', '-l', '1', '-singlefile', "$S/clean.pdf", "$dir/scan"]);
$pics = function (string $pdf) use ($dir): string { // a PDF that holds pictures only
    Statement::run([Statement::tool('pdftocairo'), '-jpeg', '-r', '200', $pdf, "$dir/pic"]); $files = glob("$dir/pic*.jpg"); sort($files, SORT_NATURAL); $o = []; $kids = '';
    foreach ($files as $i => $f) {
        [$w, $h] = getimagesize($f); $j = file_get_contents($f); unlink($f); $n = 3 + 3 * $i; $kids .= "$n 0 R "; $c = 'q 595 0 0 842 0 0 cm /I Do Q';
        $o[$n] = "<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Resources<</XObject<</I " . ($n + 1) . " 0 R>>>>/Contents " . ($n + 2) . ' 0 R>>';
        $o[$n + 1] = "<</Type/XObject/Subtype/Image/Width $w/Height $h/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode/Length " . strlen($j) . ">>stream\n$j\nendstream"; $o[$n + 2] = '<</Length ' . strlen($c) . ">>stream\n$c\nendstream";
    }
    $o = [1 => '<</Type/Catalog/Pages 2 0 R>>', 2 => '<</Type/Pages/Count ' . count($files) . "/Kids[$kids]>>"] + $o; $b = "%PDF-1.4\n"; $x = '';
    foreach ($o as $k => $t) { $x .= sprintf("%010d 00000 n \n", strlen($b)); $b .= "$k 0 obj\n$t\nendobj\n"; }
    file_put_contents($f = "$dir/scan-" . basename($pdf), "{$b}xref\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n{$x}trailer<</Size " . (count($o) + 1) . "/Root 1 0 R>>\nstartxref\n" . strlen($b) . "\n%%EOF\n"); return $f;
};
$scanned = $pics("$S/altered.pdf"); $was = config('tesseract_dir'); $GLOBALS['config']['tesseract_dir'] = "$dir/none";
ok('without Tesseract a scan and a photo are refused clearly', throws(fn() => Statement::read($scanned, 'pdf'), 'not set up on this server') && throws(fn() => Statement::read("$dir/scan.png", 'png'), 'not set up on this server'));
$GLOBALS['config']['tesseract_dir'] = $was;
$kind = new ReflectionMethod('Verification', 'checkUpload'); file_put_contents("$dir/x.jpg", "\xFF\xD8\xFF\xE0rest"); file_put_contents("$dir/x.gif", 'GIF89a');
$up = fn(string $f) => ['name' => basename($f), 'tmp_name' => $f, 'error' => 0, 'size' => filesize($f)];
ok('PNG and JPG are taken by content, GIF is not', $kind->invoke(null, $up("$dir/scan.png")) === 'png' && $kind->invoke(null, $up("$dir/x.jpg")) === 'jpg' && throws(fn() => $kind->invoke(null, $up("$dir/x.gif")), 'JPG or PNG'));
$tess = (string)$was === '' ? 'tesseract' : rtrim((string)$was, '/\\') . '/tesseract' . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
if (Statement::run([$tess, '--version'])[0] !== 0) echo "NOT RUN  reading real scans: Tesseract is not installed\n";
else {
    $r = Statement::read($scanned, 'pdf'); $ra = Analyzer::analyse($r);
    ok('real scan with an altered salary breaks at that row', $ra['breaks'] === [8] && $ra['rows'][8]['balance'] - $ra['rows'][8]['expected'] === -4000000);
    ok('real photo gives the figures of page 1', $money(Statement::read("$dir/scan.png", 'png')['rows']) === $money(array_values(array_filter($pdfRows, fn($r) => $r['page'] === 1))));
    // One statement's page, as a picture, laid over the text of another
    $over = function (string $text, string $picture) use ($dir): array {
        Statement::run([Statement::tool('pdftocairo'), '-jpeg', '-r', '200', $picture, "$dir/ov"]); $pics = glob("$dir/ov*.jpg"); sort($pics, SORT_NATURAL);
        $src = file_get_contents($text); preg_match_all('/(\d+) 0 obj\s*(.*?)\s*endobj/s', $src, $m, PREG_SET_ORDER); $o = array_column($m, 2, 1); $n = max(array_keys($o)); $b = "%PDF-1.4\n"; $off = [];
        foreach (array_keys(array_filter($o, fn($x) => preg_match('~/Type\s*/Page\b(?!s)~', $x))) as $i => $k) {
            [$w, $h] = getimagesize($pics[$i]); $j = file_get_contents($pics[$i]); unlink($pics[$i]);
            preg_match('~/MediaBox\s*\[\s*\S+\s+\S+\s+([\d.]+)\s+([\d.]+)~', $o[$k] . $src, $box); $c = "q $box[1] 0 0 $box[2] 0 0 cm /Pic Do Q"; [$x, $y] = [$n + 1, $n + 2]; $n += 2;
            $o[$x] = "<</Type/XObject/Subtype/Image/Width $w/Height $h/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode/Length " . strlen($j) . ">>stream\n$j\nendstream"; $o[$y] = '<</Length ' . strlen($c) . ">>stream\n$c\nendstream";
            $o[$k] = preg_replace(['~/Contents\s+(\d+ 0 R)~', '~/Resources\s*<<~'], ["/Contents [$1 $y 0 R]", "/Resources <</XObject<</Pic $x 0 R>>"], $o[$k], 1);
        }
        foreach ($o as $k => $x) { $off[$k] = strlen($b); $b .= "$k 0 obj\n$x\nendobj\n"; }
        $x = ''; for ($k = 1; $k <= $n; $k++) $x .= isset($off[$k]) ? sprintf("%010d 00000 n \n", $off[$k]) : "0000000000 00000 f \n";
        preg_match('~/Root\s+(\d+ 0 R)~', $src, $root); file_put_contents("$dir/over.pdf", "{$b}xref\n0 " . ($n + 1) . "\n0000000000 65535 f \n{$x}trailer<</Size " . ($n + 1) . "/Root $root[1]>>\nstartxref\n" . strlen($b) . "\n%%EOF\n");
        return array_column(array_reverse(Forensics::pdf("$dir/over.pdf", '')), null, 'code'); // the first of each kind
    };
    $AU = __DIR__ . '/audit'; $x = $over("$AU/06-everything-redone.pdf", "$AU/01-original.pdf");
    ok('figures hidden behind a page picture are found', str_contains($x['PICTURE_DIFFERS'][5] ?? '', 'the page shows 52000.00, the text behind the picture says 92000.00') && !isset($x['NO_EDITING_SIGNS']) && $x['PICTURE_DIFFERS'][8]);
    ok('a page picture that shows the same figures is no alarm', !array_intersect(['PICTURE_DIFFERS', 'PAGES_UNREAD'], array_keys($over("$AU/01-original.pdf", "$AU/01-original.pdf"))));
    $GLOBALS['config']['tesseract_dir'] = "$dir/none"; $x = array_column(Forensics::pdf("$dir/over.pdf", ''), null, 'code'); $GLOBALS['config']['tesseract_dir'] = $was;
    ok('a page picture that cannot be read is never a pass', isset($x['PAGES_UNREAD']) && !isset($x['NO_EDITING_SIGNS']));
    ok('damaged picture is refused', throws(fn() => Statement::read("$dir/x.jpg", 'jpg'), 'could not be opened'));
}
ok('no scan pages are left behind', !glob(sys_get_temp_dir() . '/ft-scan-*'));
$cat = fn(string $n, int $cr) => Analyzer::analyse(['rows' => [['date' => '2026-04-01', 'narration' => $n, 'debit' => $cr ? 0 : 100, 'credit' => $cr, 'balance' => 0, 'page' => 1, 'line' => 1]], 'opening' => null, 'closing' => null])['rows'][0]['category'];
ok('loan is not income', $cat('LOAN DISBURSEMENT 1', 100) === 'loan_credit' && $cat('CHQ RETURN 11', 0) === 'cheque_return' && $cat('INTERNET BILL', 0) === 'other_debit');
ok('UPI handle with cash in it is not cash', $cat('UPIOUT/1/cf. TFR S1 testmetro@cashf/4112', 0) === 'travel' && $cat('CASH WDL SELF', 0) !== 'other_debit' && $cat('BY CASH DEPOSIT', 100) === 'cash_deposit');
$upi = fn(string $code, int $cr = 0) => $cat("UPIOUT/100000000001/test. TFR S10000001 pay@example/$code", $cr);
foreach (['food' => '5812', 'groceries' => '5411', 'travel' => '4112', 'fuel' => '5541', 'shopping' => '5311', 'bills' => '4900', 'health' => '5912', 'education' => '8211', 'entertainment' => '7832', 'financial_services' => '6012'] as $type => $code) ok("UPI code $code is $type", $upi($code) === $type);
ok('UPI 0000 is named by direction only', $upi('0000') === 'upi_no_merchant_out' && $cat('UPI IN/100000000003 TFR S10000003 /testperson@example/0000', 100) === 'upi_no_merchant_in');
ok('unknown or missing UPI code stays other', $upi('1234') === 'other_debit' && $upi('1234', 100) === 'other_credit' && $upi('') === 'other_debit' && $upi('15812') === 'other_debit' && $upi('5812 X') === 'other_debit');
ok('code is read on UPI rows only', $cat('NEFT/N100/TEST SHOP/5812', 0) === 'other_debit' && $cat('POS TEST SHOP/0000', 0) === 'other_debit');
ok('older rules come before the code', $cat('UPI IN/100000000004/SALARY TFR S10000004 /testfirm@example/5812', 100) === 'salary' && $cat('UPIOUT/100000000005/EMI TFR S10000005 test@example/6012', 0) === 'emi' && $cat('UPI IN/100000000006/REFUND TFR S1 test@example/5311', 100) === 'refund' && $cat('UPI IN/100000000007/LOAN TFR S1 test@example/6012', 100) === 'loan_credit');
$pay = function (array $in, int $declared, string $basis = 'net', string $employer = 'Test Weavers Private Limited', string $to = '2026-06-30') { // [date, paise, description, type]
    $t = []; foreach ($in as $i => [$d, $p, $n, $c]) $t[] = ['seq' => $i + 1, 'txn_date' => $d, 'credit' => Money::dec($p), 'narration' => $n, 'category' => $c];
    return Income::compare($t, $employer, $declared, $basis, '2026-04-01', $to);
};
$three = fn(int $p, string $n = 'SALARY', string $c = 'salary') => [['2026-04-01', $p, $n, $c], ['2026-05-01', $p, $n, $c], ['2026-06-01', $p, $n, $c]];
$r = $pay($three(7000000), 7000000); ok('salary equal to declared is indicative only', $r['result'] === 'indicative_only' && $r['typical'] === 7000000 && $r['gap'] === 0 && count($r['rows']) === 3);
ok('5% is the limit, to the paisa', $pay($three(6650000), 7000000)['result'] === 'indicative_only' && $pay($three(6649999), 7000000)['result'] === 'differs' && $pay($three(7350001), 7000000)['result'] === 'differs');
ok('credit below gross pay is not called a mismatch', $pay($three(6000000), 7000000, 'gross')['result'] === 'inconclusive' && $pay($three(9000000), 7000000, 'gross')['result'] === 'differs');
ok('employer name finds salary without the word', count($pay($three(7000000, 'NEFT TEST0001 WEAVERS PVT', 'other_credit'), 7000000)['rows']) === 0 && count($pay($three(7000000, 'NEFT TEST WEAVERS', 'other_credit'), 7000000)['rows']) === 3 && count($pay($three(7000000, 'TEST LOAN', 'loan_credit'), 7000000)['rows']) === 0);
ok('a common word is not an employer match', $pay($three(7000000, 'PRIVATE TRANSFER', 'other_credit'), 7000000, 'net', 'Private Limited')['rows'] === []);
$r = $pay([['2026-04-01', 7000000, 'SALARY', 'salary'], ['2026-06-01', 7000000, 'SALARY', 'salary'], ['2026-07-01', 7000000, 'SALARY', 'salary']], 7000000, 'net', 'Test', '2026-07-31');
ok('missing month, short history or no salary is inconclusive', $r['missing'] === ['May 2026'] && $r['result'] === 'inconclusive' && $pay(array_slice($three(7000000), 0, 2), 7000000, 'net', 'Test', '2026-05-31')['result'] === 'inconclusive' && $pay([], 7000000)['result'] === 'inconclusive');
ok('csv printed totals are compared', Analyzer::analyse(Statement::csv("Date,Narration,Debit,Credit,Balance\n01/04/2026,A,,100.00,100.00\n02/04/2026,B,40.00,,60.00\nTotal,,40.00,100.00,\n"))['totals_match'] && Analyzer::analyse(Statement::csv("Date,Narration,Debit,Credit,Balance\n01/04/2026,A,,100.00,100.00\n02/04/2026,B,40.00,,60.00\nTotal,,40.00,90.00,\n"))['totals_wrong'][1] === 9000);
ok('Aadhaar-like and PAN-like references are noticed', Verification::looksLikeId('2341 2341 2346') && Verification::looksLikeId('abcpd1234e') && !Verification::looksLikeId('234123412347') && !Verification::looksLikeId('LOAN-234123412346') && !Verification::looksLikeId('LOAN-10422'));
$t0 = microtime(true); ok('a stuck program is stopped', Statement::run([PHP_BINARY, '-r', 'sleep(20);'], 1)[0] === 124 && microtime(true) - $t0 < 5);
$cells = fn($r) => array_map(fn($x) => [$x['date'], $x['narration'], $x['debit'], $x['credit'], $x['balance']], $r['rows']);
$xl = Statement::read("$S/clean.xlsx", 'xlsx');
ok('excel gives the same rows, bank and account as csv', $cells($xl) === $cells($csv) && $xl['bank'] === 'HDFC Bank' && $xl['account'] === 'XXXX1234' && $xl['opening'] === 1845050);
ok('altered excel breaks at row 9 only', Analyzer::analyse(Statement::read("$S/altered.xlsx", 'xlsx'))['breaks'] === [8]);
$cut = "$dir/cut.xlsx"; file_put_contents($cut, substr(file_get_contents("$S/clean.xlsx"), 0, 3000)); ok('damaged excel is refused', throws(fn() => Statement::read($cut, 'xlsx'), 'could not be opened'));
ok('no heading row is refused', throws(fn() => Statement::csv("a,b\n1,2\n"), 'heading'));

[$has] = Statement::run([Statement::tool('pdftotext'), '-v']);
if ($has === 127) echo "skip  PDF tests: pdftotext not found\n";
else {
    $p = Statement::read("$S/clean.pdf", 'pdf'); $pa = Analyzer::analyse($p);
    $strip = fn($rows) => array_map(fn($r) => [$r['date'], $r['debit'], $r['credit'], $r['balance']], $rows);
    ok('pdf gives the same rows as csv', $strip($p['rows']) === $strip($csv['rows']) && !$p['skipped'] && !$p['inferred']);
    ok('pdf opening and closing found', $p['opening'] === 1845050 && $p['closing'] === end($p['rows'])['balance'] && !$pa['breaks']);
    ok('wrapped description joined', str_contains($p['rows'][2]['narration'], 'MANDATE'));
    ok('page 2 rows marked page 2', end($p['rows'])['page'] === 2);
    ok('altered pdf caught', Analyzer::analyse(Statement::read("$S/altered.pdf", 'pdf'))['breaks'] === [8]);
    $fp = Statement::read("$S/federal-layout.pdf", 'pdf'); $fa = Analyzer::analyse($fp);
    ok('federal: all rows, 3 pages, headings only on page 1', count($fp['rows']) === 75 && end($fp['rows'])['page'] === 3 && !$fp['skipped'] && !$fp['inferred']);
    ok('federal: bank, account, one-decimal opening balance', $fp['bank'] === 'Federal Bank' && $fp['account'] === 'XXXX5678' && $fp['opening'] === 9950);
    ok('federal: every balance follows, UPIOUT is UPI, cashfree is not cash', !$fa['breaks'] && $fa['total_gap'] === 0 && $fa['rows'][7]['channel'] === 'UPI' && !isset($fa['summary']['categories']['cash_withdrawal']));
    $L = "$S/locked-password-test1234.pdf";
    ok('locked pdf asks for password', throws(fn() => Statement::read($L, 'pdf'), 'has a password'));
    ok('wrong password refused', throws(fn() => Statement::read($L, 'pdf', 'nope'), 'not correct'));
    ok('right password opens', count(Statement::read($L, 'pdf', 'test1234')['rows']) === 25);
}

// Forensics
$t = "$dir/x.pdf"; $res = fn() => array_column(Forensics::pdf($t, ''), 1, 0);
$orig = file_get_contents("$S/clean.pdf");
file_put_contents($t, $orig); ok('clean pdf passes', $res()['document_integrity'] === 'passed');
file_put_contents($t, $orig . "\n1 0 obj<<>>endobj\n%%EOF\n"); ok('second save flagged', $res()['document_integrity'] === 'warning');
$sig = "%PDF-1.7\n/ByteRange [0 10 20 80]"; file_put_contents($t, str_pad($sig, 100, 'x')); ok('intact signature is inconclusive, not passed', $res()['digital_signature'] === 'inconclusive');
file_put_contents($t, str_pad($sig, 140, 'x')); ok('change after signing flagged', $res()['digital_signature'] === 'warning');

// Invented one-page PDFs: $body is the page content, $root adds to the catalogue, $more adds an object 7.
$pdf = function (string $body, string $root = '', string $more = '', string $second = ''): string {
    $page = fn(string $box) => "<</Type/Page/Parent 2 0 R/MediaBox[0 0 $box]/Contents 4 0 R/Resources<</Font<</F1 5 0 R/F2 6 0 R>>>>>>";
    $o = ["<</Type/Catalog/Pages 2 0 R$root>>", $second ? '<</Type/Pages/Kids[3 0 R 7 0 R]/Count 2>>' : '<</Type/Pages/Kids[3 0 R]/Count 1>>', $page('595 842'), '<</Length ' . strlen($body) . ">>stream\n$body\nendstream", '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>', '<</Type/Font/Subtype/Type1/BaseFont/Courier>>'];
    if ($second) $o[] = $page($second); elseif ($more) $o[] = $more;
    $b = "%PDF-1.7\n"; $x = '';
    foreach ($o as $i => $t) { $x .= sprintf("%010d 00000 n \n", strlen($b)); $b .= ($i + 1) . " 0 obj\n$t\nendobj\n"; }
    $n = count($o) + 1;
    return "{$b}xref\n0 $n\n0000000000 65535 f \n{$x}trailer<</Size $n/Root 1 0 R>>\nstartxref\n" . strlen($b) . "\n%%EOF\n";
};
$put = fn(int $x, int $y, string $s, string $font = 'F1') => "BT /$font 10 Tf $x $y Td ($s) Tj ET ";
$titles = function (string $bytes) use ($t): array { file_put_contents($t, $bytes); return array_column(Forensics::pdf($t, ''), null, 4); };
if ($has !== 127) {
    $list = ''; for ($i = 0; $i < 12; $i++) $list .= $put(50, 780 - 20 * $i, sprintf('%02d/04/2026', $i + 1)) . $put(300, 780 - 20 * $i, '1,000.00') . $put(400, 780 - 20 * $i, '9,000.00');
    $none = $titles($pdf($list));
    ok('plain page raises nothing', array_column($none, 1) === ['passed', 'not_applicable']);
    $r = $titles($pdf($list . $put(400, 780, '91,000.00', 'F2')));
    ok('covered amount found, with its place', isset($r['Text sits on top of other text']) && $r['Text sits on top of other text'][7] === 1 && str_contains($r['Text sits on top of other text'][5], '"9,000.00" and "91,000.00"') && str_contains($r['Text sits on top of other text'][5], '400 points from the left'));
    ok('same text twice is bold, not a cover', array_column($titles($pdf($list . $put(400, 780, '9,000.00'))), 1) === ['passed', 'not_applicable']);
    ok('account number in evidence is masked', str_contains(json_encode($titles($pdf($put(50, 700, '123456789012') . $put(50, 700, '999956789012', 'F2')))), 'XXXXXXXX9012') && !str_contains(json_encode($titles($pdf($put(50, 700, '123456789012') . $put(50, 700, '999956789012', 'F2')))), '56789012'));
    $r = $titles($pdf($list . $put(50, 500, '20/04/2026') . $put(400, 500, '75,000.00', 'F2')));
    ok('amount in another font found', str_contains($r['Amount in a different font'][5] ?? '', 'Courier'));
    ok('invisible text found', isset($titles($pdf($list . '3 Tr ' . $put(50, 300, 'hidden')))['Page has text that cannot be seen']));
    ok('script found', isset($titles($pdf($list, '/OpenAction 7 0 R', '<</S/JavaScript/JS(app.alert\(1\))>>'))['File contains a script']));
    ok('attachment found', isset($titles($pdf($list, '/Names<</EmbeddedFiles<</Names[(a.txt)7 0 R]>>>>', '<</Type/Filespec/F(a.txt)/EF<</F 4 0 R>>>>'))['File has other files attached']));
    ok('page sizes: different is found, turned is not', isset($titles($pdf($list, '', '', '300 400'))['Pages have different sizes']) && !isset($titles($pdf($list, '', '', '842 595'))['Pages have different sizes']));
}
if ($has !== 127) {
    $seen = fn(array $f) => ['title' => $f[4], 'evidence' => $f[5], 'page_no' => $f[7] ?? null];
    file_put_contents($t, $pdf($list . $put(400, 780, '91,000.00', 'F2'))); $saved = array_map($seen, Forensics::pdf($t, ''));
    $e = Forensics::evidence($t, $saved, []); [$n, $b] = $e[1]['boxes'][0];
    ok('box is drawn round the covered amount', count($e) === 1 && [$e[1]['w'], $e[1]['h']] === [595, 842] && $saved[$n]['title'] === 'Text sits on top of other text' && abs($b[0] - 400) <= 2 && $b[1] > 45 && $b[1] + $b[3] < 70 && $b[2] < 70);
    ok('a finding that was not saved is not drawn', Forensics::evidence($t, [['title' => 'Text sits on top of other text', 'evidence' => 'something else', 'page_no' => 1]], []) === []);
    $a9 = Analyzer::analyse(Statement::read("$S/altered.pdf", 'pdf'))['rows'][8]; $rows = array_fill(0, 8, null); $rows[] = ['txn_date' => $a9['date'], 'balance' => Money::dec($a9['balance'])];
    $brk = [['title' => 'Balance does not follow at transaction 9', 'evidence' => '', 'page_no' => $a9['page']]]; $e = Forensics::evidence("$S/altered.pdf", $brk, $rows); $b = $e[1]['boxes'][0][1];
    ok('balance break is boxed as one whole row', count($e[1]['boxes']) === 1 && $b[2] > 450 && $b[3] < 14);
    $rows[8]['balance'] = '1.00'; ok('row that cannot be found gets no box', Forensics::evidence("$S/altered.pdf", $brk, $rows) === []);
    ok('page image is a PNG of limited size', ($i = getimagesizefromstring((string)Forensics::image("$S/clean.pdf", 1))) && $i['mime'] === 'image/png' && max($i[0], $i[1]) === 1600 && Forensics::image("$S/clean.pdf", 99) === null);
}

// Signatures, with an invented certificate
file_put_contents("$dir/o.cnf", "[req]\ndistinguished_name=dn\n[dn]\n"); $cnf = ['config' => "$dir/o.cnf"];
$key = openssl_pkey_new($cnf + ['private_key_bits' => 2048]);
$cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Test Signer', 'organizationName' => 'Invented Bank'], $key, $cnf), null, $key, 30, $cnf);
$sign = function (string $kind) use ($pdf, $list, $dir, $cert, $key): string {
    $room = 6000; $b = $pdf($list ?? '', '', "<</Type/Sig/SubFilter/$kind/ByteRange [0 AAAAAAAA BBBBBBBB CCCCCCCC]/Contents <" . str_repeat('0', $room) . '>>>');
    $at = strpos($b, '/Contents <0') + 10; $end = $at + $room + 2;
    $b = strtr($b, ['AAAAAAAA' => str_pad((string)$at, 8), 'BBBBBBBB' => str_pad((string)$end, 8), 'CCCCCCCC' => str_pad((string)(strlen($b) - $end), 8)]);
    file_put_contents("$dir/in", substr($b, 0, $at) . substr($b, $end));
    openssl_cms_sign("$dir/in", "$dir/sig", $cert, $key, [], OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER);
    $h = bin2hex(file_get_contents("$dir/sig"));
    return substr_replace($b, $h, $at + 1, strlen($h));
};
$list ??= $put(50, 700, 'x'); $good = $sign('adbe.pkcs7.detached');
$r = $titles($good)['Signature matches the file, signer not confirmed'] ?? null;
ok('unchanged signature matches, but is not called valid', $r && $r[1] === 'inconclusive' && str_contains($r[5], 'Test Signer, Invented Bank'));
$r = $titles(str_replace('595 842', '595 843', $good));
$r = $r['Signature does not match the file'] ?? [];
ok('one changed byte fails the signature', ($r[1] ?? '') === 'failed' && $r[2] === 'critical' && $r['code'] === 'SIGNED_CONTENT_CHANGED');
$h = bin2hex(file_get_contents("$dir/sig")); $r = $titles(str_replace($h, substr($h, 0, -8) . strrev(substr($h, -8)), $good));
ok('damaged signature is invalid, not a changed document', ($r['Signature is not valid']['code'] ?? '') === 'SIGNATURE_INVALID' && !isset($r['Signature does not match the file']));
$r = $titles($good . "\n%added");
ok('addition after signing: signature matches, change is flagged', isset($r['Signature matches the file, signer not confirmed'], $r['File changed after it was signed']));
ok('unsupported signature type is not called changed', $titles($sign('adbe.pkcs7.sha1'))['Signature present, not validated'][1] === 'inconclusive');

// Workflow
$mk = function (string $org) { $t = Db::insert('tenants', ['name' => $org, 'created_at' => now()]); $u = []; foreach (['officer', 'reviewer', 'admin'] as $r) $u[$r] = Db::one('SELECT * FROM users WHERE id=?', [Db::insert('users', ['tenant_id' => $t, 'name' => $r, 'email' => "$r@$org.test", 'password_hash' => 'x', 'role' => $r, 'created_at' => now()])]); return $u; };
$A = $mk('a'); $B = $mk('b');
$who = fn($u) => ['tenant_id' => $u['tenant_id'], 'created_by' => $u['id'], 'api_key_id' => null, 'actor' => $u['email']];
$file = fn($n) => ['name' => $n, 'tmp_name' => "$S/$n", 'size' => filesize("$S/$n"), 'error' => 0];
$meta = ['customer_ref' => 'LOAN-1', 'legal_basis' => 'consent', 'consent_note' => 'Form 1'];
ok('consent record is required', throws(fn() => Verification::create($who($A['officer']), $file('clean.csv'), ['consent_note' => ''] + $meta, ''), 'consent'));
$good = Verification::find((int)$A['officer']['tenant_id'], Verification::create($who($A['officer']), $file('clean.csv'), $meta, ''));
$bad = Verification::find((int)$A['officer']['tenant_id'], Verification::create($who($A['admin']), $file('altered.csv'), $meta, ''));
ok('CSV goes to review, clean or altered', $good['status'] === 'pending_review' && $bad['status'] === 'pending_review');
if ($has !== 127) ok('clean PDF completes', Verification::find((int)$B['officer']['tenant_id'], Verification::create($who($B['officer']), $file('clean.pdf'), ['customer_ref' => 'LOAN-P'] + $meta, ''))['status'] === 'completed');
unset($GLOBALS['config']['review_all']);
if ($has !== 127) { $x = Verification::snapshot(Verification::find((int)$B['officer']['tenant_id'], Verification::create($who($B['officer']), $file('clean.pdf'), ['customer_ref' => 'LOAN-PR'] + $meta, ''))); ok('without the setting, a person reviews a clean PDF too', $x['status'] === 'pending_review' && $x['results']['human_review'] === 'manual_review_required'); }
$GLOBALS['config']['review_all'] = false;
$cmp = fn(array $v) => array_values(array_filter(Verification::findingsFor($v), fn($f) => str_contains($f['title'], 'earlier file')))[0] ?? null;
ok('changed row is found against the earlier file', $cmp($good) === null && ($c = $cmp($bad)) && $c['result'] === 'warning' && str_contains($c['evidence'], $good['reference']) && str_contains($c['evidence'], 'First: transaction 9 here, 9 there; credit 82,000.00 here, 42,000.00 there.'));
$up = fn($u, $f, $ref) => Verification::find((int)$u['tenant_id'], Verification::create($who($u), $file($f), ['customer_ref' => $ref] + $meta, ''));
ok('another customer or organisation is never compared', $cmp($up($A['officer'], 'altered.csv', 'LOAN-X')) === null && $cmp($up($B['officer'], 'altered.csv', 'LOAN-1')) === null);
if ($has !== 127) ok('same rows as PDF and CSV match', ($up($A['officer'], 'clean.csv', 'LOAN-Y') && ($c = $cmp($up($A['officer'], 'clean.pdf', 'LOAN-Y'))) && $c['result'] === 'passed'));
$final = fn(array $codes) => Verification::finalStatus(array_map(fn($c, $r) => ['reason_code' => $c, 'result' => $r], array_keys($codes), $codes));
foreach (['modification_confirmed' => ['SIGNED_CONTENT_CHANGED' => 'failed', 'TEXT_OVERLAP' => 'warning', 'BALANCE_BREAK' => 'failed'], 'digital_signature_invalid' => ['SIGNATURE_INVALID' => 'failed', 'TEXT_OVERLAP' => 'warning'], 'tampering_suspected' => ['BALANCE_BREAK' => 'failed', 'HIDDEN_TEXT' => 'warning'],
    'financial_data_mismatch' => ['REPEAT_FILE' => 'warning', 'CLOSING_MISMATCH' => 'failed'], 'review_required' => ['CSV_NO_EVIDENCE' => 'manual_review_required', 'REPEAT_FILE' => 'warning'], 'unable_to_verify' => ['CSV_NO_EVIDENCE' => 'manual_review_required', 'BALANCES_FOLLOW' => 'passed'], 'no_anomalies_detected' => ['NO_EDITING_SIGNS' => 'passed', 'NOT_CHECKED' => 'not_checked']] as $want => $codes) ok("final status $want", $final($codes) === $want);
$src = file_get_contents(__DIR__ . '/../src/Forensics.php') . file_get_contents(__DIR__ . '/../src/Verification.php');
ok('every code in the status table is one a check gives', !array_filter(array_merge(...array_column(Verification::FINAL, 1)), fn($c) => !str_contains($src, "'code' => '$c'")));
$snap = Verification::snapshot($good); $ids = array_column($snap['findings'], 'evidence_id'); sort($ids);
$why = fn(array $s) => array_values(array_filter($s['findings'], fn($f) => $f['reason_code'] === 'CSV_NO_EVIDENCE'))[0];
$alone = Db::insert('tenants', ['name' => 'Excel only', 'created_at' => now()]); // the same rows were already sent for other customers of B
$sx = Verification::snapshot(Verification::find($alone, Verification::create(['tenant_id' => $alone, 'created_by' => null, 'api_key_id' => null, 'actor' => 'test'], $file('clean.xlsx'), ['customer_ref' => 'LOAN-Z'] + $meta, '')));
foreach (['CSV' => $snap, 'Excel' => $sx] as $k => $s) ok("clean $k waits for a reviewer, says anyone can edit it, and cannot be verified", $s['status'] === 'pending_review' && $s['final_status'] === 'unable_to_verify' && $s['results']['human_review'] === 'manual_review_required' && $why($s)['result'] === 'manual_review_required' && str_contains($why($s)['explanation'], 'Anyone can edit'));
ok('every finding has a code and its own evidence ID', !in_array(null, array_column($snap['findings'], 'reason_code'), true) && $ids[0] === $good['reference'] . '-E01' && count(array_unique($ids)) === count($snap['findings']));
ok('ownership says not checked', Verification::results(Verification::findingsFor($good))['account_ownership'] === 'not_checked');
ok('other organisation cannot see it', Verification::find((int)$B['officer']['tenant_id'], $good['reference']) === null);
$x = false; try { Db::insert('findings', ['tenant_id' => $B['admin']['tenant_id'], 'verification_id' => $good['id'], 'dimension' => 'x', 'result' => 'passed', 'severity' => 'none', 'confidence' => 'low', 'title' => 'x', 'evidence' => 'x', 'explanation' => 'x']); } catch (PDOException) { $x = true; }
ok('database refuses cross-organisation rows', $x);
ok('stored file is encrypted and opens', !str_contains(file_get_contents("$dir/{$good['storage_name']}"), 'SYNTHETIC') && Vault::get($good['storage_name'], $good['reference']) === file_get_contents("$S/clean.csv"));
$ex = Verification::find((int)$B['officer']['tenant_id'], Verification::create($who($B['officer']), $file('altered.xlsx'), $meta, ''));
ok('excel case is saved, reviewed and says excel', $ex['file_type'] === 'xlsx' && $ex['status'] === 'pending_review' && in_array('Excel has no tamper evidence', array_column(Verification::findingsFor($ex), 'title'), true));
$old = "$dir/old.xls"; file_put_contents($old, "\xD0\xCF\x11\xE0" . str_repeat("\0", 600));
ok('old or locked excel gets a clear answer', throws(fn() => Verification::create($who($B['officer']), ['name' => 'old.xls', 'tmp_name' => $old, 'size' => 604, 'error' => 0], $meta, ''), 'save it as .xlsx'));
$again = Verification::find((int)$A['officer']['tenant_id'], Verification::create($who($A['officer']), $file('clean.csv'), $meta, ''));
ok('repeat file flagged', $again['status'] === 'pending_review');
ok('uploader cannot decide own case', throws(fn() => Verification::decide($A['admin'], $bad, 'accepted', 'looks fine'), 'uploaded it yourself'));
$old = Verification::report($bad);
Verification::decide($A['reviewer'], $bad, 'rejected', 'Salary was altered');
$bad = Verification::find((int)$bad['tenant_id'], $bad['reference']); $new = Verification::report($bad);
ok('reviewer decision saved, new report version', $bad['status'] === 'rejected' && $new['version_no'] == 2);
ok('second decision refused', throws(fn() => Verification::decide($A['reviewer'], $bad, 'accepted', 'changed mind'), 'already decided'));
ok('report code: new is current, old is superseded', Verification::checkReport($bad['reference'], Verification::code($new['seal']))['latest'] === true && Verification::checkReport($bad['reference'], Verification::code($old['seal']))['latest'] === false);
$cd = Verification::code($new['seal']); $nv = $new['version_no'];
ok('report ID checks out, and a wrong version in it does not', Verification::checkReport("{$bad['reference']}-V$nv", $cd)['latest'] === true && Verification::checkReport(strtolower("{$bad['reference']}-V$nv"), $cd) !== null && Verification::checkReport("{$bad['reference']}-V" . ($nv - 1), $cd) === null && Verification::checkReport("{$bad['reference']}-V", $cd) === null);
Db::q('UPDATE reports SET snapshot_json=? WHERE id=?', [str_replace('rejected', 'accepted', $new['snapshot_json']), $new['id']]);
ok('edited report no longer checks out', Verification::checkReport($bad['reference'], Verification::code($new['seal'])) === null);
// Return, reply, escalate
$tn = (int)$A['officer']['tenant_id']; $D = [];
foreach (['admin2' => 'admin', 'reviewer2' => 'reviewer', 'auditor' => 'auditor', 'officer2' => 'officer'] as $n => $r) $D[$n] = Db::one('SELECT * FROM users WHERE id=?', [Db::insert('users', ['tenant_id' => $tn, 'name' => $n, 'email' => "$n@a.test", 'password_hash' => 'x', 'role' => $r, 'created_at' => now()])]);
$new = fn($u, $over = []) => Verification::find($tn, Verification::create($over + $who($u), $file('altered.csv'), $meta, ''));
$step = function (array $u, array &$c, string $d) { if (throws(fn() => Verification::decide($u, $c, $d, "note for $d"), 'cannot take this step')) return 'refused'; $c = Verification::find((int)$c['tenant_id'], $c['reference']); return $c['status']; };
$c = $new($A['officer']); $stale = $c;
ok('officer, auditor and uploader cannot decide', $step($D['officer2'], $c, 'accepted') === 'refused' && $step($D['auditor'], $c, 'accepted') === 'refused' && $step($A['officer'], $c, 'escalated') === 'refused');
ok('other organisation cannot act on a case', $step($B['admin'], $c, 'accepted') === 'refused');
ok('reviewer returns a case, and it cannot be decided meanwhile', $step($A['reviewer'], $c, 'returned') === 'info_requested' && $step($A['reviewer'], $c, 'accepted') === 'refused');
ok('an old page cannot decide over a newer step', $step($D['reviewer2'], $stale, 'accepted') === 'refused');
$rep = json_decode(Verification::report($c)['snapshot_json'], true);
ok('report shows the open request and no final decision', $rep['status'] === 'info_requested' && $rep['review'] === null && $rep['results']['human_review'] === 'manual_review_required');
ok('only the uploader replies', $step($D['officer2'], $c, 'answered') === 'refused' && $step($D['admin2'], $c, 'answered') === 'refused' && $step($A['officer'], $c, 'answered') === 'pending_review');
ok('escalated case needs an admin who did not escalate it', $step($D['admin2'], $c, 'escalated') === 'escalated' && $step($D['admin2'], $c, 'accepted') === 'refused' && $step($D['reviewer2'], $c, 'accepted') === 'refused' && $step($A['admin'], $c, 'accepted') === 'accepted');
ok('history keeps every step, and the decision is final', array_column(Verification::history($c), 'decision') === ['returned', 'answered', 'escalated', 'accepted'] && Verification::report($c)['version_no'] == 5 && $step($A['reviewer'], $c, 'returned') === 'refused');
$c = $new($A['admin'], ['created_by' => null]); $step($A['reviewer'], $c, 'returned');
ok('API case: an admin who replies cannot then decide', $step($D['auditor'], $c, 'answered') === 'refused' && $step($D['admin2'], $c, 'answered') === 'pending_review' && $step($D['admin2'], $c, 'accepted') === 'refused' && $step($A['reviewer'], $c, 'accepted') === 'accepted');
$c = $new($D['officer2']); $step($A['reviewer'], $c, 'returned'); Db::q('UPDATE users SET is_active=0 WHERE id=?', [$D['officer2']['id']]);
ok('an admin can reply for an uploader who has left', $step($D['admin2'], $c, 'answered') === 'pending_review');
ok('a step needs a listed name and a reason', throws(fn() => Verification::decide($A['reviewer'], $c, 'completed', 'some reason'), 'listed steps') && throws(fn() => Verification::decide($A['reviewer'], $c, 'accepted', 'ok'), 'short reason'));
$tid = (int)$bad['tenant_id'];
ok('audit chain intact', audit_broken_at($tid) === null);
Db::q("UPDATE audit_events SET actor='someone' WHERE id=(SELECT m FROM (SELECT MIN(id) m FROM audit_events WHERE tenant_id=?) z)", [$tid]);
ok('edited audit entry detected', audit_broken_at($tid) !== null);
ok('pdf password is stored nowhere', !str_contains(json_encode([Db::all('SELECT * FROM verifications'), Db::all('SELECT * FROM audit_events')]), 'test1234'));

// Two-step sign-in
$rfc = '12345678901234567890'; // test secret and codes published in RFC 6238
ok('totp matches the published values', Totp::code($rfc, intdiv(59, 30)) === '287082' && Totp::code($rfc, intdiv(1111111109, 30)) === '081804' && Totp::base32($rfc) === 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ');
ok('one step of clock drift, not two', Totp::match($rfc, '287082', 89) === 1 && Totp::match($rfc, '287082', 119) === null);
$secret = random_bytes(20); $me = fn($id) => Db::one('SELECT * FROM users WHERE id=?', [$id]); $id = $A['officer']['id'];
Db::q('UPDATE users SET password_hash=? WHERE id IN (?,?)', [password_hash('test-password-1', PASSWORD_DEFAULT), $id, $A['admin']['id']]);
$mail = $A['officer']['email']; $at = function (int $n) use (&$secret) { return Totp::code($secret, intdiv(time(), 30) + $n); };
ok('without two-step the password signs in', Auth::login($mail, 'test-password-1') === null && Auth::user()['id'] == $id && !Auth::pending());
ok('wrong app code does not turn it on', Auth::enableTwoStep($me($id), $secret, 'abcdef') === null && $me($id)['totp_secret'] === null);
$setup = $at(0); $codes = Auth::enableTwoStep($me($id), $secret, $setup); // kept, because a new code starts every 30 seconds
ok('turning it on gives 10 codes', count(array_unique($codes)) === 10);
ok('secret and recovery codes are not stored readable', !str_contains(json_encode([$me($id), Db::all('SELECT * FROM recovery_codes'), Db::all('SELECT * FROM audit_events')]), Totp::base32($secret)) && !in_array(str_replace('-', '', $codes[0]), array_column(Db::all('SELECT code_hash FROM recovery_codes'), 'code_hash'), true) && !str_contains(base64_decode($me($id)['totp_secret']), $secret));
ok('password alone is no longer enough', Auth::login($mail, 'test-password-1') === null && Auth::user() === null && Auth::pending()['id'] == $id);
ok('the setup code cannot be used again', Auth::secondFactor($me($id), $setup) !== null);
$c = $at(1); ok('app code works once', Auth::secondFactor($me($id), $c) === null && Auth::secondFactor($me($id), $c) !== null);
ok('recovery code works once', Auth::secondFactor($me($id), strtoupper($codes[0])) === null && Auth::secondFactor($me($id), $codes[0]) !== null);
Auth::disableTwoStep($A['admin'], 'x');
ok('another user cannot use the code', Auth::secondFactor(['id' => $A['admin']['id'], 'totp_secret' => $me($id)['totp_secret']] + $A['admin'], $codes[1]) !== null);
for ($i = 0; $i < 5; $i++) Auth::secondFactor($me($id), 'wrong');
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
ok('five wrong codes block a right one, from any address', str_contains((string)Auth::secondFactor($me($id), $codes[1]), 'Too many'));
unset($_SERVER['REMOTE_ADDR']);
$_SESSION['pending']['at'] -= 601; ok('code page expires', Auth::pending() === null);
Auth::disableTwoStep($me($id), 'admin');
ok('reset removes the secret and codes', $me($id)['totp_secret'] === null && !Db::all('SELECT * FROM recovery_codes WHERE user_id=?', [$id]) && Auth::login($mail, 'test-password-1') === null && Auth::user()['id'] == $id);
$_SESSION['began'] -= 36001; Auth::login($mail, 'test-password-1'); $fresh = Auth::user(); $_SESSION['began'] -= 36001; (new ReflectionProperty('Auth', 'user'))->setValue(null, null);
ok('a session ends after 10 hours even when it is used', $fresh && Auth::user() === null);
for ($i = 0; $i < 20; $i++) { $_SERVER['REMOTE_ADDR'] = "203.0.113.$i"; $said = Auth::login($mail, 'wrong'); }
$_SERVER['REMOTE_ADDR'] = '203.0.113.99';
ok('guessing from many addresses is stopped', !str_contains($said, 'Too many') && str_contains((string)Auth::login($mail, 'test-password-1'), 'Too many') && Auth::login($A['admin']['email'], 'test-password-1') === null);
Db::q('DELETE FROM login_attempts'); $GLOBALS['config']['trusted_proxies'] = ['10.1.0.0/20', '2001:db8::/33'];
$from = function (string $peer, string $fwd = '', string $proto = '') { $_SERVER['REMOTE_ADDR'] = $peer; $_SERVER['HTTP_X_FORWARDED_FOR'] = $fwd; $_SERVER['HTTP_X_FORWARDED_PROTO'] = $proto; return [ip(), https()]; };
ok('own proxy is believed, and only for the last outside address', $from('10.1.15.9', '1.1.1.1, 198.51.100.7, 10.1.2.3', 'https') === ['198.51.100.7', true] && $from('2001:db8:1::5', '198.51.100.8') === ['198.51.100.8', false] && $from('10.1.0.1', 'junk') === ['10.1.0.1', false]);
ok('anyone else cannot fake an address or HTTPS', $from('10.1.16.1', '198.51.100.7', 'https') === ['10.1.16.1', false] && $from('2001:db8:8000::1', '1.1.1.1', 'https') === ['2001:db8:8000::1', false]);
unset($GLOBALS['config']['trusted_proxies'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
ok('without a proxy setting the header is ignored', $from('10.1.0.1', '1.1.1.1', 'https') === ['10.1.0.1', false]);
unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
session_write_close();

// Database changes, on a made-up table
$mg = "$dir-mig"; mkdir($mg); putenv("FINTRUST_MIGRATIONS=$mg");
$mig = fn(string $do) => Statement::run([PHP_BINARY, __DIR__ . '/../bin/migrate.php', $do]);
$has2 = function (string $c): bool { try { Db::all("SELECT $c FROM mig_probe"); return true; } catch (PDOException) { return false; } };
file_put_contents("$mg/001_probe.up.sql", "-- made up\nCREATE TABLE mig_probe (a INT NOT NULL);"); file_put_contents("$mg/001_probe.down.sql", 'DROP TABLE mig_probe;');
file_put_contents("$mg/002_more.up.sql", 'ALTER TABLE mig_probe ADD COLUMN b INT NULL;'); file_put_contents("$mg/002_more.down.sql", 'ALTER TABLE mig_probe DROP COLUMN b;');
$first = str_contains($mig('status')[1], '2 change(s) waiting') && !$has2('a');
ok('database changes run in order, once', $first && $mig('up')[0] === 0 && $has2('b') && str_contains($mig('up')[1], 'Nothing to do'));
ok('the newest change is undone first', str_contains($mig('down')[1], 'Undone: 002_more') && $has2('a') && !$has2('b') && str_contains($mig('status')[1], '1 change(s) waiting'));
file_put_contents("$mg/002_more.up.sql", 'ALTER TABLE no_such_table ADD COLUMN b INT NULL;');
ok('a failed change stops and is not marked as done', $mig('up')[0] === 1 && str_contains($mig('status')[1], 'waiting 002_more'));
$mig('down'); ok('all changes can be undone, and a new installation marks them only', !$has2('a') && $mig('mark')[0] === 0 && !$has2('a') && str_contains($mig('status')[1], '0 change(s) waiting'));
Db::pdo()->exec('DROP TABLE schema_migrations'); putenv('FINTRUST_MIGRATIONS'); foreach (glob("$mg/*") as $f) unlink($f); rmdir($mg);

// The same rules through the real pages
$sock = stream_socket_server('tcp://127.0.0.1:0'); $host = stream_socket_get_name($sock, false); fclose($sock);
$srv = proc_open([PHP_BINARY, '-d', 'opcache.enable=0', '-S', $host, '-t', __DIR__ . '/../public', __DIR__ . '/../public/index.php'], [['pipe', 'r'], ['file', "$dir/srv.log", 'w'], ['file', "$dir/srv.log", 'a']], $pp, null, null, ['bypass_shell' => true]);
register_shutdown_function(fn() => is_resource($srv) && proc_terminate($srv));
for ($i = 0; $i < 50 && !($x = @stream_socket_client("tcp://$host")); $i++) usleep(100000);
$cookie = ''; $body = '';
$go = function (string $path, ?array $post = null) use ($host, &$cookie, &$body): string { // returns the redirect target, or the status
    if ($post !== null) $post['_csrf'] = preg_match('/name="_csrf" value="(\w+)"/', $body, $m) ? $m[1] : '';
    $body = (string)file_get_contents("http://$host$path", false, stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'follow_location' => 0, 'ignore_errors' => true, 'header' => "Cookie: $cookie\r\nContent-Type: application/x-www-form-urlencoded", 'content' => http_build_query($post ?? [])]]));
    $to = '';
    foreach ($http_response_header as $h) { if (preg_match('/^Set-Cookie: (fintrust=[^;]+)/i', $h, $m)) $cookie = $m[1]; if (preg_match('/^Location: (.+)/i', $h, $m)) $to = $m[1]; }
    return $to ?: explode(' ', $http_response_header[0])[1];
};
$signin = function (string $email) use ($go, &$cookie) { $cookie = ''; $go('/login'); return $go('/login', ['email' => $email, 'password' => 'test-password-1']); };
$todo = ['/']; $seen = []; $bad = [];
while ($p = array_shift($todo)) {
    if (isset($seen[$p])) continue;
    $seen[$p] = true;
    if ($go($p) !== '200') $bad[] = $p;
    preg_match_all('/href="(\/[^"]*)"/', $body, $m); array_push($todo, ...$m[1]);
}
$want = ['/about', '/services', '/india', '/global', '/solutions/banking', '/solutions/fintech', '/solutions/government', '/solutions/enterprise', '/pricing', '/security', '/developers', '/contact', '/check-report', '/login'];
ok('every website page is linked and no link is broken', !$bad && !array_diff($want, array_keys($seen)));
$go('/contact?about=sales'); $picked = str_contains($body, 'value="sales" selected');
$go('/contact', ['about' => 'sales', 'name' => 'Test', 'organisation' => 'Test', 'email' => 'a@example.test', 'message' => 'Quote please']);
ok('enquiry keeps its topic', $picked && Db::one('SELECT message FROM demo_requests ORDER BY id DESC LIMIT 1')['message'] === '[Pricing or a contract] Quote please');
$signin($A['admin']['email']); $ref = $good['reference']; $open = [];
foreach (['', '/new', '/verifications', '/review', '/users', '/api-keys', '/audit', '/account', "/verifications/$ref", "/verifications/$ref/document", "/verifications/$ref/transactions", "/verifications/$ref/report"] as $p) if ($go("/app$p") !== '/app/two-step') $open[] = $p;
ok('admin without two-step can open only the setup page', !$open && $go('/app/two-step') === '200');
preg_match('/<code class="key">([A-Z2-7 ]+)</', $body, $m); $bits = '';
foreach (str_split(str_replace(' ', '', $m[1] ?? '')) as $ch) $bits .= str_pad(decbin((int)strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $ch)), 5, '0', STR_PAD_LEFT);
$secret = implode('', array_map(fn($b) => chr(bindec($b)), str_split($bits, 8)));
ok('setup needs the password', $go('/app/two-step', ['password' => 'wrong', 'code' => $at(0)]) === '/app/two-step' && $me($A['admin']['id'])['totp_secret'] === null);
$go('/app/two-step'); $go('/app/two-step', ['password' => 'test-password-1', 'code' => $at(0)]); $go('/app/two-step');
preg_match_all('/[0-9a-f]{5}-[0-9a-f]{5}/', $body, $m); $shown = $m[0]; $go('/app/two-step');
ok('recovery codes are shown once, then the site opens', count($shown) === 10 && !str_contains($body, $shown[0]) && $go('/app') === '200');
ok('sign-in asks for the code', $signin($A['admin']['email']) === '/login/code' && $go('/app') === '/login' && $go('/login/code') === '200' && $go('/login/code', ['code' => '12']) === '401' && $go('/login/code', ['code' => $shown[0]]) === '/app' && $go('/app') === '200');
$signin($mail); ok('other roles must set it up too', $go('/app') === '/app/two-step' && $go('/app/new') === '/app/two-step');
$oc = Auth::enableTwoStep($me($id), $secret, $at(0)); $signin($mail); $go('/login/code'); $go('/login/code', ['code' => $oc[0]]);
ok('an officer then works, without admin pages', $go('/app') === '200' && $go('/app/users') === '403');
$c = $new($A['officer']); $step($A['reviewer'], $c, 'returned'); $go('/app'); $listed = str_contains($body, 'needs information from you') && str_contains($body, $c['reference']);
$go("/app/verifications/{$c['reference']}"); $types = preg_match('/By type.*?<tbody>(.*?)<\/tbody>/s', $body, $m) ? $m[1] : ''; preg_match_all('/<tr><td>([^<]+)/', $types, $m);
ok('types are listed largest amount first', $m[1] === ['Salary', 'Other debit', 'Emi', 'Cash withdrawal', 'Other credit', 'Interest', 'Bank charge']);
$go("/app/verifications/{$c['reference']}/review", ['decision' => 'answered', 'note' => 'Form 7 attached']);
ok('officer sees the request on the dashboard and replies on the page', $listed && Verification::find($tn, $c['reference'])['status'] === 'pending_review');
if ($has !== 127) {
    $c = $up($A['admin'], 'altered.pdf', 'LOAN-E'); $p = "/app/verifications/{$c['reference']}"; $go($p); $link = str_contains($body, "$p/evidence"); $doubt = str_contains($body, 'Do not rely on these figures yet');
    $go('/app/verifications/' . $good['reference']); $fine = str_contains($body, 'Average monthly income seen') && str_contains($body, '43,261.16') && !str_contains($body, 'Do not rely on these figures yet');
    $k = Verification::find($tn, Verification::create($who($A['admin']), ['name' => 'f.pdf', 'tmp_name' => __DIR__ . '/audit/13-hidden-text.pdf', 'size' => filesize(__DIR__ . '/audit/13-hidden-text.pdf'), 'error' => 0], $meta, '')); $go("/app/verifications/{$k['reference']}"); $hid = str_contains($body, 'Tampering suspected') && str_contains($body, 'Do not rely on these figures yet');
    Db::q('UPDATE verifications SET summary_json=? WHERE id=?', [json_encode(array_diff_key(json_decode($k['summary_json'], true), ['figures' => 1])), $k['id']]); $old = $go("/app/verifications/{$k['reference']}") === '200' && str_contains($body, 'before these figures existed');
    ok('case page shows the figures, and warns when they are in doubt or missing', $fine && $doubt && $hid && $old);
    ok('evidence page shows the page with a numbered box', $link && $go("$p/evidence") === '200' && str_contains($body, "<image href=\"$p/page/1\"") && str_contains($body, '<rect ') && str_contains($body, '. Balance does not follow at transaction 9'));
    ok('page image opens and is in the audit log', $go("$p/page/1") === '200' && str_starts_with($body, "\x89PNG") && Db::one("SELECT id FROM audit_events WHERE action='page_viewed' AND target=?", [$c['reference']]) && $go("$p/page/99") === '404');
    $o = '/app/verifications/' . $up($B['officer'], 'altered.pdf', 'LOAN-E')['reference'];
    ok('another organisation sees no evidence or page', $go("$o/evidence") === '404' && $go("$o/page/1") === '404');
    $k = Verification::find($tn, Verification::create($who($A['admin']), $file('locked-password-test1234.pdf'), $meta, 'test1234')); $go("/app/verifications/{$k['reference']}/evidence");
    ok('locked file says why no page is shown', str_contains($body, 'The pages cannot be shown') && $go('/app/verifications/' . $good['reference'] . '/evidence') === '404');
    $before = array_column(Verification::findingsFor($c), 'evidence_id', 'title'); Verification::decide($A['reviewer'], $c, 'rejected', 'Figures do not add up'); $c = Verification::find($tn, $c['reference']); $after = Verification::snapshot($c);
    ok('decision keeps the evidence IDs and final status', $after['final_status'] === 'financial_data_mismatch' && $after['status'] === 'rejected' && !array_diff($before, array_column($after['findings'], 'evidence_id')) && $before['Balance does not follow at transaction 9'] === array_column($after['findings'], 'evidence_id', 'title')['Balance does not follow at transaction 9']);
    Db::q('UPDATE findings SET reason_code=NULL WHERE verification_id=?', [$c['id']]); $go($p); $old = str_contains($body, 'Final status: Not recorded'); $go("$p/report");
    ok('older case says not recorded, and its sealed report opens', $old && Verification::snapshot($c)['final_status'] === null && str_contains($body, 'Financial data mismatch'));
    // The report as a PDF file, read back with Poppler
    $read = function (string $pdf) use ($t): string { file_put_contents($t, $pdf); [$code, $out] = Statement::run([Statement::tool('pdftotext'), '-layout', '-enc', 'UTF-8', $t, '-']); return $code ? '' : preg_replace('/\s+/u', ' ', $out); };
    $rp = Verification::report($c); $sn = json_decode($rp['snapshot_json'], true); $go("$p/report"); $button = str_contains($body, 'href="?format=pdf"');
    $status = $go("$p/report?format=pdf"); $file1 = $body; $txt = $read($file1);
    ok('report PDF downloads and is in the audit log', $button && $status === '200' && str_starts_with($file1, '%PDF-') && count(Db::all("SELECT id FROM audit_events WHERE action='report_downloaded' AND target=?", [$c['reference']])) === 1);
    preg_match('/Check code ([0-9A-F-]{27})/', $txt, $m); $chk = Verification::checkReport($c['reference'], $m0 = $m[1] ?? '');
    ok('check code printed in the PDF passes the report check', $chk && $chk['latest'] && $chk['data'] == $sn);
    $need = [$c['reference'] . ', version ' . $rp['version_no'], 'Financial data mismatch', '18,450.50', $sn['document_sha256'], 'Rejected by reviewer', 'Figures do not add up', 'The issuing bank did not confirm it', 'Page 1 of '];
    foreach ($sn['results'] as $k => $x) $need[] = words($k) . ' ' . words($x);
    foreach ($sn['findings'] as $f) if (!in_array($f['result'], ['not_checked', 'not_applicable'], true)) array_push($need, $f['title'] . ($f['page_no'] ? " (page {$f['page_no']})" : ''), $f['evidence_id'] . ' ' . $f['reason_code']);
    ok('PDF holds the figures, 13 results, findings, decision, limits and hash', count($sn['results']) === 13 && !array_filter($need, fn($x) => !str_contains($txt, str_replace('−', '-', $x))));
    $made = fn(array $over) => ReportPdf::make(['snapshot_json' => json_encode($over + $sn), 'version_no' => 1, 'seal' => str_repeat('a', 64), 'created_at' => '2026-12-23 06:00:00']);
    ok('one saved version always gives the same file', ReportPdf::make($rp) === $file1);
    $x = $read($made(['customer_ref' => 'A ₹5 −3 (x) \\ é', 'review' => ['decision' => 'accepted', 'reviewer' => 'తెలుగు', 'note' => 'Fine: राशि सही है, thanks 漢', 'at' => '2026-12-23 07:00:00 UTC']]));
    ok('characters the fonts lack are written out', str_contains($x, 'A Rs. 5 -3 (x) \\ é'));
    ok('other scripts leave a marker and a note, never a gap', str_contains($x, 'Accepted by [Telugu text, ') && str_contains($x, 'Fine: [Hindi or Marathi text, ') && str_contains($x, ', thanks [Other text, 1 character: see the online report]') && str_contains($x, 'Each place is marked') && !str_contains($txt, 'Each place is marked'));
    $mf = $sn['monthly_figures']; $miss = array_filter($mf['figures'], fn($x) => !str_contains($txt, $x['name']) && !str_contains($txt, explode(' ', $x['name'])[0]) || !str_contains($txt, $x['result']));
    ok('PDF holds the monthly figures, months and a warning when in doubt', $mf['in_doubt'] === true && count($mf['figures']) === 12 && !$miss && str_contains($txt, 'Monthly figures (INR)') && str_contains($txt, 'Apr 2026, May 2026, Jun 2026') && str_contains($txt, 'Do not rely on these figures yet') && !str_contains($read($made(['monthly_figures' => ['in_doubt' => false] + $mf])), 'Do not rely on these'));
    $go("$p/report"); $page = html_entity_decode($body, ENT_QUOTES | ENT_HTML5); ok('online report holds the same figures and methods', !array_filter($mf['figures'], fn($x) => !str_contains($page, $x['result']) || !str_contains($page, $x['method'])) && str_contains($page, 'Do not rely on these figures yet'));
    ok('PDF and page print the report ID, time and confidence', $sn['report_id'] === "{$c['reference']}-V{$rp['version_no']}" && $sn['report_made_at'] === "{$rp['created_at']} UTC" && !array_filter([$txt, preg_replace('/\s+/u', ' ', strip_tags($page))], fn($s) => substr_count($s, $sn['report_id']) < 2 || !str_contains($s, 'Report made ' . ist($rp['created_at'])) && !str_contains($s, 'Report made' . ist($rp['created_at'])) || !str_contains(strtolower($s), 'high severity, high confidence') || !str_contains($s, 'It is not the chance that a statement is false')));
    $go('/check-report'); $go('/check-report', ['reference' => $sn['report_id'], 'code' => $m0]); ok('check page accepts the printed report ID', str_contains($body, 'This report matches our record and is current'));
    $was2 = $sn; unset($was2['monthly_figures'], $was2['report_id'], $was2['report_made_at']); $x = $read(ReportPdf::make(['snapshot_json' => json_encode($was2)] + $rp));
    ok('older sealed report is drawn without them, and an older case decided now says why', !str_contains($x, 'Monthly figures') && !str_contains($x, 'Report ID') && !str_contains($x, 'confidence') && str_contains($x, 'Results') && str_contains($read($made(['monthly_figures' => null])), 'Not worked out. This case was checked before'));
    $long = $made(['findings' => array_fill(0, 40, ['page_no' => 2, 'title' => 'Long', 'evidence' => str_repeat('W', 300), 'result' => 'warning'] + $sn['findings'][0])]); $x = $read($long);
    [, $boxes] = Statement::run([Statement::tool('pdftotext'), '-bbox', $t, '-']); preg_match_all('/xMax="([\d.]+)" yMax="([\d.]+)"/', $boxes, $m);
    ok('long report runs over pages and stays inside them', preg_match('/Page 1 of (\d+)/', $x, $k) && (int)$k[1] > 3 && str_contains($x, "Page $k[1] of $k[1]") && substr_count($x, 'Warning: Long (page 2)') === 40 && max(array_map('floatval', $m[1])) < 549 && max(array_map('floatval', $m[2])) < 815);
    ok('another organisation cannot download the report', $go("$o/report?format=pdf") === '404');
    Db::q('UPDATE reports SET snapshot_json=? WHERE id=?', [str_replace('18450.50', '98450.50', $rp['snapshot_json']), $rp['id']]);
    ok('report changed in the database gives no PDF', $go("$p/report?format=pdf") === '409' && !str_contains($body, '%PDF-'));
    Db::q('UPDATE verifications SET storage_name=NULL WHERE id=?', [$c['id']]);
    ok('deleted file has no evidence page', $go("$p/evidence") === '410');
}
$p = "/app/verifications/{$good['reference']}/income"; $in = ['applicant' => 'Sample Applicant <b>', 'employer' => 'Example Textiles', 'salary' => '42,000', 'basis' => 'net'];
$go($p); $bad = $go($p, ['salary' => 'x'] + $in) === '422' && str_contains($body, 'Enter the monthly salary');
ok('income report compares, escapes, and confirms nothing', $bad && $go($p, $in) === '200' && str_contains($body, 'Indicative only') && str_contains($body, 'Not confirmed.') && substr_count($body, '<td>Not checked</td>') === 6 && !str_contains($body, 'Applicant <b>'));
$log = Db::all("SELECT target, detail FROM audit_events WHERE action='income_report_made'");
ok('declared details are not in the audit log', count($log) === 1 && $log[0]['target'] === $good['reference'] && $log[0]['detail'] === '');
$go('/app/new'); ok('another organisation cannot use a case for income', $go('/app/verifications/' . $up($B['officer'], 'clean.csv', 'LOAN-I')['reference'] . '/income', $in) === '404');
Auth::enableTwoStep($B['officer'], $secret, $at(0)); Auth::enableTwoStep($me($id), $secret, $at(0));
$signin($A['admin']['email']); $go('/login/code'); $go('/login/code', ['code' => $shown[1]]); $go('/app/users');
$go("/app/users/{$B['officer']['id']}/reset-two-step", []); $go('/app/users'); $go("/app/users/{$A['admin']['id']}/reset-two-step", []); $go('/app/users'); $go("/app/users/$id/reset-two-step", []);
ok('admin resets own organisation only, and not themselves', $me($B['officer']['id'])['totp_secret'] !== null && $me($A['admin']['id'])['totp_secret'] !== null && $me($id)['totp_secret'] === null);
$go('/app/two-step'); $go('/app/two-step/off', ['password' => 'test-password-1', 'code' => $shown[2]]);
ok('admin who starts again must set it up again', $me($A['admin']['id'])['totp_secret'] === null && $go('/app') === '/app/two-step');
[$code] = Statement::run([PHP_BINARY, __DIR__ . '/../bin/reset-two-step.php', $B['officer']['email']]);
ok('server command resets a locked-out user', $code === 0 && $me($B['officer']['id'])['totp_secret'] === null);
require __DIR__ . '/malware.php';
require __DIR__ . '/descriptions.php';
require __DIR__ . '/numbers.php';
require __DIR__ . '/accounts.php';
proc_terminate($srv); proc_close($srv);

ok('install uses the settings file it is given', str_contains(Statement::run([PHP_BINARY, __DIR__ . '/../bin/install.php'])[1], 'Already installed'));
// Three reading faults found by the Phase 1 validation
$head = "HDFC Bank\n\nDate      Narration            Withdrawal Amt.     Deposit Amt.     Closing Balance\n";
$row2 = "01/04/26  NEFT DEMO                                    500.00         1,500.00\n02/04/26  POS SHOP                   200.00                            1,300.00\n\n";
$sums = "Opening Balance   Dr Count   Cr Count   Debits      Credits     Closing Bal\n1,000.00          1          1          200.00      500.00      1,300.00\n";
$x = Statement::pdfText($head . $row2 . $sums); ok('summary with counts between the amounts: opening, closing and totals are the right ones', $x['opening'] === 100000 && $x['closing'] === 130000 && $x['totals'] === [[20000, 50000, true]] && !Analyzer::analyse($x)['breaks']);
$x = Statement::pdfText($head . $row2 . "Opening Balance   Credits   Debits   Closing Bal\n1,000.00   500.00   200.00   1,300.00\n"); ok('summary with credits first is matched by its headings', $x['opening'] === 100000 && $x['totals'] === [[20000, 50000, true]]);
$x = Statement::pdfText($head . $row2 . "Opening Balance   Debits   Credits   Closing Bal\n200.00   500.00   1,300.00\n"); ok('summary with a missing amount is not guessed', $x['opening'] === null && $x['closing'] === null && $x['totals'] === []);
$x = Statement::pdfText("Txn Date   Value Date   Description        Debit      Credit      Balance\n10 Apr     10 Apr       BY TRANSFER                   500.00      1,500.00\n2026       2026         NEFT DEMO\n11 Apr     11 Apr       POS SHOP           200.00                 1,300.00\n2026       2026\n");
ok('a date printed over two lines gives the right year, side and description', array_map(fn($r) => [$r['date'], $r['debit'], $r['credit'], $r['narration']], $x['rows']) === [['2026-04-10', 0, 50000, 'BY TRANSFER NEFT DEMO'], ['2026-04-11', 20000, 0, 'POS SHOP']] && !$x['skipped']);
$x = Statement::pdfText($head . $row2 . "?? Apr    POS OTHER                  100.00                            1,200.00\n03/04/26  POS LAST                   100.00                            1,100.00\n"); ok('a line with amounts but no readable date is reported, also in a PDF', count($x['rows']) === 3 && count($x['skipped']) === 1);
$many = fn(int $good, int $bad) => "Date,Description,Debit,Credit,Balance\n" . implode('', array_map(fn($i) => "01/04/2026,DEMO $i,,1.00,$i.00\n", range(1, $good))) . str_repeat("01/04/2026,DEMO,,x,1.00\n", $bad);
$put = function (string $csv) use ($dir, $who, $B, $meta) { file_put_contents("$dir/part.csv", $csv); return Verification::create($who($B['officer']), ['tmp_name' => "$dir/part.csv", 'name' => 'part.csv', 'size' => strlen($csv), 'error' => 0], ['customer_ref' => 'LOAN-PART'] + $meta, ''); };
ok('a file is refused when more than 1 line in 10 is unread, and no case is made', throws(fn() => $put($many(17, 2)), '2 of 19 transaction lines') && !Db::one("SELECT id FROM verifications WHERE customer_ref='LOAN-PART'") && (bool)$put($many(18, 2)));
// The printed period, and one statement used for two customers
$say = fn(string $top) => Statement::csv("$top\nDate,Description,Debit,Credit,Balance\n01/04/2026,A,,1.00,1.00\n")['period'] ?? null; $q2 = ['2026-04-01', '2026-06-30'];
ok('printed period is read in each style', array_map($say, ['Statement From : 01/04/2026 To : 30/06/2026', 'Account Statement from 1 Apr 2026 to 30 Jun 2026', 'in INR for the period April 01, 2026 - June 30, 2026', 'for the period April 01, 2026 June 30, 2026', "Start Date,: 1 Apr 2026\nEnd Date,: 30 Jun 2026", ',Transaction Period,From 01-04-2026 To 30-06-2026']) === array_fill(0, 6, $q2));
ok('a period that is missing, reversed or not a date is not guessed', array_map($say, ['Page 1', 'From : 30/06/2026 To : 01/04/2026', 'From : 31/02/2026 To : 30/06/2026', 'Generated 01/07/2026']) === [null, null, null, null]);
$t2 = Db::insert('tenants', ['name' => 'Shared', 'created_at' => now()]); $t3 = Db::insert('tenants', ['name' => 'Other lender', 'created_at' => now()]);
$add = function (string $csv, string $ref, ?int $tenant = null) use ($dir, $t2, $meta) { file_put_contents("$dir/s.csv", $csv); $t = $tenant ?? $t2; $v = Verification::find($t, Verification::create(['tenant_id' => $t, 'created_by' => null, 'api_key_id' => null, 'actor' => 'test'], ['tmp_name' => "$dir/s.csv", 'name' => 's.csv', 'size' => strlen($csv), 'error' => 0], ['customer_ref' => $ref] + $meta, '')); return [$v, array_column(Verification::findingsFor($v), null, 'reason_code')]; };
$base = fn(string $period, string $acct = '1234', int $rise = 0) => "HDFC Bank\n$period\nAccount No,0000000000$acct\nDate,Description,Debit,Credit,Balance\nOpening Balance,,,,777.77\n05/04/2026,A DEMO,,100.00,877.77\n10/04/2026,B DEMO,50.00,,827.77\n20/05/2026,C DEMO,,10.00,837.77\n25/06/2026,SALARY,," . Money::dec(20000 + $rise) . ',' . Money::dec(103777 + $rise) . "\n";
[$v1, $f1] = $add($base('From : 01/04/2026 To : 30/06/2026'), 'CUST-1');
ok('transactions that fit the printed period pass, and both periods are kept', ($f1['PERIOD_COVERED']['result'] ?? '') === 'passed' && (Verification::snapshot($v1)['printed_period'] ?? null) === ['from' => $q2[0], 'to' => $q2[1]] && $v1['period_from'] === '2026-04-05');
[, $f] = $add($base('From : 01/01/2026 To : 30/06/2026', '9001'), 'CUST-1'); ok('a period with more than 31 empty days at one end is a warning', ($f['PERIOD_GAP']['result'] ?? '') === 'warning' && str_contains($f['PERIOD_GAP']['evidence'], '94 days'));
[, $f] = $add($base('From : 01/05/2026 To : 30/06/2026', '9002'), 'CUST-1'); ok('transactions outside the printed period are a warning', ($f['OUTSIDE_PERIOD']['result'] ?? '') === 'warning' && str_contains($f['OUTSIDE_PERIOD']['evidence'], '2 transaction(s)'));
[$v, $f] = $add($base('No period here', '9003'), 'CUST-1'); ok('no printed period is reported as not checked', ($f['PERIOD_NOT_FOUND']['result'] ?? '') === 'not_checked' && array_key_exists('printed_period', $sn = Verification::snapshot($v)) && $sn['printed_period'] === null);
ok('the same customer again is not called another customer', !isset($f1['SAME_ROWS_OTHER_CUSTOMER']) && !isset($f['SAME_ROWS_OTHER_CUSTOMER']));
[, $f] = $add($base('Another heading', '9003'), 'CUST-2'); $x = $f['SAME_ROWS_OTHER_CUSTOMER'] ?? null; ok('one statement for two customers is found when the file differs', $x && $x['result'] === 'warning' && $x['severity'] === 'medium' && str_contains($x['evidence'], '4 of 4 transactions') && str_contains($x['evidence'], 'CUST-1'));
[, $f] = $add($base('From : 01/04/2026 To : 30/06/2026', '5555', 5000000), 'CUST-3'); $x = $f['SAME_ROWS_OTHER_CUSTOMER'] ?? null; ok('it is found with another account number and a raised salary, and rated higher', $x && $x['severity'] === 'high' && str_contains($x['evidence'], '3 of 4 transactions') && str_contains($x['evidence'], 'account numbers differ'));
[, $f] = $add($base('From : 01/04/2026 To : 30/06/2026  '), 'CUST-4', $t3); ok('another organisation is never compared or named', !isset($f['SAME_ROWS_OTHER_CUSTOMER']) && !str_contains(json_encode($f), 'CUST-1'));
[, $f] = $add(str_replace(['877.77', '827.77', '837.77', '777.77', '1037.77'], ['1877.77', '1827.77', '1837.77', '1777.77', '2037.77'], $base('From : 01/04/2026 To : 30/06/2026')), 'CUST-5'); ok('equal amounts with other balances are not a match', !isset($f['SAME_ROWS_OTHER_CUSTOMER']) && !isset($f['BALANCE_BREAK']));
// Reference columns, regular salary and EMI, and small reading faults
$h = "  Date       Narration                        Chq./Ref.No.      Value Dt    Withdrawal Amt.   Deposit Amt.   Closing Balance\n";
$x = Statement::pdfText($h . "  01/04/26   NEFT CR-DEMO TEXTILES            0000007000        01/04/26                      100.00         200.00\n  02/04/26   UPI-DEMO SHOP-900001             0000007001        02/04/26    50.00                            150.00\n             GROCERY\n  02/04/26   UPI-DEMO SHOP-900001             0000007002        02/04/26    50.00                            100.00\n  03/04/26   ATW 0042                                           03/04/26    50.00                             50.00\n")['rows'];
ok('reference number and value date stay out of the description', array_column($x, 'narration') === ['NEFT CR-DEMO TEXTILES', 'UPI-DEMO SHOP-900001 GROCERY', 'UPI-DEMO SHOP-900001', 'ATW 0042']);
$x[1]['narration'] = $x[2]['narration']; ok('equal payments with other reference numbers are not called duplicates', Analyzer::analyse(['rows' => $x, 'opening' => 10000, 'closing' => null])['duplicates'] === []);
$x = Statement::pdfText("  Date       Narration                           Withdrawal Amt.   Deposit Amt.   Closing Balance\n  01/04/26   BILL  0000007000                    50.00                            150.00\n")['rows']; ok('without a reference column a number in the description is kept', $x[0]['narration'] === 'BILL 0000007000');
$reg = function (array $in) { $r = []; $b = 100000000; foreach ($in as [$d, $n, $m]) { $b += $m; $r[] = ['date' => $d, 'narration' => $n, 'debit' => max(0, -$m), 'credit' => max(0, $m), 'balance' => $b, 'page' => 1, 'line' => 1]; } $a = Analyzer::analyse(['rows' => $r, 'opening' => 100000000, 'closing' => null]); return [array_column($a['rows'], 'category'), $a['summary']['figures'], array_column(Figures::table($a['summary']['figures']), null, 0)]; };
$pay = fn(string $n, int ...$m) => array_map(fn($i, $x) => [sprintf('2026-%02d-0%d', 4 + $i, 1 + $i), $n, $x], array_keys($m), $m);
[$c, $f, $t] = $reg($pay('BY TRANSFER-NEFT*HDFC0000000*N0091*EXAMPLE TEXTILES', 6200000, 6200000, 6500000)); ok('a regular transfer from one payer is likely salary, and says so', $c === array_fill(0, 3, 'likely_salary') && $f['salary'] === 6200000 && str_contains($t['Usual monthly salary'][1], 'likely') && str_contains($t['Usual monthly salary'][2], 'rent'));
foreach (['two months only' => $pay('NEFT EXAMPLE TEXTILES', 100, 100), 'amounts that change a lot' => $pay('NEFT EXAMPLE TEXTILES', 100, 300, 100), 'rent' => $pay('NEFT EXAMPLE TEXTILES RENT', 100, 100, 100), 'UPI' => $pay('UPI-EXAMPLE TEXTILES', 100, 100, 100), 'no payer name' => $pay('NEFT 0042', 100, 100, 100)] as $k => $in) ok("not likely salary: $k", !in_array('likely_salary', $reg($in)[0], true));
[$c] = $reg([...$pay('NEFT EXAMPLE TEXTILES', 500, 500, 500), ['2026-06-04', 'NEFT DEMO MILLS SALARY', 900]]); ok('a named salary stops guessing', !in_array('likely_salary', $c, true));
[$c, $f, $t] = $reg($pay('ACH D- SAMPLE FINANCE LTD-0042', -875000, -875000, -875000)); ok('a regular mandate to a finance company is a likely EMI and is counted', $c === array_fill(0, 3, 'likely_emi') && $f['emi'] === 875000 && str_contains($t['EMIs each month'][2], 'only likely'));
[$c, $f, $t] = $reg($pay('ACH D- SAMPLE MUTUAL FUND-0042', -5000, -5000, -5000)); ok('another regular mandate is not an EMI, and the report does not say zero', !in_array('likely_emi', $c, true) && $f['emi'] === null && str_contains($t['EMIs each month'][2], '1 regular mandate'));
ok('no loan payment seen says none found, not 0.00', $reg($pay('POS DEMO SHOP', -100, -100))[2]['EMIs each month'][1] === 'None found');
ok('a regular payer with the declared employer name still counts in the salary check', count(Income::compare(array_map(fn($i) => ['seq' => $i, 'txn_date' => "2026-0$i-01", 'credit' => '62000.00', 'narration' => 'NEFT EXAMPLE TEXTILES', 'category' => 'likely_salary'], [4, 5, 6]), 'Example Textiles', 6200000, 'net', '2026-04-01', '2026-06-30')['rows']) === 3);
$x = Statement::csv("State Bank of India\nAccount Number,: _00000000008765\nDate,Description,Debit,Credit,Balance\n01/04/2026,A,,1.00,1.00\n"); ok('account number after an underscore is read', $x['account'] === 'XXXX8765');
$tsv = fn(string $s) => Statement::pdfText("$s\n  Date       Narration        Withdrawal   Deposit   Balance\n  01/04/26   A                             1.00      1.00\n", 'scan')['basis'];
ok('a scan that reads the zero in an IFSC as O still names the bank', $tsv('IFS Code : SBINO0O0123') === 'IFSC code SBIN0000123' && $tsv('IFS Code : SBINO0AB12O') === 'IFSC code SBIN00AB12O' && $tsv('IFS Code : ABCDO000123') === '');
$xls = function (string $body) use ($dir) { file_put_contents("$dir/t.xls", $body); try { return (new ReflectionMethod('Verification', 'checkUpload'))->invoke(null, ['tmp_name' => "$dir/t.xls", 'name' => 't.xls', 'size' => strlen($body), 'error' => 0]); } catch (StatementError $e) { return $e->getMessage(); } };
ok('an .xls file that is really text is read, and a web page is refused', $xls("Date\tDescription\n") === 'csv' && str_contains($xls('<html><table>'), 'web page') && str_contains($xls("\xD0\xCF\x11\xE0"), 'older Excel') && !str_contains($xls("a\0b"), 'csv'));
// A poor photo is refused with advice that fits it
$why = function (callable $f) { try { $f(); return ''; } catch (StatementError $e) { return $e->getMessage(); } };
$poor = $why(fn() => Statement::pdfText("BLURRED PAGE\n", 'scan')); ok('a photo without readable rows gets photo advice, not only a layout message', str_contains($poor, 'may be unclear') && str_contains($poor, 'bank’s website or app') && str_contains($poor, 'straight above'));
ok('a PDF or CSV without rows gets no photo advice', !str_contains($m = $why(fn() => Statement::pdfText("PAGE\n")), 'straight above') && str_contains($m, 'layout is not supported'));
ok('a page without any text gets the same photo advice', str_contains($why(fn() => Scan::words([''])), 'straight above'));
$bad = "Date,Description,Debit,Credit,Balance\n01/04/2026,A,,1.00,1.00\n02/04/2026,B,,x,2.00\n"; $m = $why(fn() => $add($bad, 'CUST-9')); ok('a CSV with unread lines is not told to send a better picture', str_contains($m, '1 of 2 transaction lines') && !str_contains($m, 'picture') && !str_contains($m, 'straight above'));
ok('unread lines in a photo give photo advice', str_contains(Verification::tooManyUnread(6, 28, 'scan'), '6 of 28 transaction lines') && str_contains(Verification::tooManyUnread(6, 28, 'scan'), 'straight above') && Verification::tooManyUnread(2, 20, 'scan') === null);
// The example in the specification YFAI-EMP-DEMO-007: 70,000 declared, 70,000 seen six times
$six = fn(string $text, string $cat) => array_map(fn($m) => ['seq' => $m, 'txn_date' => "2026-0$m-01", 'credit' => '70000.00', 'narration' => $text, 'category' => $cat], range(1, 6)); $inc = fn(array $t) => Income::compare($t, 'Sample Employer Services Ltd.', 7000000, 'net', '2026-01-01', '2026-06-30');
$r = $inc($six('NEFT SAMPLE EMPLOYER SERVICES', 'likely_salary')); ok('the specification example is indicative only, with no difference', $r['result'] === 'indicative_only' && $r['gap'] === 0 && count($r['months']) === 6 && $r['other'] === null);
$r = $inc($six('NEFT DEMO MILLS', 'likely_salary')); ok('regular credits from another payer are shown but never counted', $r['result'] === 'inconclusive' && $r['rows'] === [] && $r['other'] === ['count' => 6, 'typical' => 7000000]);
ob_start(); (function () use ($r) { $v = ['reference' => 'X', 'customer_ref' => 'X', 'period_from' => '2026-01-01', 'period_to' => '2026-06-30', 'status' => 'pending_review']; $d = ['applicant' => 'A', 'employer' => 'B', 'designation' => '', 'start' => '', 'residence' => '', 'basis' => 'net']; $pay = 7000000; $final = null; $tenant = 'T'; include __DIR__ . '/../views/income_report.php'; })(); $h = ob_get_clean();
ok('the income report shows them, and lists every check of the specification', str_contains($h, 'Regular credits not counted') && !array_filter(['Employer exists', 'Employment confirmed', 'Salary slip', 'Salary credits', 'Employment tenure', 'Address document', 'Address visit'], fn($x) => !str_contains($h, $x)) && substr_count($h, '<td>Not checked</td>') === 6);
// The daily data check finds each kind of damage
$cd = fn() => Statement::run([PHP_BINARY, __DIR__ . '/../bin/check-data.php']);
Db::q('DELETE FROM reports'); Db::q('DELETE FROM audit_events'); Db::q('UPDATE verifications SET storage_name=NULL'); // the tests above damaged some on purpose
$u = $B['officer']; $one = Verification::find((int)$u['tenant_id'], Verification::create($who($u), $file('clean.csv'), ['customer_ref' => 'LOAN-CD'] + $meta, '')); [$c0, $o0] = $cd();
ok('data check passes on whole data and prints no contents', $c0 === 0 && str_contains($o0, 'Checked 1 document(s), 1 report(s)') && !preg_match('/LOAN-CD|SALARY/', $o0));
$p = "$dir/{$one['storage_name']}"; $keep = file_get_contents($p); file_put_contents($p, strrev($keep)); [$c1, $o1] = $cd(); unlink($p); [$c2, $o2] = $cd(); file_put_contents($p, $keep);
ok('data check finds a damaged and a missing document', $c1 === 1 && $c2 === 1 && str_contains($o1, "{$one['reference']}: the document cannot be opened") && str_contains($o2, "{$one['reference']}: the document cannot be opened"));
if (Db::isMysql()) { // SQLite lets only one process write at a time
    $jobs = array_map(function () use ($u, $B) { $log = tmpfile(); return [proc_open([PHP_BINARY, __DIR__ . '/worker.php', (string)$u['id'], (string)$B['reviewer']['id']], [['pipe', 'r'], $log, $log], $pipes, null, null, ['bypass_shell' => true]), $log]; }, range(1, 6));
    $said = ''; foreach ($jobs as [$p, $log]) { proc_close($p); rewind($log); $said .= stream_get_contents($log); }
    ok('uploads and decisions at the same moment all succeed and keep the audit log whole', $said === '' && (int)Db::one("SELECT COUNT(*) c FROM verifications WHERE customer_ref='LOAN-P' AND status='accepted'")['c'] === 30 && !audit_broken_at((int)$u['tenant_id']));
}
Db::q('UPDATE reports SET snapshot_json=?', ['{}']); Db::q("UPDATE audit_events SET actor='x'"); Db::q("UPDATE verifications SET created_at='2020-01-01 00:00:00' WHERE id=?", [$one['id']]); [$c3, $o3] = $cd();
ok('data check finds a changed report, a changed audit log and an overdue file', $c3 === 1 && str_contains($o3, 'changed after it was sealed') && str_contains($o3, 'audit log broken at entry') && str_contains($o3, '1 document(s) are past the retention'));

// Accuracy measuring tool, on invented files with known answers
$vd = "$dir-valid"; mkdir($vd);
putenv("FINTRUST_VALIDATION_OUT=$vd"); $go2 = fn(string ...$more) => Statement::run([PHP_BINARY, __DIR__ . '/validate.php', '--demo', ...$more], 180);
[$vc, $vo] = $go2(); $vp = glob("$vd/v*/results.json")[0] ?? null; $vr = $vp ? json_decode(file_get_contents($vp), true) : null;
if ($has === 127) echo "skip  accuracy tool: pdftotext not found\n";
else {
    $vb = $vr['by_bank']['Invented Bank'] ?? null; $res = array_column($vr['cases'] ?? [], 'result', 'id');
    ok('accuracy tool: known answers come out right', $vb && $vb['figures_right']['k'] === 2 && $vb['rows_right']['k'] === 64 && $vb['caught']['k'] === 7 && $vb['caught']['n'] === 8 && $res['DEMO-05'] === 'missed');
    ok('accuracy tool: a miss is a miss, and few files are never a pass', $vc === 1 && $vr['verdicts']['Invented Bank']['caught'] === 'target missed' && $vr['verdicts']['Invented Bank']['figures_right'] === 'too few files');
    $vh = file_get_contents(dirname($vp) . '/report.html');
    ok('accuracy report says invented, and holds no descriptions or account numbers', str_contains($vh, 'These files are invented') && !preg_match('/SALARY|GROCERY|4321|EXAMPLE TEXTILES/', $vh . file_get_contents($vp)));
}
if ($vr) ok('accuracy tool: each field is measured on its own', array_map(fn($x) => "{$x['k']}/{$x['n']}", $vb['fields']) === ['bank_shown' => '2/2', 'account_last4' => '2/2', 'ifsc_shown' => '2/2', 'transactions' => '2/2', 'opening' => '2/2', 'closing' => '2/2', 'debits' => '2/2', 'credits' => '2/2', 'date' => '64/64', 'amounts' => '64/64', 'balance' => '64/64', 'narration' => '64/64'] && !str_contains($vh . file_get_contents($vp), 'HDFC0000000'));
// Wrong answers on purpose: every fault must show in its own field and in no other
$vi = "$vd/in"; mkdir("$vi/files", 0700, true); putenv("FINTRUST_VALIDATION_IN=$vi"); putenv("FINTRUST_VALIDATION_OUT=$vd/two"); mkdir("$vd/two");
$old = 'id,bank,kind,file,locked,consent,checked_by,transactions,opening,closing,debits,credits,adds_up,change,rows_file'; $line = 'T-1,Test,genuine,clean.csv,no,INVENTED,test,25,18450.50,65065.18,83168.82,129783.50,yes,,rows.csv';
copy("$S/clean.csv", "$vi/files/clean.csv"); $csv = file_get_contents("$S/clean.csv");
foreach (['03/04/2026,UPI-TEST' => '04/04/2026,UPI-TEST', '"8,750.00","","50,281.72"' => '"8,751.00","","50,281.72"', '"45,281.72"' => '"45,281.73"', 'UPI-DEMO FRIEND-9002,"","1,295.07"' => 'UPI-OTHER FRIEND-9002,"","1,295.07"', '17/04/2026,IMPS P2A SAMPLE RENT,"11,000.00","","35,576.79"' => '18/04/2026,IMPS P2A SAMPLE RENT,"11,000.01","","35,576.78"', 'IMPS P2A SAMPLE RENT,"11,000.00","","50,621.49"' => 'imps  p2a samplerent,"11,000.00","","50,621.49"'] as $a => $b) $csv = str_replace($a, $b, $csv, $hits) and $hits === 1 || exit("Test file changed: $a\n");
file_put_contents("$vi/files/rows.csv", $csv);
$case = function (string $text, string ...$more) use ($vi, $vd, $go2): array { file_put_contents("$vi/cases.csv", $text); foreach (glob("$vd/two/v*/*") as $f) unlink($f); foreach (glob("$vd/two/v*") as $f) rmdir($f); $o = $go2(...$more)[1]; $p = glob("$vd/two/v*/results.json")[0] ?? ''; return [$o, $p ? json_decode(file_get_contents($p), true) : null]; };
[$o1, $x] = $case("$old,bank_shown,account_last4,ifsc_shown\n$line,ICICI Bank,1235,HDFC0000001\n"); $x = $x['by_bank']['Test'] ?? null; $n = array_map(fn($y) => "{$y['k']}/{$y['n']}", $x['fields'] ?? []);
ok('accuracy tool: a wrong field is counted in that field only', $x && [$n['bank_shown'], $n['account_last4'], $n['ifsc_shown'], $n['transactions'], $n['closing']] === ['0/1', '0/1', '0/1', '1/1', '1/1'] && [$n['date'], $n['amounts'], $n['balance'], $n['narration']] === ['23/25', '23/25', '23/25', '23/25'] && $x['rows_right']['k'] === 21);
[, $x] = $case("$old\n$line\n"); $x = $x['by_bank']['Test'] ?? null;
ok('accuracy tool: an older register still works', $x && $x['fields']['ifsc_shown']['n'] === 0 && $x['fields']['date']['n'] === 25 && $x['figures_right']['k'] === 1);
$new = "$old,bank_shown,account_last4,ifsc_shown,period_from,period_to,salary_rows,emi_rows";
[, $x] = $case("$new\n$line,HDFC Bank,1234,HDFC0000000,01/04/2026,01/07/2026,1 9 17,3 11 19\nT-3,Test,altered,rows.csv,no,INVENTED,test,25,18450.50,65065.18,83168.82,129783.50,yes,Edited CSV,,,,,,,none,1\n", '--values'); $y = $x['cases'] ?? []; $fv = array_map(fn($l) => str_getcsv($l, ',', '"', ''), file(glob("$vd/two/v*/figures.csv")[0] ?? '/none', FILE_IGNORE_NEW_LINES) ?: []); $fr = implode('', array_map('file_get_contents', [...glob("$vd/two/v*/report.html"), ...glob("$vd/two/v*/results.json")]));
ok('accuracy tool: period, salary and EMI rows are measured, and a case passes only when all is right', $y && $y[0]['named_right'] === ['bank_shown' => true, 'account_last4' => true, 'ifsc_shown' => true, 'period_from' => true, 'period_to' => false, 'salary_rows' => true, 'emi_rows' => true] && $y[1]['named_right'] === ['salary_rows' => false, 'emi_rows' => false] && !$y[0]['pass'] && !$y[1]['pass'] && $y[0]['format'] === 'CSV');
ok('accuracy tool: --values puts the true and the read value side by side, and only in figures.csv', in_array(['T-1', 'closing', '65065.18', '65065.18', 'yes'], $fv, true) && in_array(['T-1', 'period_to', '2026-07-01', '2026-06-30', 'no'], $fv, true) && in_array(['T-3', 'salary_rows', 'none', '1 9 17', 'no'], $fv, true) && !str_contains($fr, '65065.18') && !str_contains($fr, '2026-06-30') && !glob("$vd/v*/figures.csv"));
[$o2] = $case("$old,bank_shown,account_last4,ifsc_shown\n$line,HDFC,00000000001234,HDFC123\n");
ok('accuracy tool: a full account number or a misspelt bank is refused', str_contains($o2, 'exactly 4 digits') && str_contains($o2, 'bank_shown must be one of') && str_contains($o2, 'ifsc_shown must look like') && !str_contains($o2, '00001234'));
if (Statement::run([$tess, '--version'])[0] !== 0) echo "NOT RUN  scan confidence in the accuracy tool: Tesseract is not installed\n";
else { copy($scanned, "$vi/files/scan.pdf"); [, $x] = $case("$old\nT-2,Test,altered,scan.pdf,no,INVENTED,test,25,18450.50,65065.18,83168.82,169783.50,no,Salary raised,\n"); $x = $x['cases'][0]['scan_confidence'] ?? []; ok('accuracy tool: scan confidence is recorded', ($x['average'] ?? 0) > ($x['lowest'] ?? 100) && $x['average'] <= 100); }
putenv('FINTRUST_VALIDATION_IN'); foreach ([...glob("$vd/two/v*/*"), ...glob("$vi/files/*"), "$vi/cases.csv"] as $f) unlink($f); foreach ([...glob("$vd/two/v*"), "$vd/two", "$vi/files", $vi] as $f) rmdir($f);
putenv('FINTRUST_VALIDATION_OUT');
foreach (glob("$vd/v*/*") as $f) unlink($f); foreach (glob("$vd/v*") as $f) rmdir($f); rmdir($vd);

foreach (glob("$dir/*") as $f) @unlink($f); @rmdir($dir);
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
