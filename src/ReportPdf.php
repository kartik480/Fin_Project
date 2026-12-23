<?php
declare(strict_types=1);

/** Draws a saved report as an A4 PDF with the fonts every PDF reader has. It reads the sealed snapshot and nothing else. */
final class ReportPdf
{
    private const LEFT = 48; private const RIGHT = 547; private const TOP = 794; private const BOTTOM = 64;
    // Letter widths of Helvetica and Helvetica Bold for characters 32 to 126, in thousandths of the font size.
    private const WIDTHS = [
        'F1' => '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584',
        'F2' => '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 333 333 584 584 584 611 975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 667 778 722 667 611 722 667 944 667 667 611 333 278 333 584 556 333 556 611 556 611 556 333 611 611 278 278 556 278 889 611 611 611 611 389 556 333 611 556 778 556 556 500 389 280 389 584',
    ];
    private const SCRIPTS = ['Devanagari' => 'Hindi or Marathi', 'Bengali' => 'Bengali', 'Gurmukhi' => 'Punjabi', 'Gujarati' => 'Gujarati', 'Oriya' => 'Odia', 'Tamil' => 'Tamil', 'Telugu' => 'Telugu', 'Kannada' => 'Kannada', 'Malayalam' => 'Malayalam', 'Arabic' => 'Urdu'];

    private array $pages = [''];
    private float $y = self::TOP;
    private bool $marked = false;

    /** $r is a row of the reports table. */
    public static function make(array $r): string
    {
        $d = json_decode($r['snapshot_json'], true); $p = new self;
        $body = function () use ($p, $d, $r) { $p->body($d, $r); };
        $body();
        if ($p->marked) { $p->pages = ['']; $p->y = self::TOP; $body(); } // drawn again, with the note at the top
        return $p->file("Report {$d['reference']}, version {$r['version_no']}", $r['created_at']);
    }

    private function body(array $d, array $r): void
    {
        $this->row([[self::LEFT, 'YEEDI FINTRUST INDIA', 'F2', 9]]);
        $this->row([[self::LEFT, 'Bank statement verification report', 'F2', 17]], 8);
        $this->pages[count($this->pages) - 1] .= sprintf("0.04 0.11 0.21 RG 2 w %d %.2F m %d %.2F l S\n", self::LEFT, $this->y, self::RIGHT, $this->y);
        $this->y -= 10;
        if ($this->marked) $this->row([[self::LEFT, 'Some text in this report is in a script this PDF cannot show. Each place is marked in square brackets. The online report shows it in full.', 'F2', 9]], 6);
        $final = $d['final_status'] ?? null;
        // Reports sealed before the ID existed are drawn as they were.
        if (isset($d['report_id'])) { $this->pair('Report ID', $d['report_id']); $this->pair('Report made', ist(substr($d['report_made_at'], 0, 19))); }
        foreach (['Reference' => "{$d['reference']}, version {$r['version_no']}", 'Final status' => $final ? words($final) . '. ' . Verification::FINAL[$final][0] : 'Not recorded', 'Case status' => words($d['status']), 'Customer reference' => $d['customer_ref'],
            'Checked' => ist(substr($d['created_at'], 0, 19)), 'Bank named' => $d['bank_name'] ?? 'Not recognised', 'Account' => $d['account'] ?? 'Not found', 'First and last transaction' => day($d['period_from']) . ' to ' . day($d['period_to'])] + (!empty($d['printed_period']) ? ['Printed period' => day($d['printed_period']['from']) . ' to ' . day($d['printed_period']['to'])] : []) as $k => $x) $this->pair($k, $x);

        $this->heading('Figures (INR)');
        $cols = ['Opening' => 'opening_balance', 'Credits' => 'total_credits', 'Debits' => 'total_debits', 'Closing' => 'closing_balance']; $i = 0; $head = $line = [];
        foreach ($cols as $k => $x) { $at = self::LEFT + 125 * $i++; $head[] = [$at, $k, 'F2', 9, 120, true]; $line[] = [$at, Money::rupees($d[$x]), 'F1', 10, 120, true]; }
        $this->row($head); $this->row($line);

        if (array_key_exists('monthly_figures', $d)) { // reports sealed before these figures existed stay as they were
            $this->heading('Monthly figures (INR)');
            $m = $d['monthly_figures'];
            if ($m && $m['in_doubt']) $this->row([[self::LEFT, Figures::DOUBT, 'F2', 9.5]]);
            $this->row([[self::LEFT, $m ? Figures::scope($m['full_months']) : Figures::MISSING, 'F1', 9.5]], 6);
            foreach ($m['figures'] ?? [] as $x) { $this->space(30); $this->row([[self::LEFT, $x['name'], 'F2', 9, 125], [self::LEFT + 128, $x['result'], 'F1', 9, 82, true], [self::LEFT + 224, $x['method'], 'F1', 8.5, 275]], 4); }
        }

        $this->heading('Results');
        foreach (array_chunk($d['results'], 2, true) as $pair) {
            $line = []; $at = self::LEFT;
            foreach ($pair as $k => $x) { array_push($line, [$at, words($k), 'F2', 9, 125], [$at + 128, words($x), 'F1', 9, 118]); $at += 250; }
            $this->row($line, 3);
        }

        $this->heading('Findings');
        foreach ($d['findings'] as $f) if (!in_array($f['result'], ['not_checked', 'not_applicable'], true)) {
            $this->space(40);
            $this->row([[self::LEFT, words($f['result']) . ': ' . $f['title'] . ($f['page_no'] ? " (page {$f['page_no']})" : ''), 'F2', 9.5]], 0);
            if (isset($f['evidence_id'], $f['reason_code'])) $this->row([[self::LEFT, "{$f['evidence_id']}  {$f['reason_code']}" . (isset($d['report_id']) ? '  ' . ($f['severity'] !== 'none' ? "{$f['severity']} severity, " : '') . "{$f['confidence']} confidence" : ''), 'F3', 8]], 0);
            $this->row([[self::LEFT, "{$f['evidence']} {$f['explanation']}", 'F1', 9]], 7);
        }
        if ($d['review']) {
            $this->heading('Review');
            $this->row([[self::LEFT, words($d['review']['decision']) . " by {$d['review']['reviewer']}, " . ist(substr($d['review']['at'], 0, 19)) . ". {$d['review']['note']}", 'F1', 9.5]]);
        }
        $this->heading('Limits of this report');
        if (isset($d['report_id'])) $this->row([[self::LEFT, Verification::CONFIDENCE, 'F1', 9.5]]);
        $this->row([[self::LEFT, 'These checks cover the document only. The issuing bank did not confirm it. Passing results do not prove that the statement is genuine, and warnings do not prove fraud.', 'F1', 9.5]]);
        $this->heading('Check this report');
        $this->pair('Where', 'Open "Check a report" on the website');
        if (isset($d['report_id'])) $this->pair('Report ID', $d['report_id'], 'F3');
        $this->pair('Check code', Verification::code($r['seal']), 'F3');
        $this->pair('Document SHA-256', $d['document_sha256'], 'F3');
    }

    private function heading(string $t): void { $this->space(60); $this->y -= 8; $this->row([[self::LEFT, $t, 'F2', 12]], 5); }
    private function pair(string $k, string $x, string $font = 'F1'): void { $this->row([[self::LEFT, $k, 'F1', 9.5, 110], [self::LEFT + 115, $x, $font, 9.5]], 2); }
    private function space(float $need): void { if ($this->y - $need < self::BOTTOM) { $this->pages[] = ''; $this->y = self::TOP; } }

    /** Draws cells side by side: [left, text, font, size, width, right aligned]. Long text wraps, and carries on to a new page if it must. */
    private function row(array $cells, float $gap = 4): void
    {
        $lines = []; $step = 0;
        foreach ($cells as $i => $c) { $lines[$i] = self::wrap($this->plain($c[1]), $c[2], $c[3], $c[4] ?? self::RIGHT - $c[0]); $step = max($step, $c[3] * 1.35); }
        for ($n = 0; $n < max(array_map('count', $lines)); $n++) {
            $this->space($step);
            $this->y -= $step;
            foreach ($cells as $i => $c) if (($t = $lines[$i][$n] ?? '') !== '') $this->put($c[0] + (empty($c[5]) ? 0 : $c[4] - self::width($t, $c[2], $c[3])), $this->y + $c[3] * 0.3, $t, $c[2], $c[3]);
        }
        $this->y -= $gap;
    }

    private function put(float $x, float $y, string $t, string $font, float $size): void
    {
        $this->pages[count($this->pages) - 1] .= sprintf("BT /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $font, $size, $x, $y, addcslashes($t, '()\\'));
    }

    /** Text the built-in fonts can draw, in Windows-1252. Anything else becomes a marker that says what was there. */
    private function plain(string $t): string
    {
        $t = strtr($t, ['₹' => 'Rs. ', '−' => '-', "\u{a0}" => ' ']);
        $t = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1f\x7f]/', ' ', mb_scrub($t, 'UTF-8'))));
        $can = fn(string $c) => mb_convert_encoding((string)mb_convert_encoding($c, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252') === $c;
        $out = ''; $lost = '';
        $flush = function () use (&$out, &$lost) {
            if ($lost === '') return;
            $gap = strlen($lost) - strlen(rtrim($lost)); $lost = rtrim($lost); $name = 'Other';
            foreach (self::SCRIPTS as $s => $label) if (preg_match("/\\p{{$s}}/u", $lost)) { $name = $label; break; }
            $n = preg_match_all('/\X/u', $lost);
            $out .= "[$name text, $n character" . ($n === 1 ? '' : 's') . ': see the online report]' . ($gap ? ' ' : ''); $lost = ''; $this->marked = true;
        };
        foreach (mb_str_split($t) as $c) {
            if (!$can($c)) $lost .= $c;
            elseif ($c === ' ' && $lost !== '') $lost .= $c; // words of one phrase share a marker
            else { $flush(); $out .= $c; }
        }
        $flush();
        return mb_convert_encoding($out, 'Windows-1252', 'UTF-8');
    }

    private static function width(string $t, string $font, float $size): float
    {
        static $w = [];
        if ($font === 'F3') return strlen($t) * 0.6 * $size;
        $w[$font] ??= explode(' ', self::WIDTHS[$font]);
        $sum = 0;
        foreach (unpack('C*', $t) as $c) $sum += (int)($w[$font][$c - 32] ?? 667); // accented letters: wide enough for nearly all
        return $sum * $size / 1000;
    }

    private static function wrap(string $t, string $font, float $size, float $room): array
    {
        $lines = []; $line = '';
        foreach (explode(' ', $t) as $word) {
            if ($line !== '' && self::width("$line $word", $font, $size) <= $room) { $line .= " $word"; continue; }
            if ($line !== '') $lines[] = $line;
            for ($line = ''; self::width($word, $font, $size) > $room; $word = substr($word, $n)) { // one word longer than the line
                for ($n = 1; self::width(substr($word, 0, $n + 1), $font, $size) <= $room; $n++);
                $lines[] = substr($word, 0, $n);
            }
            $line = $word;
        }
        $lines[] = $line;
        return $lines;
    }

    private function file(string $title, string $made): string
    {
        $n = count($this->pages); $kids = '';
        $o = [1 => '<</Type/Catalog/Pages 2 0 R/Lang(en-IN)/ViewerPreferences<</DisplayDocTitle true>>>>', 2 => '', 3 => '', 4 => '', 5 => '', 6 => ''];
        foreach (['Helvetica', 'Helvetica-Bold', 'Courier'] as $i => $f) $o[3 + $i] = "<</Type/Font/Subtype/Type1/BaseFont/$f/Encoding/WinAnsiEncoding>>";
        $o[6] = '<</Title(' . addcslashes($title, '()\\') . ')/Producer(YEEDI FINTRUST INDIA)/CreationDate(D:' . preg_replace('/\D/', '', substr($made, 0, 19)) . 'Z)>>'; // the saved time, so one version always gives the same file
        foreach ($this->pages as $i => $c) {
            $foot = 'Page ' . ($i + 1) . " of $n";
            $c .= sprintf("BT /F1 8 Tf %d 36 Td (%s) Tj ET BT /F1 8 Tf %.2F 36 Td (%s) Tj ET\n", self::LEFT, addcslashes($title, '()\\'), self::RIGHT - self::width($foot, 'F1', 8), $foot);
            $k = 7 + 2 * $i; $kids .= "$k 0 R ";
            $o[$k] = '<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Resources<</Font<</F1 3 0 R/F2 4 0 R/F3 5 0 R>>>>/Contents ' . ($k + 1) . ' 0 R>>';
            $o[$k + 1] = '<</Length ' . strlen($c) . ">>stream\n{$c}endstream";
        }
        $o[2] = "<</Type/Pages/Count $n/Kids[" . trim($kids) . ']>>';
        $b = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $x = '';
        foreach ($o as $k => $t) { $x .= sprintf("%010d 00000 n \n", strlen($b)); $b .= "$k 0 obj\n$t\nendobj\n"; }
        $size = count($o) + 1;
        return "{$b}xref\n0 $size\n0000000000 65535 f \n{$x}trailer<</Size $size/Root 1 0 R/Info 6 0 R>>\nstartxref\n" . strlen($b) . "\n%%EOF\n";
    }
}
