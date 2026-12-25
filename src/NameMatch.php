<?php
declare(strict_types=1);

/** Compares the name a person gave with the name a provider returned. Anything short of the same words goes to a person. */
final class NameMatch
{
    private const TITLES = ['mr', 'mrs', 'ms', 'miss', 'dr', 'shri', 'smt'];
    private const SHORT = ['pvt' => 'private', 'ltd' => 'limited', 'co' => 'company', 'corp' => 'corporation', 'inc' => 'incorporated'];
    private const LEGAL = ['private', 'limited', 'llp', 'company', 'corporation', 'incorporated', 'plc', 'trust', 'huf'];

    /** Small letters, no marks, no title, and company words written out. */
    public static function normal(string $name): string
    {
        $s = mb_strtolower(trim($name)); $s = preg_replace('~^m/s\b\.?~u', ' ', $s); $s = str_replace(['&', "'", '’', '`'], [' and ', '', '', ''], $s);
        $w = preg_split('/[^\p{L}\p{M}\p{N}]+/u', $s, -1, PREG_SPLIT_NO_EMPTY);
        if (count($w) > 2 && in_array($w[0], self::TITLES, true)) array_shift($w); // "Ms Dhoni" may also be initials, so two words stay
        $s = implode(' ', array_map(fn($x) => self::SHORT[$x] ?? $x, $w));
        return preg_replace('/ p limited$/', ' private limited', $s);
    }

    /** $min: from this percentage of equal letters on, a different spelling is a partial match. Each country has its own. */
    public static function compare(string $given, string $returned, ?int $min): array
    {
        $a = self::normal($given); $b = self::normal($returned);
        $say = fn(string $result, string $method) => ['result' => $result, 'names' => ['returned' => $returned, 'given_normal' => $a, 'returned_normal' => $b, 'method' => $method]];
        if ($a === '' || $b === '') return $say('review', 'no_letters');
        if (preg_replace('/\s+/u', ' ', trim($given)) === preg_replace('/\s+/u', ' ', trim($returned))) return $say('exact', 'exact');
        if ($a === $b) return $say('normalised', 'normalised');
        $other = fn(string $s) => (bool)preg_match('/(?!\p{Latin})\p{L}/u', $s);
        if ($other($a) || $other($b)) return $say('review', $other($a) && $other($b) ? 'other_script' : 'different_script'); // needs a person who reads it
        if (str_replace(' ', '', $a) === str_replace(' ', '', $b)) return $say('normalised', 'spacing');

        $x = explode(' ', $a); $y = explode(' ', $b); $sort = function (array $w) { sort($w, SORT_STRING); return $w; };
        if (array_intersect([...$x, ...$y], self::LEGAL)) {
            $core = fn(array $w) => array_values(array_diff($w, self::LEGAL));
            if ($core($x) && $core($x) === $core($y)) return $say('partial', 'legal_form');
        } elseif ($sort($x) === $sort($y)) return $say('normalised', 'word_order');
        if (strlen($b) >= 12 && str_starts_with($a, $b)) return $say('partial', 'cut_off');
        [$few, $many] = count($x) <= count($y) ? [$x, $y] : [$y, $x];
        if ($how = self::within($few, $many)) return $say('partial', $how);
        if ($min === null) return $say('review', 'no_country_rule');
        similar_text($a, $b, $percent);
        return $percent >= $min ? $say('partial', 'similar_spelling') : $say('mismatch', 'different');
    }

    /** How the shorter name fits in the longer one, or null. One whole word must be equal, so initials alone never count. */
    private static function within(array $few, array $many): ?string
    {
        $all = $many; $whole = 0; $left = [];
        foreach ($few as $w) if (($i = array_search($w, $many, true)) !== false) { unset($many[$i]); $whole += (int)(mb_strlen($w) > 1); } else $left[] = $w;
        foreach ($left as $w) {
            foreach ($many as $i => $m) if ((mb_strlen($w) === 1 || mb_strlen($m) === 1) && mb_substr($w, 0, 1) === mb_substr($m, 0, 1)) { unset($many[$i]); continue 2; }
            return null;
        }
        return !$whole ? null : ($left ? 'initials' : (count($few) > 1 && !in_array('and', $all, true) && $few[0] === $all[0] && end($few) === end($all) ? 'middle_name' : 'part_of_name'));
    }
}
