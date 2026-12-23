<?php
declare(strict_types=1);

final class StatementError extends RuntimeException {}

/** Reads a bank statement (CSV, Excel, PDF through Poppler, or a scan through Tesseract) into rows. It never repairs or guesses a balance. */
final class Statement
{
    private const DATE = '(\d{1,2}[\/.-]\d{1,2}[\/.-]\d{2,4}|\d{4}-\d{2}-\d{2}|\d{1,2}[ -][A-Za-z]{3,9}(?: ?[,-] ?| )\d{2,4})'; // one space at most, because two begin the next column
    private const NO_YEAR = '\d{1,2}[ \/.-](?:[A-Za-z]{3,9}|\d{1,2})[\/.,-]?'; // the year is printed on the line below
    private const AMOUNT = '/(?<![\d.,A-Za-z])[(-]?(?:\d{1,3}(?:,\d{2,3})+|\d+)\.\d{1,2}\)?(?:\s{0,40}(?:Cr|Dr)\b\.?)?(?![\d,]|\.\d)/i';
    public const BANKS = [
        'HDFC' => 'HDFC Bank', 'SBIN' => 'State Bank of India', 'ICIC' => 'ICICI Bank', 'UTIB' => 'Axis Bank',
        'KKBK' => 'Kotak Mahindra Bank', 'INDB' => 'IndusInd Bank', 'YESB' => 'YES Bank', 'IDFB' => 'IDFC FIRST Bank',
        'FDRL' => 'Federal Bank', 'BARB' => 'Bank of Baroda', 'PUNB' => 'Punjab National Bank', 'CNRB' => 'Canara Bank',
        'UBIN' => 'Union Bank of India', 'IDIB' => 'Indian Bank', 'BKID' => 'Bank of India',
    ];

    public static function read(string $path, string $type, string $password = ''): array
    {
        $out = match ($type) {
            'csv' => self::csv(file_get_contents($path)),
            'xlsx' => self::excel(file_get_contents($path)),
            'pdf' => ($text = self::pdfToText($path, $password)) !== '' ? self::pdfText($text) : self::scan(Scan::read($path, $type, $password)),
            default => self::scan(Scan::read($path, $type, '')),
        };
        $n = count($out['rows']);
        // Some banks print newest first. Turn those into time order.
        if ($n > 1 && $out['rows'][0]['date'] > $out['rows'][$n - 1]['date']) $out['rows'] = array_reverse($out['rows']);
        return $out;
    }

    // ---- CSV ----

    public static function csv(string $raw): array
    {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        $sample = substr($raw, 0, 20000);
        $delim = ',';
        foreach ([';', "\t", '|'] as $d) if (substr_count($sample, $d) > substr_count($sample, $delim)) $delim = $d;

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $raw);
        rewind($fh);
        $all = []; $line = 0;
        while (($c = fgetcsv($fh, 0, $delim, '"', '')) !== false) $all[++$line] = $c;
        return self::table('csv', $all);
    }

    /** Uses the one sheet that holds a statement. */
    private static function excel(string $raw): array
    {
        $found = []; $why = null;
        foreach (Xlsx::sheets($raw) as $sheet) try { $found[] = self::table('xlsx', $sheet); } catch (StatementError $e) { $why ??= $e; }
        if (count($found) > 1) throw new StatementError('This Excel file has more than one sheet with transactions. Upload one sheet at a time.');
        return $found[0] ?? throw $why ?? new StatementError('This Excel file has no cells.');
    }

    /** Reads rows of cells. The keys are the line numbers shown to the reader. */
    private static function table(string $format, array $all): array
    {
        $col = null; $head = ''; $rows = []; $skipped = []; $totals = []; $opening = $closing = null;
        foreach ($all as $line => $c) {
            $c = array_map(fn($x) => trim((string)$x), $c);
            $text = implode(' ', $c);
            if ($col === null) {
                $col = self::columns($c);
                if ($col === null) { $head .= $text . "\n"; $opening ??= self::labelled($text, 'opening balance'); }
                continue;
            }
            $date = self::date($c[$col['date']] ?? '');
            $bal = Money::parse($c[$col['balance']] ?? '');
            if (preg_match('/opening balance|brought forward|\bB\/F\b/i', $text) && $bal !== null && !$rows) { $opening = $bal; continue; }
            if (preg_match('/closing balance|carried forward/i', $text) && $bal !== null) { $closing = $bal; continue; }
            if (!$date && $rows && preg_match('/\btotals?\b/i', $text)) {
                [$dr, $cr] = self::csvAmounts($c, $col);
                if ($dr && $cr) $totals[] = [$dr, $cr, (bool)preg_match('/grand/i', $text)];
                continue;
            }
            if (!$date) { if ($bal !== null && !preg_match('/total/i', $text)) $skipped[] = $line; continue; }
            [$dr, $cr] = self::csvAmounts($c, $col);
            if ($bal === null || ($dr === 0 && $cr === 0) || $dr === null) { $skipped[] = $line; continue; }
            $rows[] = self::row($date, $c[$col['narration']] ?? '', $dr, $cr, $bal, 1, $line);
        }
        if ($col === null) throw new StatementError('No heading row found. The file needs columns for date, description, debit, credit and balance.');
        return self::pack($format, $rows, $skipped, $head, $opening, $closing, 0, $totals);
    }

    private static function columns(array $cells): ?array
    {
        $want = [
            'date' => '/^(txn|tran|transaction|posting|post)?\.? ?date\b/i', 'narration' => '/narration|description|particular|remark|details/i',
            'debit' => '/withdraw|debit|^dr\b/i', 'credit' => '/deposit|credit|^cr\b/i', 'balance' => '/balance/i',
            'amount' => '/^(transaction |txn )?amount/i', 'kind' => '/^(dr ?\/ ?cr|cr ?\/ ?dr|type|debit ?\/ ?credit)/i',
        ];
        $col = [];
        foreach ($cells as $i => $h) foreach ($want as $k => $re) {
            if (!isset($col[$k]) && preg_match($re, $h) && !($k !== 'kind' && preg_match($want['kind'], $h))) { $col[$k] = $i; break; }
        }
        if (!isset($col['date'])) foreach ($cells as $i => $h) if (preg_match('/date/i', $h)) { $col['date'] = $i; break; }
        $ok = isset($col['date'], $col['narration'], $col['balance']) && (isset($col['debit'], $col['credit']) || isset($col['amount']));
        return $ok ? $col : null;
    }

    /** Returns [debit, credit] in paise, or [null, null] when unreadable. */
    private static function csvAmounts(array $c, array $col): array
    {
        if (isset($col['debit'], $col['credit'])) {
            $get = function (string $s): ?int {
                if ($s === '' || $s === '-') return 0;
                $v = Money::parse($s);
                return $v === null ? null : abs($v);
            };
            $d = $get($c[$col['debit']] ?? ''); $k = $get($c[$col['credit']] ?? '');
            return $d === null || $k === null ? [null, null] : [$d, $k];
        }
        $raw = $c[$col['amount']] ?? '';
        $a = Money::parse($raw);
        if ($a === null) return [null, null];
        $kind = $c[$col['kind'] ?? -1] ?? '';
        if (preg_match('/^(dr|d|debit)\b/i', $kind)) return [abs($a), 0];
        if (preg_match('/^(cr|c|credit)\b/i', $kind)) return [0, abs($a)];
        if ($a < 0) return [-$a, 0];
        return preg_match('/^\+|cr\.?$/i', $raw) ? [0, $a] : [null, null];
    }

    // ---- PDF ----

    public static function tool(string $name): string
    {
        $dir = (string)config('poppler_dir');
        return $dir === '' ? $name : rtrim($dir, '/\\') . '/' . $name . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
    }

    /** Runs a program without a shell and stops it after $seconds. Returns [exit code, stdout, stderr]; 124 means stopped. */
    public static function run(array $cmd, int $seconds = 60, ?string $cwd = null): array
    {
        // Output goes to files, because Windows cannot wait on a pipe with a time limit.
        $out = tmpfile(); $err = tmpfile();
        $p = @proc_open($cmd, [['pipe', 'r'], $out, $err], $pipes, $cwd, null, ['bypass_shell' => true]);
        if (!$p) return [127, '', 'not found'];
        fclose($pipes[0]);
        $end = microtime(true) + $seconds; $wait = 2000;
        while (($s = proc_get_status($p))['running']) {
            if (microtime(true) > $end || fstat($out)['size'] > 80_000_000) { proc_terminate($p, 9); proc_close($p); return [124, '', 'stopped']; }
            usleep($wait); $wait = min(50000, $wait * 2);
        }
        proc_close($p);
        rewind($out); rewind($err);
        return [$s['exitcode'], stream_get_contents($out), stream_get_contents($err, 20000)];
    }

    private static function pdfToText(string $path, string $password): string
    {
        $cmd = [self::tool('pdftotext'), '-bbox', '-enc', 'UTF-8'];
        if ($password !== '') array_push($cmd, '-upw', $password);
        [$code, $out, $err] = self::run([...$cmd, $path, '-']);
        if (stripos($err, 'password') !== false) throw new StatementError($password === '' ? 'This PDF has a password. Enter it and upload again.' : 'The PDF password is not correct.');
        if ($code === 127 || $code === 9009) throw new StatementError('PDF reading is not set up on this server. Install Poppler and set poppler_dir in config.php, or upload the CSV or Excel version.');
        if ($code === 124) throw new StatementError('This PDF is too large or too complex to read safely.');
        if ($code !== 0) throw new StatementError('This PDF could not be opened. It may be damaged.');
        $out = self::layout($out);
        return trim($out) === '' ? '' : $out; // no text at all means a scan
    }

    /** $tsvs: what Tesseract printed for each page. */
    public static function scan(array $tsvs): array
    {
        [$pages, $sure] = Scan::words($tsvs);
        return self::pdfText(self::arrange($pages), 'scan') + ['scan' => $sure];
    }

    /**
     * Rebuilds the page from word positions with one fixed scale for the whole file. A column then sits at the
     * same place on every page, even when only the first page prints the headings.
     */
    public static function layout(string $bbox): string
    {
        $pages = [];
        foreach (array_slice(explode('<page ', $bbox), 1) as $p) {
            preg_match_all('/<word xMin="([\d.-]+)" yMin="([\d.-]+)" xMax="([\d.-]+)" yMax="([\d.-]+)">(.*?)<\/word>/su', $p, $m, PREG_SET_ORDER);
            $words = [];
            foreach ($m as $w) {
                $t = html_entity_decode($w[5], ENT_QUOTES | ENT_XML1, 'UTF-8');
                if (trim($t) === '') continue;
                $words[] = ['x' => (float)$w[1], 'r' => (float)$w[3], 'y' => ($w[2] + $w[4]) / 2, 'h' => $w[4] - $w[2], 't' => $t];
            }
            $pages[] = $words;
        }
        return self::arrange($pages);
    }

    private static function arrange(array $pages): string
    {
        $widths = [];
        foreach ($pages as $words) foreach ($words as $w) $widths[] = ($w['r'] - $w['x']) / mb_strlen($w['t']);
        if (!$widths) return '';
        sort($widths);
        $scale = max(1.0, $widths[intdiv(count($widths), 2)]);

        $out = [];
        foreach ($pages as $words) {
            usort($words, fn($a, $b) => $a['y'] <=> $b['y']);
            $lines = [];
            foreach ($words as $w) {
                $k = count($lines) - 1;
                if ($k >= 0 && $w['y'] - $lines[$k][0]['y'] < $w['h'] * 0.5) $lines[$k][] = $w; else $lines[] = [$w];
            }
            $text = ''; $lastY = null;
            foreach ($lines as $line) {
                if ($lastY !== null && $line[0]['y'] - $lastY > $line[0]['h'] * 1.7) $text .= "\n";
                $lastY = $line[0]['y'];
                usort($line, fn($a, $b) => $a['x'] <=> $b['x']);
                $s = ''; $end = null;
                foreach ($line as $w) {
                    $near = $end !== null && $w['x'] - $end < $w['h'] * 0.6;
                    $s .= $near ? ' ' : str_repeat(' ', max($s === '' ? 0 : 2, (int)round($w['x'] / $scale) - mb_strlen($s)));
                    $s .= $w['t']; $end = $w['r'];
                }
                $text .= $s . "\n";
            }
            $out[] = $text;
        }
        return implode("\f", $out);
    }

    public static function pdfText(string $text, string $format = 'pdf'): array
    {
        $rows = []; $skipped = []; $head = ''; $opening = $closing = null; $cols = null; $inferred = 0; $prevBal = null; $open = null; $extra = 0; $after = []; $summary = []; $totals = [];
        foreach (explode("\f", $text) as $pageIx => $page) {
            $lines = preg_split('/\R/u', $page);
            for ($lineIx = 0; $lineIx < count($lines); $lineIx++) {
                $line = $lines[$lineIx]; $lineNo = $lineIx + 1;
                $flat = preg_replace('/[^\x20-\x7E]/u', ' ', $line); // one byte per character, so columns line up
                if (trim($flat) === '') { $open = null; continue; }

                if (preg_match('/withdrawal|debit/i', $flat, $w, PREG_OFFSET_CAPTURE) && preg_match('/deposit|credit/i', $flat, $d, PREG_OFFSET_CAPTURE) && !preg_match('/\d\.\d{2}/', $flat)) {
                    $summary = self::summaryHeads($flat);
                    if (!$summary) {
                        $cols = [$w[0][1] + strlen($w[0][0]) / 2, $d[0][1] + strlen($d[0][0]) / 2];
                        // Columns printed between the description and the amounts, last one first.
                        $next = preg_match('/(?:narration|description|particular|remark|details)(.*)/i', $flat, $h) ? $h[1] : '';
                        $after = array_keys(array_filter(['value' => preg_match('/value/i', $next), 'ref' => preg_match('/\bref|chq|cheque/i', $next)]));
                    }
                    $open = null;
                    continue;
                }
                [$amts, $cut] = self::trailingAmounts($flat);
                if ($summary && preg_match_all(self::AMOUNT, $flat, $all) >= 2) {
                    // Counts may stand between the amounts. When an amount is missing, none is used.
                    $sum = count($all[0]) === count($summary) ? array_combine($summary, array_map([Money::class, 'parse'], $all[0])) : [];
                    $opening ??= $sum['opening'] ?? null; $closing ??= $sum['closing'] ?? null;
                    if (isset($sum['debits'], $sum['credits'])) $totals[] = [abs($sum['debits']), abs($sum['credits']), true];
                    $summary = []; $open = null;
                    continue;
                }
                $isRow = preg_match('/^\s*' . self::DATE . '(?=\s|$)/', $flat, $m) || preg_match('/^\s*\d{1,5}\s+' . self::DATE . '(?=\s|$)/', $flat, $m);
                $date = $isRow ? self::date($m[1]) : null;
                $split = !$isRow && count($amts) >= 2 && preg_match('/^\s*(' . self::NO_YEAR . ')(?=\s{2})/', $flat, $m) && preg_match('/^\s*((?:19|20)\d{2})(?:\s+\1)?(?=\s|$)/', $lines[$lineIx + 1] ?? '', $y);
                if ($split) {
                    $date = self::date(preg_replace('/[ ,\/.-]+$/', '', $m[1]) . (preg_match('/[A-Za-z]/', $m[1]) ? ' ' : '/') . $y[1]);
                    if ($date) $lines[$lineIx + 1] = substr_replace($lines[$lineIx + 1], str_repeat(' ', strlen($y[0])), 0, strlen($y[0])); // the rest of that line is description
                }

                if (!$date || (!$rows && count($amts) === 1)) {
                    if (preg_match('/opening balance|brought forward|\bB\/F\b/i', $flat)) { if (!$rows) $opening ??= $amts ? end($amts)[0] : null; $open = null; continue; }
                    if (preg_match('/closing balance|carried forward/i', $flat)) { $closing = $amts ? end($amts)[0] : $closing; $open = null; continue; }
                }
                if (!$date) {
                    if ($rows && in_array(count($amts), [2, 3], true) && preg_match('/\btotals?\b/i', $flat)) { $totals[] = [abs($amts[0][0]), abs($amts[1][0]), (bool)preg_match('/grand/i', $flat)]; $open = null; continue; }
                    if (($format === 'scan' || $cols || $rows) && count($amts) >= 2) { $skipped[] = 'page ' . ($pageIx + 1) . ' line ' . $lineNo; $open = null; continue; } // the date may have been misread
                    if (!$rows) $head .= $line . "\n";
                    // Wrapped description text under a row.
                    if ($open !== null && !$amts && $extra < 3 && !preg_match('/page \d|statement|computer generated|total/i', $flat)) {
                        $rows[$open]['narration'] = clip($rows[$open]['narration'] . ' ' . trim(preg_replace('/\s+/u', ' ', $line)), 500);
                        $extra++;
                    }
                    continue;
                }
                $open = null;
                $n = count($amts);
                if ($n < 2 || $n > 3) { if ($n || $rows) $skipped[] = 'page ' . ($pageIx + 1) . ' line ' . $lineNo; continue; }
                $bal = $amts[$n - 1][0];
                if ($n === 3) [$dr, $cr] = [abs($amts[0][0]), abs($amts[1][0])];
                else {
                    [$amt, $mid] = $amts[0];
                    if ($cols) $isDebit = abs($mid - $cols[0]) < abs($mid - $cols[1]);
                    else { // No column headings: only the direction is taken from the balance, never the amount.
                        $before = $prevBal ?? $opening;
                        if ($before === null) { $skipped[] = 'page ' . ($pageIx + 1) . ' line ' . $lineNo; $prevBal = $bal; continue; }
                        $isDebit = $bal < $before; $inferred++;
                    }
                    [$dr, $cr] = $isDebit ? [abs($amt), 0] : [0, abs($amt)];
                }
                $start = strpos($flat, $m[1]) + strlen($m[1]);
                $desc = trim(mb_substr($line, $start, max(0, $cut - $start)));
                $desc = preg_replace('/^' . ($split ? self::NO_YEAR : self::DATE) . '\s+/', '', $desc);
                $ref = '';
                foreach ($after as $k) if (preg_match($k === 'value' ? '/\s{2,}' . self::DATE . '$/' : '/\s{2,}((?=\S*\d)[A-Za-z0-9\/-]+)$/', $desc, $x)) { $desc = substr($desc, 0, -strlen($x[0])); if ($k === 'ref') $ref = $x[1]; }
                $rows[] = self::row($date, $desc, $dr, $cr, $bal, $pageIx + 1, $lineNo) + ['ref' => $ref];
                $prevBal = $bal; $open = count($rows) - 1; $extra = 0;
            }
        }
        return self::pack($format, $rows, $skipped, $head, $opening, $closing, $inferred, $totals);
    }

    /** The amounts a summary line names, in printed order. Empty when it is not one. A count is not an amount. */
    private static function summaryHeads(string $flat): array
    {
        if (!preg_match('/opening bal/i', $flat)) return [];
        preg_match_all('/opening bal|closing bal|(?:debit|withdrawal|credit|deposit)s?+(?!\s*count)/i', $flat, $m);
        return array_map(fn($h) => match (strtolower($h[0])) { 'o' => 'opening', 'd' => stripos($h, 'deb') === 0 ? 'debits' : 'credits', 'w' => 'debits', default => stripos($h, 'clo') === 0 ? 'closing' : 'credits' }, $m[0]);
    }

    /** Amounts at the end of the line only, so numbers inside a description are ignored. */
    private static function trailingAmounts(string $flat): array
    {
        preg_match_all(self::AMOUNT, $flat, $m, PREG_OFFSET_CAPTURE);
        $out = []; $end = strlen(rtrim($flat));
        foreach (array_reverse($m[0]) as [$t, $pos]) {
            if (trim(substr($flat, $pos + strlen($t), max(0, $end - $pos - strlen($t))), " -\t") !== '') break;
            array_unshift($out, [Money::parse($t), $pos + strlen($t) / 2]);
            $end = $pos;
        }
        return [$out, $end];
    }

    // ---- shared ----

    private static function row(string $date, string $desc, int $dr, int $cr, int $bal, int $page, int $line): array
    {
        $desc = trim(preg_replace('/\s+/u', ' ', $desc));
        return ['date' => $date, 'narration' => clip($desc, 500), 'debit' => $dr, 'credit' => $cr, 'balance' => $bal, 'page' => $page, 'line' => $line];
    }

    private static function pack(string $format, array $rows, array $skipped, string $head, ?int $opening, ?int $closing, int $inferred, array $totals): array
    {
        if (!$rows) throw new StatementError($format === 'scan' ? 'No transactions could be read from this scan or photo. It may be unclear, or its layout is not supported yet. ' . Scan::ADVICE : 'No transactions could be read from this file. Its layout is not supported yet.');
        [$bank, $basis] = self::bank($head, $format === 'scan');
        $acct = preg_match('/(?:a\/?c|account)\s*(?:no|number|num)?\.?\s*[:\-]?\s*_?([\dXx*]{6,20})\b/i', $head, $m) ? 'XXXX' . substr($m[1], -4) : null;
        return compact('format', 'rows', 'skipped', 'opening', 'closing', 'inferred', 'totals', 'bank', 'basis') + ['account' => $acct, 'period' => self::period($head)];
    }

    /** The period printed above the transactions, as [from, to], or null. */
    private static function period(string $head): ?array
    {
        // A scan loses the dash between the two dates.
        $d = '(' . substr(self::DATE, 1, -1) . '|[A-Za-z]{3,9} \d{1,2},? \d{4})'; $flat = preg_replace('/\s+/u', ' ', $head);
        if (!preg_match("/\\b(?:from|period)(?: of| from)? ?:? ?$d ?(?:to|till|-|–)? ?:? ?$d(?!\d)/iu", $flat, $m) && !preg_match("/\\b(?:start|from) date ?:? ?$d.{0,60}?\\b(?:end|to) date ?:? ?$d(?!\d)/iu", $flat, $m)) return null;
        [$from, $to] = [self::date($m[1]), self::date($m[2])];
        return $from && $to && $from <= $to ? [$from, $to] : null;
    }

    private static function bank(string $head, bool $scan): array
    {
        // The fifth character is always zero, and a scan often reads it as O. Later ones change only when the rest are digits.
        if ($scan) $head = preg_replace_callback('/\b([A-Z]{4})[O0]([A-Z0-9]{6})\b/', fn($m) => isset(self::BANKS[$m[1]]) ? $m[1] . '0' . (preg_match('/^[O\d]+$/', $m[2]) ? strtr($m[2], 'O', '0') : $m[2]) : $m[0], $head);
        if (preg_match('/\b([A-Z]{4})0[A-Z0-9]{6}\b/', strtoupper($head), $m) && isset(self::BANKS[$m[1]])) return [self::BANKS[$m[1]], 'IFSC code ' . $m[0]];
        foreach (self::BANKS as $name) if (stripos($head, $name) !== false) return [$name, 'bank name in the heading'];
        return [null, ''];
    }

    private static function labelled(string $text, string $label): ?int
    {
        return preg_match('/' . $label . '\D{0,20}?(-?[\d,]+\.\d{2}(?:\s?(?:cr|dr))?)/i', $text, $m) ? Money::parse($m[1]) : null;
    }

    /** Indian order: day first. */
    public static function date(string $s): ?string
    {
        $s = trim($s);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) [$y, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4}|\d{2})\b/', $s, $m)) [$d, $mo, $y] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/^(\d{1,2})[ -]([A-Za-z]{3})[a-z]*[ ,-]+(\d{4}|\d{2})\b/', $s, $m)) {
            $mo = array_search(strtolower($m[2]), ['', 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);
            [$d, $y] = [(int)$m[1], (int)$m[3]];
        } elseif (preg_match('/^([A-Za-z]{3})[a-z]* (\d{1,2}),? (\d{4})\b/', $s, $m)) return self::date("$m[2] $m[1] $m[3]"); // April 01, 2026
        else return null;
        if ($y < 100) $y += 2000;
        return $mo && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
}
