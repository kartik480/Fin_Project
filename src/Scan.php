<?php
declare(strict_types=1);

/** Reads scanned pages and photos with Tesseract. A figure is passed on exactly as it was recognised. */
final class Scan
{
    private const MAX_PAGES = 20;
    // shortcut: one fixed limit for every bank and scanner, measure it on real scans before relying on it
    private const UNSURE = 80;
    public const ADVICE = 'Best: upload the original PDF or Excel file from the bank’s website or app. If you only have paper, scan it. For a photo, lay the page flat in good light, hold the phone straight above it, fill the picture with the page, and check that the small figures are sharp.';

    /** Tesseract's table of words for each page. */
    public static function read(string $path, string $type, string $password): array
    {
        $dir = (string)config('tesseract_dir');
        $tool = $dir === '' ? 'tesseract' : rtrim($dir, '/\\') . '/tesseract' . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
        if (Statement::run([$tool, '--version'])[0] !== 0) throw new StatementError('This file has no readable text. It looks like a scan or photo, and reading those is not set up on this server. Upload the PDF from the bank’s website, or install Tesseract and set tesseract_dir in config.php.');
        $tmp = sys_get_temp_dir() . '/ft-scan-' . bin2hex(random_bytes(8)); mkdir($tmp, 0700);
        try {
            $pages = [$path];
            if ($type === 'pdf') {
                // The longest side is fixed: 200 dots per inch on A4, which misread the fewest sample rows, and a huge page cannot use up the server.
                [$code] = Statement::run([Statement::tool('pdftocairo'), '-png', '-gray', '-scale-to', '2339', '-l', (string)(self::MAX_PAGES + 1), ...($password !== '' ? ['-upw', $password] : []), $path, "$tmp/p"]);
                $pages = glob("$tmp/p*.png"); sort($pages, SORT_NATURAL);
                if ($code !== 0 || !$pages) throw new StatementError('The pages of this scan could not be drawn. The file may be damaged or too large.');
                if (count($pages) > self::MAX_PAGES) throw new StatementError('This scan has more than ' . self::MAX_PAGES . ' pages. Split it and upload the parts.');
            } else {
                $size = @getimagesize($path);
                if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) throw new StatementError('This picture could not be opened. It may be damaged.');
                if ($size[0] * $size[1] > 60_000_000) throw new StatementError('This picture is too large to read safely. Use up to 60 megapixels.');
            }
            set_time_limit(60 * count($pages) + 60);
            $out = [];
            foreach ($pages as $p) {
                [$code, $tsv] = Statement::run([$tool, $p, 'stdout', '-l', 'eng', '--psm', '4', '--dpi', '200', 'tsv']);
                if ($code === 124) throw new StatementError('This scan took too long to read. Upload fewer or clearer pages.');
                if ($code !== 0) throw new StatementError('This scan could not be read. Check that Tesseract has its English language file.');
                $out[] = $tsv;
            }
            return $out;
        } finally {
            foreach (glob("$tmp/*") as $f) unlink($f);
            rmdir($tmp);
        }
    }

    /** Returns [words with their places by page, confidence summary]. */
    public static function words(array $tsvs): array
    {
        $pages = []; $conf = []; $unsure = [];
        foreach ($tsvs as $i => $tsv) {
            $line = null; $words = [];
            foreach (preg_split('/\R/', $tsv) as $l) {
                $c = explode("\t", $l, 12);
                if (count($c) < 11 || !ctype_digit($c[0])) continue;
                [$level, $x, $y, $w, $h] = [(int)$c[0], (int)$c[6], (int)$c[7], (int)$c[8], (int)$c[9]];
                if ($level === 4) $line = [$y + $h / 2, $h];
                $raw = trim($c[11] ?? ''); $t = trim($raw, '|'); // table borders are read as |
                if ($level !== 5 || !preg_match('/[\p{L}\p{N}]/u', $t)) continue;
                $sure = (int)floor((float)$c[10]); $conf[] = $sure;
                // The whole line shares one height, because a comma and a capital letter differ in size.
                $words[] = ['x' => (float)$x, 'r' => (float)($x + $w), 'y' => $line[0] ?? $y + $h / 2, 'h' => max(1, $line[1] ?? $h), 't' => $t];
                if (preg_match('/\d.*[.,]\s*\w/', $t) && !Statement::date($t) && ($sure < self::UNSURE || $raw !== $t)) $unsure[$i + 1][] = self::figure($raw) . " ($sure%)";
            }
            $pages[] = $words;
        }
        if (!$conf) throw new StatementError('No text could be read from this scan or photo. ' . self::ADVICE);
        return [$pages, ['words' => count($conf), 'pages' => count($tsvs), 'lowest' => min($conf), 'average' => intdiv(array_sum($conf), count($conf)), 'unsure' => $unsure]];
    }

    /** Hides letters and long numbers, because a word that looks like an amount can be part of a description. */
    public static function figure(string $s): string { return preg_replace(['/\p{L}/u', '/\d{9,}/'], '?', $s); }
}
