<?php
declare(strict_types=1);

/** Reads the cells of an .xlsx file with plain PHP, because the zip extension is often off in XAMPP. */
final class Xlsx
{
    private const LIMIT = 30_000_000; // bytes after unpacking, so a small file cannot fill the memory

    /** Returns every visible or hidden sheet as rows of text: [[cell, ...], ...], keyed by the row number in the sheet. */
    public static function sheets(string $zip): array
    {
        $files = self::unzip($zip);
        $book = self::xml($files['xl/workbook.xml'] ?? null);
        $strings = [];
        if (isset($files['xl/sharedStrings.xml'])) foreach (self::xml($files['xl/sharedStrings.xml'])->si as $si) $strings[] = self::text($si);
        $dates = isset($files['xl/styles.xml']) ? self::dateStyles(self::xml($files['xl/styles.xml'])) : [];
        $shift = in_array((string)($book->workbookPr['date1904'] ?? ''), ['1', 'true'], true) ? 1462 : 0;
        $path = [];
        foreach (self::xml($files['xl/_rels/workbook.xml.rels'] ?? null)->Relationship as $r) $path[(string)$r['Id']] = str_starts_with((string)$r['Target'], '/') ? substr((string)$r['Target'], 1) : 'xl/' . $r['Target'];

        $out = [];
        foreach ($book->sheets->sheet as $s) {
            $id = (string)$s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            if (!isset($files[$path[$id] ?? ''])) continue; // a chart sheet has no cells
            $rows = []; $n = 0;
            foreach (self::xml($files[$path[$id]])->sheetData->row ?? [] as $row) {
                $n = (int)($row['r'] ?? $n + 1); $cells = []; $i = -1;
                foreach ($row->c as $c) {
                    $i = preg_match('/^([A-Z]{1,3})\d+$/', (string)$c['r'], $m) ? self::column($m[1]) : $i + 1;
                    $v = (string)$c->v;
                    $cells[$i] = match ((string)$c['t']) {
                        's' => $strings[(int)$v] ?? '',
                        'inlineStr' => self::text($c->is),
                        'str', 'b', 'e', 'd' => $v,
                        default => self::number($v, isset($dates[(int)$c['s']]), $shift),
                    };
                }
                if (!$cells) continue;
                $rows[$n] = array_map(fn($k) => $cells[$k] ?? '', range(0, max(array_keys($cells))));
            }
            $out[] = $rows;
        }
        return $out;
    }

    private static function bad(string $why = 'It may be damaged.'): StatementError { return new StatementError("This Excel file could not be opened. $why"); }

    /** Unpacks the XML parts, using the directory at the end of the file. */
    private static function unzip(string $z): array
    {
        $end = strrpos($z, "PK\x05\x06");
        if ($end === false || strlen($z) < $end + 22) throw self::bad();
        $e = unpack('vcount/Vsize/Vat', substr($z, $end + 10, 10));
        $out = []; $total = 0; $p = $e['at'];
        for ($i = 0; $i < $e['count']; $i++) {
            if (substr($z, $p, 4) !== "PK\x01\x02" || strlen($z) < $p + 46) throw self::bad();
            $h = unpack('vflags/vmethod/x8/Vpacked/Vsize/vname/vextra/vnote/x8/Vat', substr($z, $p + 8, 38));
            $name = substr($z, $p + 46, $h['name']);
            $p += 46 + $h['name'] + $h['extra'] + $h['note'];
            if (!preg_match('/^xl\/.*\.(xml|rels)$/', $name)) continue;
            if ($h['flags'] & 1) throw self::bad('It has a password. Save a copy without one.');
            if (substr($z, $h['at'], 4) !== "PK\x03\x04") throw self::bad();
            $l = unpack('vname/vextra', substr($z, $h['at'] + 26, 4));
            $data = substr($z, $h['at'] + 30 + $l['name'] + $l['extra'], $h['packed']);
            $data = match ($h['method']) { 0 => $data, 8 => @gzinflate($data, self::LIMIT - $total), default => false };
            if ($data === false) throw self::bad('It is damaged or too large when unpacked.');
            if (($total += strlen($data)) >= self::LIMIT) throw self::bad('It is too large when unpacked.');
            $out[$name] = $data;
        }
        return $out;
    }

    private static function xml(?string $s): SimpleXMLElement
    {
        // A document type is never needed here and can be used to attack the reader.
        if ($s === null || stripos($s, '<!DOCTYPE') !== false) throw self::bad();
        // Some programs put a prefix on every tag (<x:row>). Without it both kinds read the same way.
        $s = preg_replace('/<(\/?)(?:x|main|ss):(?=\w)/', '<$1', $s);
        $x = @simplexml_load_string($s, SimpleXMLElement::class, LIBXML_NONET);
        if (!$x) throw self::bad();
        return $x;
    }

    /** Joins rich text; phonetic hints (rPh) are left out. */
    private static function text(SimpleXMLElement $s): string
    {
        $t = (string)$s->t;
        foreach ($s->r as $r) $t .= $r->t;
        return $t;
    }

    private static function column(string $letters): int
    {
        $n = 0;
        foreach (str_split($letters) as $c) $n = $n * 26 + ord($c) - 64;
        return $n - 1;
    }

    /** Style numbers that show a date. */
    private static function dateStyles(SimpleXMLElement $s): array
    {
        $custom = [];
        foreach ($s->numFmts->numFmt ?? [] as $f) $custom[(int)$f['numFmtId']] = (bool)preg_match('/[dy]/i', preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', (string)$f['formatCode']));
        $r = []; $i = 0;
        foreach ($s->cellXfs->xf ?? [] as $xf) {
            $id = (int)$xf['numFmtId'];
            if ($custom[$id] ?? ($id >= 14 && $id <= 17 || $id === 22)) $r[$i] = true;
            $i++;
        }
        return $r;
    }

    private static function number(string $v, bool $date, int $shift): string
    {
        if (!is_numeric($v)) return $v;
        if ($date) return gmdate('Y-m-d', ((int)floor((float)$v) + $shift - 25569) * 86400); // 25569 is 1 January 1970
        // Excel keeps 1234.56 as 1234.5599999999999, so an amount is cut back to paise once, here.
        return preg_match('/^-?\d+$/', $v) ? $v : number_format((float)$v, 2, '.', '');
    }
}
