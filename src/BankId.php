<?php
declare(strict_types=1);

/** Form and bank of an account, from the rules and bank lists in the database. No network. It cannot tell whether an account exists. */
final class BankId
{
    /** Returns evidence and facts for AccountCheck::record, and 'wrong': what the person should correct. */
    public static function check(string $country, ?string $kind, ?string $code, string $number): array
    {
        $say = fn(string $format, string $bank, array $wrong = [], array $facts = []) => ['evidence' => ['format' => $format, 'bank' => $bank], 'facts' => $facts, 'wrong' => $wrong];
        $rules = Db::all('SELECT * FROM country_rules WHERE country_code=? ORDER BY id', [$country]); $wrong = []; $known = false;
        if (!$rules) return $say('not_checked', 'not_checked');
        foreach ($rules as $r) {
            if ($r['checksum'] !== null) return $say('not_checked', 'not_checked'); // shortcut: no checksum is built yet, add it with the first country that needs one
            $value = $r['kind'] === 'account_number' ? $number : ($r['kind'] === $kind ? (string)$code : '');
            $known = $known || $r['kind'] === $kind;
            if ($value === '') { if ($r['is_required']) $wrong[] = "{$r['label']} is missing."; }
            elseif (!preg_match("~^(?:{$r['pattern']})\z~", $value)) $wrong[] = "{$r['label']} does not have the right form." . ($r['kind'] === 'ifsc' ? ' ' . implode(' ', NumberCheck::check('IFSC', $value)['wrong']) : '');
        }
        if ($code !== null && !$known) $wrong[] = 'This kind of bank code is not used in this country.';
        if ($wrong) return $say('failed', 'not_checked', $wrong);
        $list = Db::one('SELECT source, source_date FROM bank_directory WHERE country_code=? AND kind=? LIMIT 1', [$country, $kind]);
        if (!$list) return $say('passed', 'not_checked');
        $name = "{$list['source']}, " . day($list['source_date']); $b = Db::one('SELECT bank_name, branch_name FROM bank_directory WHERE country_code=? AND kind=? AND code=?', [$country, $kind, $code]);
        return $b ? $say('passed', 'passed', [], $b + ['bank_list' => $name]) : $say('passed', 'failed', ["This bank code is not in the list ($name). A newer branch may be missing there."], ['bank_list' => $name]);
    }
}
