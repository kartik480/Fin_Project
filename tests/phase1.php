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

// ---- The invented banks ----
$BANKS = [
    'HDFC' => ['name' => 'HDFC Bank', 'acct' => '00000000004321', 'ifsc' => 'HDFC0000000', 'day' => 'd/m/y', 'salary' => 'NEFT CR-ICIC0000000-EXAMPLE TEXTILES LTD-SALARY', 'emi' => 'ACH D- SAMPLE FINANCE LTD-0042',
        'cols' => [['Date', 30, 'date'], ['Narration', 78, 'text'], ['Chq./Ref.No.', 270, 'ref'], ['Value Dt', 345, 'date'], ['Withdrawal Amt.', 455, 'dr'], ['Deposit Amt.', 520, 'cr'], ['Closing Balance', 583, 'bal']]],
    'SBI' => ['name' => 'State Bank of India', 'acct' => '00000000008765', 'ifsc' => 'SBIN0000000', 'day' => 'j M Y', 'salary' => 'BY TRANSFER-NEFT*HDFC0000000*N0091*EXAMPLE TEXTILES', 'emi' => 'DEBIT-ACHDr SAMPLE FINANCE EMI 0042',
        'cols' => [['Txn Date', 30, 'date'], ['Value Date', 92, 'date'], ['Description', 154, 'text'], ['Ref No./Cheque No.', 345, 'ref'], ['Debit', 470, 'dr'], ['Credit', 525, 'cr'], ['Balance', 583, 'bal']]],
    'ICICI' => ['name' => 'ICICI Bank', 'acct' => '000000005678', 'ifsc' => 'ICIC0000000', 'day' => 'd-m-Y', 'salary' => 'NEFT-HDFC0000000-EXAMPLE TEXTILES-SALARY', 'emi' => 'ACH/SAMPLE FINANCE/EMI/0042',
        'cols' => [['DATE', 30, 'date'], ['MODE', 95, 'none'], ['PARTICULARS', 140, 'text'], ['DEPOSITS', 455, 'cr'], ['WITHDRAWALS', 522, 'dr'], ['BALANCE', 583, 'bal']]],
];
/** Rows for three months, the same on every run. Amounts are whole paise. */
function rows(array $b, int $seed, int $count): array
{
    $next = function (int $n) use (&$seed): int { $seed = ($seed * 1103515245 + 12345) % 2147483648; return intdiv($seed, 65536) % $n; };
    $r = []; $month = intdiv($count, 3);
    foreach ([4, 5, 6] as $m) for ($i = 0; $i < $month; $i++) {
        $day = 1 + intdiv($i * 28, $month); $kind = '';
        [$text, $dr, $cr] = match (true) {
            $i === 0 => [$b['salary'], 0, 6200000],
            $i === 2 => [$b['emi'], 875000, 0],
            $i % 9 === 5 => ['UPI-DEMO FRIEND-demo@okbank-' . (900000 + $next(99999)), 0, 50000 + $next(400000)],
            $i % 7 === 6 => ['ATW-000000XXXXXX0000-SAMPLE NAGAR', 100000 * (1 + $next(4)), 0],
            default => [['UPI-TEST GROCERY-grocery@okbank-', 'POS SAMPLE PHARMACY ', 'UPI-EXAMPLE CABS-cabs@okbank-', 'BIL/ONL/SAMPLE POWER BOARD '][$next(4)] . (900000 + $next(99999)), 10000 + $next(180000), 0],
        };
        if ($i === 0) $kind = 'salary'; if ($i === 2) $kind = 'emi';
        $r[] = ['date' => sprintf('2026-%02d-%02d', $m, $day), 'text' => $text, 'dr' => $dr, 'cr' => $cr, 'kind' => $kind];
    }
    return balances($r);
}
function balances(array $r, int $open = 2500000): array { foreach ($r as &$x) $x['bal'] = $open += $x['cr'] - $x['dr']; return $r; }
function total(array $r, string $k): int { return array_sum(array_column($r, $k)); }

// ---- A small PDF writer ----
function wide(string $t, float $size): float { $w = 0; foreach (str_split($t) as $c) $w += str_contains(',. /-', $c) ? 0.3 : 0.556; return $w * $size; }
function text(float $x, float $y, string $t, float $size = 7.5, string $font = 'F1'): string { return "BT /$font $size Tf $x " . (842 - $y) . ' Td (' . addcslashes($t, '()\\') . ") Tj ET\n"; }
/** @param string[] $pages page contents; $jpegs draws one full-page picture on each page instead */
function pdf(string $file, array $pages, array $jpegs = []): void
{
    $o = ['<< /Type /Catalog /Pages 2 0 R >>', '', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>']; $kids = [];
    foreach ($jpegs ?: $pages as $i => $p) {
        $res = '/Font << /F1 3 0 R /F2 4 0 R >>';
        if ($jpegs) { [$w, $h] = getimagesizefromstring($p); $o[] = "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($p) . " >>\nstream\n$p\nendstream"; $res = '/XObject << /I ' . count($o) . ' 0 R >>'; $p = "q 595 0 0 842 0 0 cm /I Do Q"; }
        $o[] = '<< /Length ' . strlen($p) . " >>\nstream\n$p\nendstream"; $c = count($o);
        $o[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << $res >> /Contents $c 0 R >>"; $kids[] = count($o) . ' 0 R';
    }
    $o[1] = '<< /Type /Pages /Count ' . count($kids) . ' /Kids [' . implode(' ', $kids) . '] >>';
    $o[] = "<< /Producer (Invented sample) /CreationDate (D:20260702100000+05'30') /ModDate (D:20260702100000+05'30') >>";
    $s = "%PDF-1.4\n"; $at = []; foreach ($o as $i => $x) { $at[] = strlen($s); $s .= ($i + 1) . " 0 obj\n$x\nendobj\n"; }
    $x = strlen($s); $s .= "xref\n0 " . (count($o) + 1) . "\n0000000000 65535 f \n"; foreach ($at as $a) $s .= sprintf("%010d 00000 n \n", $a);
    file_put_contents($file, $s . 'trailer << /Size ' . (count($o) + 1) . ' /Root 1 0 R /Info ' . count($o) . " 0 R >>\nstartxref\n$x\n%%EOF\n");
}
/** Draws a statement. Options: printed = rows whose totals and closing are printed; period; wrap = dates over two lines; box = [row, new amount] typed over a white box. */
function draw(string $code, array $r, array $opt = []): array
{
    global $BANKS; $b = $BANKS[$code]; $p = $opt['printed'] ?? $r; $day = fn(string $d) => date($b['day'], strtotime($d)); $M = fn(int $x) => Money::rupees(Money::dec($x));
    [$from, $to] = $opt['period'] ?? ['2026-04-01', '2026-06-30']; $close = end($p)['bal']; $pages = [];
    $h = text(30, 30, 'INVENTED SAMPLE - NOT A REAL STATEMENT', 8, 'F2') . text(30, 46, $b['name'], 11, 'F2') . text(30, 60, 'EXAMPLE CUSTOMER, 1 SAMPLE STREET', 8);
    $h .= match ($code) {
        'HDFC' => text(330, 60, "Account No : {$b['acct']}", 8) . text(330, 72, "RTGS/NEFT IFSC : {$b['ifsc']}", 8) . text(30, 88, 'Statement From : ' . date('d/m/Y', strtotime($from)) . ' To : ' . date('d/m/Y', strtotime($to)), 8),
        'SBI' => text(30, 72, "Account Number : {$b['acct']}", 8) . text(330, 72, "IFS Code : {$b['ifsc']}", 8) . text(330, 60, 'Balance as on ' . $day($from) . ' : ' . $M(2500000), 8) . text(30, 88, 'Account Statement from ' . $day($from) . ' to ' . $day($to), 8),
        'ICICI' => text(330, 60, "IFSC Code : {$b['ifsc']}", 8) . text(30, 88, "Statement of transactions in Savings Account Number: {$b['acct']} in INR for the period " . date('F d, Y', strtotime($from)) . ' - ' . date('F d, Y', strtotime($to)), 8),
    };
    $y = 110; $right = ['dr', 'cr', 'bal']; $spots = [];
    $head = function () use ($b, &$y, $right): string { $s = ''; foreach ($b['cols'] as [$t, $x, $k]) $s .= text(in_array($k, $right, true) ? $x - wide($t, 7.5) : $x, $y, $t, 7.5, 'F2'); $y += 16; return $s; };
    $h .= $head();
    if ($code === 'ICICI') { $h .= text(30, $y, $day($from)) . text(140, $y, 'B/F') . text(583 - wide($M(2500000), 7.5), $y, $M(2500000)); $y += 14; }
    foreach ($r as $i => $x) {
        if ($y > 770) { $pages[] = $h . text(280, 820, 'Page ' . (count($pages) + 1), 7); $h = ''; $y = 40; $h .= $head(); }
        $words = wordwrap($x['text'], $code === 'SBI' ? 34 : 38, "\n", true); $lines = explode("\n", $words);
        foreach ($b['cols'] as [, $cx, $k]) {
            if ($k === 'date') { $d = $day($x['date']); if ($opt['wrap'] ?? false) { $h .= text($cx, $y, substr($d, 0, -5)) . text($cx, $y + 9, substr($d, -4)); } else $h .= text($cx, $y, $d); }
            elseif ($k === 'text') foreach ($lines as $n => $l) $h .= text($cx, $y + 9 * $n, $l);
            elseif ($k === 'ref') $h .= text($cx, $y, sprintf('%010d', 7000 + $i));
            elseif ($k !== 'none' && ($x[$k] !== 0 || $k === 'bal')) { $t = $M($x[$k]); $left = $cx - wide($t, 7.5); $spots["$i$k"] = [count($pages), $left, $y, wide($t, 7.5)]; $h .= text($left, $y, $t); }
        }
        $y += 9 * max(count($lines), ($opt['wrap'] ?? false) ? 2 : 1) + 5;
    }
    if (isset($opt['box'])) { [$row, $new] = $opt['box']; [$pg, $x, $yy, $w] = $spots["{$row}cr"]; $s = '1 1 1 rg ' . ($x - 4) . ' ' . (842 - $yy - 2) . ' ' . ($w + 5) . " 9 re f 0 0 0 rg\n" . text($x + $w - wide($new, 7.5), $yy, $new); if ($pg === count($pages)) $h .= $s; else $pages[$pg] .= $s; }
    $y += 12; $n = fn(string $k) => count(array_filter($p, fn($x) => $x[$k]));
    if ($code === 'HDFC') { foreach ([['Opening Balance', $M(2500000)], ['Dr Count', (string)$n('dr')], ['Cr Count', (string)$n('cr')], ['Debits', $M(total($p, 'dr'))], ['Credits', $M(total($p, 'cr'))], ['Closing Bal', $M($close)]] as $i => [$t, $x]) $h .= text(60 + 85 * $i, $y, $t, 7.5, 'F2') . text(60 + 85 * $i, $y + 13, $x); }
    if ($code === 'ICICI') $h .= text(140, $y, 'Total:', 7.5, 'F2') . text(455 - wide($M(total($p, 'cr')), 7.5), $y, $M(total($p, 'cr'))) . text(522 - wide($M(total($p, 'dr')), 7.5), $y, $M(total($p, 'dr'))) . text(583 - wide($M($close), 7.5), $y, $M($close));
    $h .= text(30, $y + 32, 'This is a computer generated statement.', 7); $pages[] = $h;
    return [$pages, $spots];
}

// ---- Pictures ----
/** Draws the PDF pages as pictures, 200 dots per inch. */
function pictures(string $pdf, string $kind): array
{
    [$c, , $e] = Statement::run([Statement::tool('pdftoppm'), "-$kind", '-r', '200', $pdf, "$pdf-p"]); if ($c) exit("Drawing failed: $e\n");
    $f = glob("$pdf-p*"); sort($f, SORT_NATURAL); $out = array_map('file_get_contents', $f); array_map('unlink', $f); return $out;
}
function jpeg(GdImage $g, int $q): string { ob_start(); imagejpeg($g, null, $q); return ob_get_clean(); }
/** A computed imitation of a phone photo: dark table, tilt, narrower far edge, uneven light, blur, grain, JPEG. $hard is a poor one. */
function photo(string $jpg, bool $hard): string
{
    mt_srand(7); $a = imagecreatefromstring($jpg); $w = imagesx($a); $h = imagesy($a); $W = $w + 300; $H = $h + 300; $g = imagecreatetruecolor($W, $H); imagefill($g, 0, 0, imagecolorallocate($g, 62, 52, 45));
    $pinch = $hard ? 0.06 : 0.015; for ($y = 0; $y < $h; $y++) { $k = 1 - $pinch * (1 - $y / $h); imagecopyresampled($g, $a, (int)(150 + $w * (1 - $k) / 2), 150 + $y, 0, $y, (int)($w * $k), 1, $w, 1); }
    $g = imagerotate($g, $hard ? 4 : 0.8, imagecolorallocate($g, 62, 52, 45)); $W = imagesx($g); $H = imagesy($g);
    for ($i = 0; $i < ($hard ? 3 : 1); $i++) imagefilter($g, IMG_FILTER_GAUSSIAN_BLUR);
    imagealphablending($g, true); for ($x = 0; $x < $W; $x += 4) imagefilledrectangle($g, $x, 0, $x + 3, $H, imagecolorallocatealpha($g, 0, 0, 0, 127 - (int)(($hard ? 75 : 25) * $x / $W)));
    for ($i = 0; $i < $W * $H / 60; $i++) { $v = mt_rand(0, 255); imagesetpixel($g, mt_rand(0, $W - 1), mt_rand(0, $H - 1), imagecolorallocatealpha($g, $v, $v, $v, 90)); }
    return jpeg($g, $hard ? 55 : 80);
}

// ---- Spreadsheets ----
function cells(string $code, array $r): array
{
    global $BANKS; $b = $BANKS[$code]; $d = fn(string $x) => date($code === 'ICICI' ? 'd/m/Y' : $b['day'], strtotime($x)); $m = fn(int $x) => $x ? Money::dec($x) : ''; $t = [['INVENTED SAMPLE - NOT A REAL STATEMENT'], [$b['name']]];
    if ($code === 'HDFC') { array_push($t, ['Account No : ' . $b['acct']], ['RTGS/NEFT IFSC : ' . $b['ifsc']], ['Statement From : 01/04/2026 To : 30/06/2026'], ['Date', 'Narration', 'Chq./Ref.No.', 'Value Dt', 'Withdrawal Amt.', 'Deposit Amt.', 'Closing Balance'], array_fill(0, 7, '********')); foreach ($r as $i => $x) $t[] = [$d($x['date']), $x['text'], sprintf('%010d', 7000 + $i), $d($x['date']), $m($x['dr']), $m($x['cr']), $m($x['bal'])]; }
    if ($code === 'SBI') { array_push($t, ['Account Number', ': _' . $b['acct']], ['IFS Code', ': ' . $b['ifsc']], ['Balance as on 1 Apr 2026', ': 25,000.00'], ['Start Date', ': 1 Apr 2026'], ['End Date', ': 30 Jun 2026'], ['Txn Date', 'Value Date', 'Description', 'Ref No./Cheque No.', '        Debit', 'Credit', 'Balance']); foreach ($r as $i => $x) $t[] = [$d($x['date']), $d($x['date']), $x['text'], sprintf('%010d', 7000 + $i), $m($x['dr']), $m($x['cr']), $m($x['bal'])]; $t[] = ['**This is a computer generated statement and does not require a signature']; }
    if ($code === 'ICICI') { array_push($t, ['', 'Account Number', $b['acct'] . ' ( INR ) - EXAMPLE CUSTOMER'], ['', 'IFSC Code', $b['ifsc']], ['', 'Transaction Period', 'From 01/04/2026 To 30/06/2026'], ['', 'S No.', 'Value Date', 'Transaction Date', 'Cheque Number', 'Transaction Remarks', 'Withdrawal Amount (INR )', 'Deposit Amount (INR )', 'Balance (INR )']); foreach ($r as $i => $x) $t[] = ['', (string)($i + 1), $d($x['date']), $d($x['date']), '-', $x['text'], $m($x['dr']) ?: '0.0', $m($x['cr']) ?: '0.0', $m($x['bal'])]; }
    return $t;
}
function csv_file(string $file, array $t, string $by = ','): void { $f = fopen($file, 'w'); foreach ($t as $c) fputcsv($f, $c, $by, '"', ''); fclose($f); }
function xlsx_file(string $file, array $t): void
{
    $s = ''; foreach ($t as $i => $c) { $s .= '<row r="' . ($i + 1) . '">'; foreach ($c as $k => $v) if ($v !== '') { $at = chr(65 + $k) . ($i + 1); $s .= preg_match('/^\d+\.\d+$/', $v) ? "<c r=\"$at\"><v>$v</v></c>" : "<c r=\"$at\" t=\"inlineStr\"><is><t>" . htmlspecialchars($v, ENT_XML1) . '</t></is></c>'; } $s .= '</row>'; }
    $z = new ZipArchive(); $z->open($file, ZipArchive::CREATE); $x = '<?xml version="1.0" encoding="UTF-8"?>'; $n = 'http://schemas.openxmlformats.org'; $z->addFromString('[Content_Types].xml', "$x<Types xmlns=\"$n/package/2006/content-types\"/>");
    $z->addFromString('xl/workbook.xml', "$x<workbook xmlns=\"$n/spreadsheetml/2006/main\" xmlns:r=\"$n/officeDocument/2006/relationships\"><sheets><sheet name=\"S\" sheetId=\"1\" r:id=\"r1\"/></sheets></workbook>");
    $z->addFromString('xl/_rels/workbook.xml.rels', "$x<Relationships xmlns=\"$n/package/2006/relationships\"><Relationship Id=\"r1\" Target=\"worksheets/s.xml\"/></Relationships>");
    $z->addFromString('xl/worksheets/s.xml', "$x<worksheet xmlns=\"$n/spreadsheetml/2006/main\"><sheetData>$s</sheetData></worksheet>"); $z->close();
}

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
