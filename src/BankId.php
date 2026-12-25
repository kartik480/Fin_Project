<?php
declare(strict_types=1);

/** Form and bank of an account, from the rules and bank lists in the database. No network. It cannot tell whether an account exists. */
final class BankId
{
    /** The country that counts as domestic. Every other one is international. */
    public const HOME = 'IN';

    /** IBAN, ISO 7064: the first four characters go to the end, A is 10 and Z is 35, and the rest after division by 97 is 1. */
    private static function mod97(string $iban): bool
    {
        $rest = 0; $check = (int)substr($iban, 2, 2);
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $c) foreach (str_split((string)(ctype_digit($c) ? $c : ord($c) - 55)) as $d) $rest = ($rest * 10 + (int)$d) % 97;
        return $rest === 1 && $check >= 2 && $check <= 98;
    }

    /** United States routing number: weights 3, 7, 1. */
    private static function aba(string $n): bool
    {
        $sum = 0; foreach (str_split($n) as $i => $d) $sum += (int)$d * [3, 7, 1][$i % 3];
        return $sum > 0 && $sum % 10 === 0;
    }

    /** Returns evidence and facts for AccountCheck::record, and 'wrong': what the person should correct. */
    public static function check(string $country, ?string $kind, ?string $code, string $number): array
    {
        $say = fn(string $format, string $bank, array $wrong = [], array $facts = []) => ['evidence' => ['format' => $format, 'bank' => $bank], 'facts' => $facts, 'wrong' => $wrong];
        $rules = Db::all('SELECT * FROM country_rules WHERE country_code=? ORDER BY id', [$country]); $wrong = []; $known = false;
        if (!$rules) return $say('not_checked', 'not_checked');
        foreach ($rules as $r) {
            if ($r['checksum'] !== null && !in_array($r['checksum'], ['mod97', 'aba'], true)) return $say('not_checked', 'not_checked'); // a checksum this program does not know
            $value = $r['kind'] === 'account_number' ? $number : ($r['kind'] === $kind ? (string)$code : '');
            $known = $known || $r['kind'] === $kind;
            if ($value === '') { if ($r['is_required']) $wrong[] = "{$r['label']} is missing."; }
            elseif (!preg_match("~^(?:{$r['pattern']})\z~", $value)) $wrong[] = "{$r['label']} does not have the right form." . ($r['kind'] === 'ifsc' ? ' ' . implode(' ', NumberCheck::check('IFSC', $value)['wrong']) : '');
            elseif ($r['checksum'] !== null && !self::{$r['checksum']}($value)) $wrong[] = "{$r['label']}: the check digits are not right. Look for a wrong or swapped digit.";
        }
        if ($code !== null && !$known) $wrong[] = 'This kind of bank code is not used in this country.';
        if ($wrong) return $say('failed', 'not_checked', $wrong);
        $list = Db::one('SELECT source, source_date FROM bank_directory WHERE country_code=? AND kind=? LIMIT 1', [$country, $kind]);
        if (!$list) return $say('passed', 'not_checked');
        $name = "{$list['source']}, " . day($list['source_date']); $b = Db::one('SELECT bank_name, branch_name FROM bank_directory WHERE country_code=? AND kind=? AND code=?', [$country, $kind, $code]);
        return $b ? $say('passed', 'passed', [], $b + ['bank_list' => $name]) : $say('passed', 'failed', ["This bank code is not in the list ($name). A newer branch may be missing there."], ['bank_list' => $name]);
    }
}
