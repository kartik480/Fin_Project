<?php
declare(strict_types=1);

/** All sums use whole paise as integers. No floating point anywhere. */
final class Money
{
    /** "1,23,456.78 Dr" => -12345678. Returns null when the text is not an amount. */
    public static function parse(?string $s): ?int
    {
        $s = trim(str_replace(['₹', 'INR', 'Rs.', ' ', "\u{a0}"], '', (string)$s));
        if (!preg_match('/^(\()?([+-])?(\d[\d,]*)(?:\.(\d{1,2}))?(\))?(cr|dr)?\.?$/i', $s, $m)) return null;
        $whole = str_replace(',', '', $m[3]);
        if (strlen($whole) > 15) return null;
        $v = (int)$whole * 100 + (int)str_pad($m[4] ?? '', 2, '0');
        $neg = ($m[1] ?? '') === '(' || ($m[2] ?? '') === '-' || strtolower($m[6] ?? '') === 'dr';
        return $neg ? -$v : $v;
    }

    public static function dec(?int $p): ?string
    {
        if ($p === null) return null;
        $a = abs($p);
        return ($p < 0 ? '-' : '') . intdiv($a, 100) . '.' . str_pad((string)($a % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Shows a rupee amount read from the database or a report, whatever type the driver returns. */
    public static function rupees(int|string|float|null $v): string
    {
        return self::show($v === null ? null : self::parse(is_float($v) ? number_format($v, 2, '.', '') : (string)$v));
    }

    /** Shows paise. Indian digit grouping: 12,34,567.89 */
    public static function show(?int $p): string
    {
        if ($p === null) return '–';
        [$w, $f] = explode('.', self::dec(abs($p)));
        if (strlen($w) > 3) $w = preg_replace('/\B(?=(\d{2})+$)/', ',', substr($w, 0, -3)) . ',' . substr($w, -3);
        return ($p < 0 ? '−' : '') . "$w.$f";
    }
}
