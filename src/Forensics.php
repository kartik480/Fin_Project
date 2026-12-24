<?php
declare(strict_types=1);

/**
 * PDF structure checks. These are signals to look closer. None of them proves fraud.
 * A finding is [code => reason code, dimension, result, severity, confidence, title, evidence, explanation, page, boxes]; a box is [x, y, width, height] in points.
 */
final class Forensics
{
    private const EDITORS = '/photoshop|illustrator|gimp|canva|sejda|smallpdf|ilovepdf|pdfescape|pdf-?xchange|foxit.*(editor|phantom)|nitro|inkscape|coreldraw|libreoffice|microsoft.*word|pdffiller|soda ?pdf|wondershare/i';

    public static function pdf(string $path, string $password): array
    {
        $b = file_get_contents($path); $f = [];

        // A web-optimised PDF normally carries one extra end marker.
        $saves = substr_count($b, '%%EOF') - (str_contains(substr($b, 0, 2048), '/Linearized') ? 1 : 0);
        $sigs = []; $signed = [];
        if (preg_match_all('/\/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/', $b, $m, PREG_SET_ORDER)) foreach ($m as $x) {
            $sigs[] = (int)$x[3] + (int)$x[4];
            $signed[] = self::signature($b, (int)$x[1], (int)$x[2], (int)$x[3], (int)$x[4]);
        }

        if ($saves > 1 && !$sigs) $f[] = ['code' => 'SAVED_AGAIN', 'document_integrity', 'warning', 'medium', 'medium', 'File was saved again after it was created', "$saves save markers in the file; one is normal for a bank download.", 'Content was added after the first save. Form filling and some mail systems also do this.'];

        $info = self::info($path, $password);
        $made = trim(($info['Creator'] ?? '') . ' / ' . ($info['Producer'] ?? ''), ' /');
        if (preg_match(self::EDITORS, $made)) $f[] = ['code' => 'EDITING_SOFTWARE', 'document_integrity', 'warning', 'medium', 'medium', 'Made or saved with editing software', 'Software named in the file: ' . $made, 'Bank systems rarely use this software. The customer may only have converted or merged the file.'];
        $c = strtotime($info['CreationDate'] ?? '') ?: 0; $d = strtotime($info['ModDate'] ?? '') ?: 0;
        if ($c && $d - $c > 60) $f[] = ['code' => 'MODIFIED_LATER', 'document_integrity', 'warning', 'low', 'low', 'Modified after creation', "Created {$info['CreationDate']}; modified {$info['ModDate']}.", 'The file records a later change. Saving a copy can cause this.'];

        if (($info['JavaScript'] ?? '') === 'yes' || preg_match('~/S\s*/JavaScript\b~', $b)) $f[] = ['code' => 'SCRIPT_FOUND', 'document_integrity', 'warning', 'medium', 'high', 'File contains a script', 'The file holds JavaScript. It was not run.', 'A bank statement has no need for a script. Do not open the original in a PDF reader until this is explained.'];
        [$code, $out] = Statement::run([Statement::tool('pdfdetach'), '-list', ...($password !== '' ? ['-upw', $password] : []), $path]);
        if ($code === 0 && (int)$out > 0) $f[] = ['code' => 'ATTACHMENT_FOUND', 'document_integrity', 'warning', 'medium', 'high', 'File has other files attached', (int)$out . ' attached file(s). They were not opened.', 'Bank statements rarely carry attachments. Ask where the file came from.'];
        if (count($info['sizes'] ?? []) > 1) $f[] = ['code' => 'PAGE_SIZE_MIXED', 'document_integrity', 'warning', 'low', 'medium', 'Pages have different sizes', 'Sizes in points: ' . implode(', ', array_slice($info['sizes'], 0, 5)) . '.', 'A page may come from another document. Some banks also add a page of terms in another size.'];
        array_push($f, ...self::text($path, $password));

        if (!$info && !$f) $f[] = ['code' => 'DETAILS_UNREAD', 'document_integrity', 'inconclusive', 'low', 'low', 'File details could not be read', 'No creation details were available.', 'The software and dates behind this file are unknown.'];
        elseif (!$f) $f[] = ['code' => 'NO_EDITING_SIGNS', 'document_integrity', 'passed', 'none', 'low', 'No editing signs found in the file structure', 'Checked saves, software, dates, page sizes, scripts, attachments, hidden and overlapping text, and amount fonts. ' . ($made !== '' ? "Software named in the file: $made" : 'No software named in the file.'), 'This does not show that the bank issued it. A careful edit can leave no trace here.'];

        if (!$sigs) $f[] = ['code' => 'NOT_SIGNED', 'digital_signature', 'not_applicable', 'none', 'high', 'No digital signature', 'No signature block in the file.', 'Many genuine statements are unsigned. This is not a fault.'];
        else {
            array_push($f, ...$signed);
            if (strlen(rtrim($b)) - max($sigs) > 2) $f[] = ['code' => 'ADDED_AFTER_SIGNING', 'digital_signature', 'warning', 'high', 'high', 'File changed after it was signed', (strlen($b) - max($sigs)) . ' bytes sit outside the signed part.', 'Something was added after signing. Some signing tools add certificate data this way. Compare it with a fresh copy from the bank.'];
        }
        return $f;
    }

    private static function info(string $path, string $password): array
    {
        $cmd = [Statement::tool('pdfinfo'), '-isodates', '-l', '-1'];
        if ($password !== '') array_push($cmd, '-upw', $password);
        [$code, $out] = Statement::run([...$cmd, $path]);
        if ($code !== 0) return [];
        $r = [];
        foreach (preg_split('/\R/', $out) as $l) if (preg_match('/^(\w+):\s+(.*\S)/', $l, $m)) $r[$m[1]] = clip($m[2], 150);
        if (preg_match_all('/^Page\s+\d+ size:\s+([\d.]+) x ([\d.]+)/m', $out, $m, PREG_SET_ORDER)) {
            $sizes = [];
            foreach ($m as [, $w, $h]) $sizes[] = min(round((float)$w), round((float)$h)) . ' x ' . max(round((float)$w), round((float)$h));
            $r['sizes'] = array_values(array_unique($sizes));
        }
        return $r;
    }

    /** Checks one signature against the bytes it covers. The certificate's issuer is read, never trusted. */
    private static function signature(string $b, int $start, int $len, int $next, int $tail): array
    {
        $unread = fn(string $why) => ['code' => 'SIGNATURE_UNREAD', 'digital_signature', 'inconclusive', 'none', 'high', 'Signature present, not validated', $why, 'Check the signature in a PDF reader.'];
        $gap = substr($b, $len, max(0, $next - $len));
        if ($start !== 0 || !preg_match('/^<([0-9A-Fa-f\s]+)>$/', $gap, $m)) return $unread('The signature block could not be read.');
        // Older types sign a digest instead of the file, so the check below would wrongly fail them.
        $from = (int)strrpos(substr($b, 0, $len), ' obj');
        $dict = substr($b, $from, $len - $from) . strstr(substr($b, $next, 4096) . 'endobj', 'endobj', true);
        if (!preg_match('/\/(adbe\.pkcs7\.detached|ETSI\.CAdES\.detached)\b/', $dict)) return $unread('This signature type is not supported yet.');
        $hex = preg_replace('/\s/', '', $m[1]);
        $tmp = array_map(fn() => tempnam(sys_get_temp_dir(), 'ft'), range(0, 2));
        try {
            file_put_contents($tmp[0], substr($b, 0, $len) . substr($b, $next, $tail));
            file_put_contents($tmp[1], hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex));
            while (openssl_error_string());
            $valid = @openssl_cms_verify($tmp[0], OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY, $tmp[2], [], null, null, null, $tmp[1], OPENSSL_ENCODING_DER);
            $err = ''; while ($x = openssl_error_string()) $err .= $x;
            $c = $valid ? openssl_x509_parse((string)file_get_contents($tmp[2])) : false;
        } finally { array_map('unlink', $tmp); }
        // The signature is checked before the digest, so this error means a sound signature over different content.
        // 1.2.840.113549.1.9.4 is the signed digest; without it the two cases cannot be told apart.
        $changed = str_contains($err, 'content verify error') && str_contains(strtolower($hex), '2a864886f70d010904');
        if (!$valid && !$changed && preg_match('/verification failure|content verify error/', $err)) return ['code' => 'SIGNATURE_INVALID', 'digital_signature', 'failed', 'high', 'high', 'Signature is not valid', 'The signature does not fit its own certificate or the file.', 'The signature may be damaged, copied from another file or made up. Ask the bank for a fresh copy.'];
        if (!$valid) return $changed
            ? ['code' => 'SIGNED_CONTENT_CHANGED', 'digital_signature', 'failed', 'critical', 'high', 'Signature does not match the file', 'The signed part of the file is not what was signed.', 'The content was changed after signing. Ask the bank for a fresh copy.']
            : $unread('The signature could not be decoded.');
        // shortcut: no trusted issuer list or revocation check, add the Indian CCA root certificates before calling a signature valid
        $name = fn(array $n) => implode(', ', array_map(fn($v) => is_array($v) ? implode(' ', $v) : $v, array_filter([$n['CN'] ?? '', $n['O'] ?? '']))) ?: 'no name';
        $who = $c ? 'Signer named: ' . $name($c['subject']) . '. Issuer named: ' . $name($c['issuer']) . '. Certificate dates: ' . gmdate('d M Y', $c['validFrom_time_t']) . ' to ' . gmdate('d M Y', $c['validTo_time_t']) . '.' : 'The certificate could not be read.';
        return ['code' => 'SIGNER_NOT_CONFIRMED', 'digital_signature', 'inconclusive', 'none', 'high', 'Signature matches the file, signer not confirmed', $who, 'The signed part is unchanged. Anyone can make a certificate with any name, and the issuer and revocation status are not checked yet.'];
    }

    /** Every piece of text with its place, by page, and the page sizes. Null when the file cannot be read. */
    private static function read(string $path, string $password, bool $hidden): ?array
    {
        [$code, $out] = Statement::run([Statement::tool('pdftohtml'), '-xml', '-stdout', '-i', '-zoom', '1', ...($hidden ? ['-hidden'] : []), ...($password !== '' ? ['-upw', $password] : []), $path]);
        if ($code !== 0) return null;
        $page = 0; $fonts = []; $r = []; $size = [];
        preg_match_all('/<page number="(\d+)"[^>]*height="(\d+)" width="(\d+)"|<fontspec id="(\d+)" size="(-?\d+)" family="([^"]*)"|<text top="(-?\d+)" left="(-?\d+)" width="(-?\d+)" height="(-?\d+)" font="(\d+)">(.*?)<\/text>/s', $out, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            if ($x[1] !== '') { $page = (int)$x[1]; $size[$page] = [(int)$x[3], (int)$x[2]]; }
            elseif ($x[4] !== '') $fonts[$x[4]] = preg_replace('/^[A-Z]{6}\+/', '', $x[6]) . ' ' . $x[5];
            elseif (($t = trim(html_entity_decode(strip_tags($x[12]), ENT_QUOTES, 'UTF-8'))) !== '') $r[$page][] = ['y' => (int)$x[7], 'x' => (int)$x[8], 'w' => (int)$x[9], 'h' => (int)$x[10], 'font' => $fonts[$x[11]] ?? '', 't' => $t];
        }
        return ['texts' => $r, 'size' => $size];
    }

    /** Keeps a quoted figure and hides words, because they can be a transaction description. */
    public static function quote(string $q): string { return preg_match('/^"[\dX\s.,()₹-]+(?:[CcDd][Rr])?"$/uD', $q) ? $q : '[text]'; }

    /** The smallest box around some pieces of text. */
    private static function box(array ...$t): array
    {
        $x = min(array_column($t, 'x')); $y = min(array_column($t, 'y'));
        return [$x, $y, max(array_map(fn($a) => $a['x'] + $a['w'], $t)) - $x, max(array_map(fn($a) => $a['y'] + $a['h'], $t)) - $y];
    }

    /**
     * Places saved findings on their pages: page => [w, h, boxes => [[finding key, box, label offset]]].
     * The checks run again on the stored file, and only a finding that was saved is drawn. Null when the file cannot be read.
     */
    public static function evidence(string $path, array $findings, array $txns): ?array
    {
        $doc = self::read($path, '', true);
        if (!$doc) return null;
        $again = self::pdf($path, ''); $r = [];
        foreach ($findings as $n => $f) {
            $page = (int)$f['page_no']; $boxes = [];
            if (!isset($doc['size'][$page])) continue;
            foreach ($again as $a) if ($a[4] === $f['title'] && clip($a[5], 500) === Verification::withoutQuotes((string)($f['reason_code'] ?? ''), $f['evidence']) && ($a[7] ?? 0) === $page) $boxes = $a[8] ?? [];
            if (preg_match('/^Balance does not follow at transaction (\d+)$/', $f['title'], $m) || preg_match('/First: transaction (\d+) here|^Transactions \d+ and (\d+) have/', $f['evidence'], $m))
                $boxes = self::row($doc['texts'][$page] ?? [], $txns[(int)end($m) - 1] ?? null);
            if (!$boxes) continue;
            $r[$page] ??= ['w' => $doc['size'][$page][0], 'h' => $doc['size'][$page][1], 'boxes' => []];
            foreach ($boxes as $i => $b) {
                $beside = $i ? null : count(array_filter($r[$page]['boxes'], fn($o) => abs($o[1][1] - $b[1]) < 12 && $o[2] !== null));
                $r[$page]['boxes'][] = [$n, $b, $beside]; // the number is written once per finding, next to any other on that line
            }
        }
        ksort($r);
        return $r;
    }

    /** The printed line of one transaction, or nothing unless exactly one line has its date and balance. */
    private static function row(array $texts, ?array $t): array
    {
        $found = [];
        if ($t) foreach ($texts as $d) if (preg_match('/\d{1,2}[-\/. ](\d{1,2}|[A-Za-z]{3,9})[-\/. ,]+\d{2,4}/', $d['t'], $m)) {
            if (Statement::date($m[0]) !== $t['txn_date']) continue;
            $line = array_values(array_filter($texts, fn($x) => abs($x['y'] - $d['y']) <= 3));
            preg_match_all('/[\d,]+\.\d{1,2}/', implode(' | ', array_column($line, 't')), $a);
            foreach ($a[0] as $x) if (Money::show(Money::parse($x)) === ltrim(Money::rupees($t['balance']), '−')) { $b = self::box(...$line); $found[implode(',', $b)] = $b; }
        }
        return count($found) === 1 ? array_values($found) : [];
    }

    /** One page as a PNG. The longest side is fixed, so a huge page cannot use up the server. */
    public static function image(string $path, int $page): ?string
    {
        [$code, $out] = Statement::run([Statement::tool('pdftocairo'), '-png', '-singlefile', '-scale-to', '1600', '-f', (string)$page, '-l', (string)$page, $path, '-']);
        return $code === 0 && str_starts_with($out, "\x89PNG") ? $out : null;
    }

    /** Looks at where each piece of text sits, and in what font. */
    private static function text(string $path, string $password): array
    {
        $all = self::read($path, $password, true)['texts'] ?? null; $seen = self::read($path, $password, false)['texts'] ?? null;
        if ($all === null || $seen === null) return [['code' => 'TEXT_UNREAD', 'document_integrity', 'inconclusive', 'low', 'high', 'Text layers could not be checked', 'The text positions could not be read.', 'Hidden or overlapping text would not be noticed.']];
        $f = []; $over = []; $amounts = [];
        // Long numbers are masked, because an account number may be the text found.
        $show = fn(array $t) => '"' . clip(preg_replace('/\d(?=[\d ]*\d{4})/', 'X', $t['t']), 40) . '"';
        foreach ($all as $p => $texts) {
            if (count($texts) > count($seen[$p] ?? [])) $f[] = ['code' => 'HIDDEN_TEXT', 'document_integrity', 'warning', 'medium', 'medium', 'Page has text that cannot be seen', count($texts) - count($seen[$p] ?? []) . ' piece(s) of invisible text.', 'A scan with a text layer also has this. Compare the figures read with the page you see.', $p, array_map(fn($t) => self::box($t), array_slice(array_values(array_filter($texts, fn($t) => !in_array($t, $seen[$p] ?? []))), 0, 50))];
            usort($texts, fn($a, $b) => $a['y'] <=> $b['y']);
            foreach ($texts as $i => $a) for ($j = $i + 1; isset($texts[$j]) && $texts[$j]['y'] < $a['y'] + $a['h']; $j++) {
                $b = $texts[$j];
                $w = min($a['x'] + $a['w'], $b['x'] + $b['w']) - max($a['x'], $b['x']);
                $h = min($a['y'] + $a['h'], $b['y'] + $b['h']) - $b['y'];
                // The same text printed twice is a common way to make bold.
                if ($a['t'] !== $b['t'] && 2 * $w > min($a['w'], $b['w']) && 2 * $h > max($a['h'], $b['h'])) $over[] = [$p, $a, $b];
            }
            foreach ($texts as $d) if (preg_match('/^\d{1,2}[-\/. ](\d{1,2}|[A-Za-z]{3})[-\/. ]\d{2,4}/', $d['t']))
                foreach ($texts as $t) if (abs($t['y'] - $d['y']) <= 2 && preg_match('/^-?[\d,]+\.\d{2}( ?(cr|dr))?$/i', $t['t'])) $amounts["$p/{$t['x']}/{$t['y']}"] = [$p, $t];
        }
        array_push($f, ...self::pages($seen), ...self::covered($path, $password, $seen, self::read($path, $password, false)['size'] ?? []));
        foreach (array_slice($over, 0, 10) as [$p, $a, $b]) $f[] = ['code' => 'TEXT_OVERLAP', 'document_integrity', 'warning', 'high', 'medium', 'Text sits on top of other text', self::quote($show($a)) . ' and ' . self::quote($show($b)) . " share one place, {$a['x']} points from the left and {$a['y']} from the top.", 'A figure or name may have been covered with another. A form filled over a template can also do this.', $p, [self::box($a, $b)]];
        if (count($over) > 10) $f[] = ['code' => 'TEXT_OVERLAP_MORE', 'document_integrity', 'warning', 'high', 'medium', 'More overlapping text', count($over) . ' places in total; the first 10 are listed.', 'Many overlaps can come from the way the file was printed.'];
        $use = array_count_values(array_map(fn($x) => $x[1]['font'], $amounts));
        $odd = [];
        if (count($amounts) >= 20) foreach ($use as $font => $n) if ($n <= max(3, count($amounts) / 5)) foreach ($amounts as [$p, $t]) if ($t['font'] === $font) {
            // A bank may print a whole column in another font. Above 3 amounts, only one that differs from its own column counts.
            $mates = array_filter($amounts, fn($x) => min(abs($x[1]['x'] - $t['x']), abs($x[1]['x'] + $x[1]['w'] - $t['x'] - $t['w'])) <= 3);
            $same = count(array_filter($mates, fn($x) => $x[1]['font'] === $font));
            if ($n <= 3 || 2 * $same < count($mates)) $odd[] = [$p, $t, $font];
        }
        if (count($odd) > 10) $f[] = ['code' => 'AMOUNT_FONT_MORE', 'document_integrity', 'warning', 'medium', 'medium', 'More amounts in a different font', count($odd) . ' in total; the first 10 are listed.', 'Some banks print credits or reversals in another style. Compare with a fresh copy from the bank.'];
        foreach (array_slice($odd, 0, 10) as [$p, $t, $font]) $f[] = ['code' => 'AMOUNT_FONT', 'document_integrity', 'warning', 'medium', 'medium', 'Amount in a different font', $show($t) . " uses $font; " . array_search(max($use), $use, true) . ' is used for most of the ' . count($amounts) . " amounts. It is {$t['x']} points from the left and {$t['y']} from the top.", 'An edited figure often has a different font or size. Compare it with a fresh copy from the bank.', $p, [self::box($t)]];
        return $f;
    }

    /** Uses the printed "Page 3 of 21" to notice pages that are missing or out of order. */
    private static function pages(array $seen): array
    {
        $said = []; $of = [];
        foreach ($seen as $p => $texts) if (preg_match('/\bpage\s*(?:no\.?)?\s*:?\s*(\d{1,4})\s*(?:of|\/)\s*(\d{1,4})\b/i', implode(' ', array_column($texts, 't')), $m)) { $said[$p] = (int)$m[1]; $of[] = (int)$m[2]; }
        if (!$said) return [];
        $list = 'Printed page numbers: ' . clip(implode(', ', $said), 200) . ' of ' . max($of) . '. Pages in the file: ' . max(array_keys($seen)) . '.';
        $prev = null; $jump = false;
        foreach ($said as $p => $n) { if ($prev && $n - $prev[1] !== $p - $prev[0]) $jump = true; $prev = [$p, $n]; }
        if (count(array_unique($said)) < max($of) && count($said) === count($seen)) return [['code' => 'PAGES_MISSING', 'document_integrity', 'warning', 'high', 'high', 'Pages are missing', $list, 'The statement says it has more pages than the file holds. Ask for the complete file.']];
        return $jump ? [['code' => 'PAGES_OUT_OF_ORDER', 'document_integrity', 'warning', 'medium', 'medium', 'Page numbers are out of order', $list, 'Pages may have been moved or replaced. Two statements joined into one file also look like this.']] : [];
    }

    /** Draws each page and finds dates and amounts that are in the file but cannot be seen, or have a picture on top. */
    private static function covered(string $path, string $password, array $seen, array $size): array
    {
        $unread = [['code' => 'PAGES_UNREAD', 'document_integrity', 'inconclusive', 'low', 'high', 'Pages could not be compared with their text', 'The pages could not be drawn, or the file has more than 200 pages.', 'Text covered by a box or a picture would not be noticed.']];
        $pw = $password !== '' ? ['-upw', $password] : [];
        if (!$size || max(array_keys($size)) > 200 || max(array_merge(...array_values($size))) > 3000) return $unread;
        $figures = []; $f = []; $done = [];
        foreach ($seen as $p => $texts) foreach ($texts as $t) if (preg_match('/^\W{0,2}(\d{1,2}[-\/. ](\d{1,2}|[A-Za-z]{3,9})[-\/. ]\d{2,4}|[\d,]+\.\d{1,2})\b/', $t['t']) && $t['w'] > 3 && $t['h'] > 3) $figures[$p][] = $t;
        if (!$figures) return [];
        // Files, not standard output, so Windows cannot change the bytes.
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ft' . bin2hex(random_bytes(8));
        if (!mkdir($dir, 0700)) return $unread;
        $empty = function () use ($dir) { foreach (array_diff(scandir($dir), ['.', '..']) as $x) unlink("$dir/$x"); };
        try {
            for ($first = 1, $last = max(array_keys($figures)); $first <= $last; $first += 25) {
                [$code] = Statement::run([Statement::tool('pdftoppm'), '-r', '72', '-gray', ...$pw, '-f', (string)$first, '-l', (string)min($last, $first + 24), realpath($path), "$dir/g"], 60);
                if ($code !== 0) return $unread;
                foreach (array_diff(scandir($dir), ['.', '..']) as $x) if (preg_match('/^g-(\d+)\.pgm$/', $x, $m) && isset($figures[$p = (int)$m[1]])) {
                    $img = file_get_contents("$dir/$x"); $gone = [];
                    if (!preg_match('/^P5\s+(\d+)\s+(\d+)\s+255\s/', $img, $m)) return $unread;
                    [$w, $h, $at] = [(int)$m[1], (int)$m[2], strlen($m[0])];
                    if (abs($w - $size[$p][0]) > 2 || abs($h - $size[$p][1]) > 2) return $unread; // the page and its text use different corners
                    foreach ($figures[$p] as $t) {
                        $dark = 255; $light = 0; $l = max(0, $t['x']); $n = min($t['w'], $w - $l);
                        for ($y = max(0, $t['y']); $n > 0 && $y < min($h, $t['y'] + $t['h']); $y++) foreach (count_chars(substr($img, $at + $y * $w + $l, $n), 1) as $v => $_) { $dark = min($dark, $v); $light = max($light, $v); }
                        if ($light - $dark < 20) $gone[] = $t;
                    }
                    if ($gone) $f[] = ['code' => 'TEXT_COVERED', 'document_integrity', 'warning', 'high', 'high', 'Page has figures that cannot be seen', count($gone) . ' date(s) or amount(s) are in the file but not visible on the page.', 'They may be covered with a box or printed in the background colour. The results use the hidden figures, so they differ from what a person sees.', $p, array_map(fn($t) => self::box($t), array_slice($gone, 0, 50))];
                    $done[$p] = true;
                }
                $empty();
            }
            if (count($done) < count($figures)) return $unread;
            [$code] = Statement::run([Statement::tool('pdftohtml'), '-xml', '-zoom', '1', '-q', ...$pw, realpath($path), "$dir/p"], 60);
            $xml = is_file("$dir/p.xml") ? file_get_contents("$dir/p.xml") : '';
        } finally { $empty(); rmdir($dir); }
        if ($code !== 0 || $xml === '') return [...$f, ...$unread];
        $p = 0;
        preg_match_all('/<page number="(\d+)"|<image top="(-?\d+)" left="(-?\d+)" width="(-?\d+)" height="(-?\d+)"/', $xml, $m, PREG_SET_ORDER);
        $hit = $behind = [];
        foreach ($m as $x) {
            if ($x[1] !== '') { $p = (int)$x[1]; continue; }
            [$y, $l, $w, $h] = [(int)$x[2], (int)$x[3], (int)$x[4], (int)$x[5]];
            $big = $w * $h > 0.25 * $size[$p][0] * $size[$p][1]; // a background, or a picture of another page
            foreach ($figures[$p] ?? [] as $t) if ($t['x'] + $t['w'] / 2 > $l && $t['x'] + $t['w'] / 2 < $l + $w && $t['y'] + $t['h'] / 2 > $y && $t['y'] + $t['h'] / 2 < $y + $h) { if ($big) $behind[$p][] = $t; else $hit[$p][] = $t; }
        }
        foreach ($hit as $p => $list) $f[] = ['code' => 'IMAGE_OVER_TEXT', 'document_integrity', 'warning', 'high', 'medium', 'A picture shares its place with a figure', count($list) . ' date(s) or amount(s) have a picture in the same place.', 'A figure may have been covered with a picture of another figure. A stamp or logo can also do this. The results use the figure in the file, not the picture.', $p, array_map(fn($t) => self::box($t), array_slice($list, 0, 50))];
        return $behind ? [...$f, ...self::pictured($path, $password, $behind, $size)] : $f;
    }

    /** Reads the drawn pages with Tesseract, because a large picture may show other figures than the text behind it. */
    private static function pictured(string $path, string $password, array $behind, array $size): array
    {
        $unread = fn(string $why) => [['code' => 'PAGES_UNREAD', 'document_integrity', 'inconclusive', 'low', 'high', 'Figures behind a picture could not all be compared', $why, 'A picture can show other figures than the text behind it. Compare the transactions with the page you see.']];
        try { [$pages] = Scan::words(Scan::read($path, 'pdf', $password)); } catch (StatementError $e) { return $unread('The pages with a large picture could not be read.'); }
        $value = function (string $s): array { // amounts and dates as plain digits
            preg_match_all('/(?<![\d.,])[\d,]+\.\d{1,2}(?![\d.])|\d{1,2}[-\/. ](?:\d{1,2}|[A-Za-z]{3,9})[-\/. ]\d{2,4}/', $s, $m);
            return array_map(fn($x) => strtolower(preg_replace('/[^\da-z.]/i', '', preg_match('/^[\d,]+\.\d{1,2}$/', $x) ? $x : strtr($x, '.', '/'))), $m[0]);
        };
        $f = []; $lost = 0; $all = 0;
        foreach ($behind as $p => $list) {
            $k = 2339 / max($size[$p]); $wrong = []; // Scan draws the longest side this long
            foreach ($list as $t) {
                $want = $value($t['t'])[0] ?? null; if ($want === null) continue;
                $all++;
                $near = array_filter($pages[$p - 1] ?? [], fn($w) => $w['r'] > $t['x'] * $k && $w['x'] < ($t['x'] + $t['w']) * $k && abs($w['y'] - ($t['y'] + $t['h'] / 2) * $k) < $t['h'] * $k * 0.6);
                usort($near, fn($a, $b) => $a['x'] <=> $b['x']);
                $see = $value(implode(' ', array_column($near, 't')));
                if (!$see) $lost++; elseif (!in_array($want, $see, true)) $wrong[] = [$t, $see[0]];
            }
            if ($wrong) $f[] = ['code' => 'PICTURE_DIFFERS', 'document_integrity', 'warning', 'high', 'medium', 'The page shows other figures than its text', count($wrong) . ' date(s) or amount(s) differ. First: the page shows ' . $wrong[0][1] . ', the text behind the picture says ' . $value($wrong[0][0]['t'])[0] . '.', 'A picture may have been laid over the real figures. Text recognition can also misread a digit. The results use the text, not the picture, so compare them with the page.', $p, array_map(fn($x) => self::box($x[0]), array_slice($wrong, 0, 50))];
        }
        return $lost ? [...$f, ...$unread("$lost of $all figures could not be read on the page.")] : $f;
    }
}
