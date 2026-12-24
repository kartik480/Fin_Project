<?php
declare(strict_types=1);

/** Compares a declared salary with the credits in one checked statement. It never confirms an employer or a source. */
final class Income
{
    public const BASIS = ['net' => 'Take-home pay', 'gross' => 'Gross pay, before deductions'];
    private const COMMON = ['limited', 'private', 'services', 'service', 'company', 'india', 'indian', 'technologies', 'solutions', 'enterprises', 'industries', 'group'];

    /** $declared in paise. Result: indicative_only, differs or inconclusive. */
    public static function compare(array $txns, string $employer, int $declared, string $basis, string $from, string $to): array
    {
        // Banks shorten names, so the first uncommon word is matched. Every row used is listed with its reason.
        $words = array_values(array_filter(preg_split('/[^a-z0-9]+/', strtolower($employer)), fn($w) => strlen($w) >= 4 && !in_array($w, self::COMMON, true)));
        $rows = []; $months = []; $other = []; $hidden = false;
        foreach ($txns as $t) {
            $paise = Money::parse(str_replace(',', '', Money::rupees($t['credit'])));
            if (!$paise || $paise < 0) continue;
            $could = in_array($t['category'], ['other_credit', 'likely_salary', 'upi_no_merchant_in'], true);
            $hidden = $hidden || $could && $t['narration'] === null;
            $why = $t['category'] === 'salary' ? 'Description mentions salary'
                : ($words && $could && preg_match('/(?<![a-z0-9])' . $words[0] . '(?![a-z0-9])/i', (string)$t['narration']) ? "Description contains “{$words[0]}”" : null);
            if (!$why && $t['category'] === 'likely_salary') $other[] = $paise;
            if (!$why) continue;
            $rows[] = ['seq' => (int)$t['seq'], 'date' => $t['txn_date'], 'amount' => $paise, 'why' => $why];
            $m = substr($t['txn_date'], 0, 7); $months[$m] = ($months[$m] ?? 0) + $paise;
        }
        // The first and last months may be cut short, so only the months between them can be missing a salary.
        $missing = [];
        for ($d = new DateTime(substr($from, 0, 7) . '-01'), $d->modify('+1 month'); $d->format('Y-m') < substr($to, 0, 7); $d->modify('+1 month')) if (!isset($months[$d->format('Y-m')])) $missing[] = $d->format('M Y');
        $sum = array_values($months); sort($sum); $n = count($sum);
        $typical = $n ? intdiv($sum[intdiv($n - 1, 2)] + $sum[intdiv($n, 2)], 2) : null;
        $gap = $n ? $typical - $declared : null;
        // shortcut: fixed limits of 5% and 3 months, make them settings when a lender has its own policy
        [$result, $text] = match (true) {
            !$n => ['inconclusive', 'No salary credit was found. It may be paid into another account, in cash, or described in another way.'],
            $n < 3 => ['inconclusive', 'Salary was found in fewer than 3 months, which is too few to compare.'],
            (bool)$missing => ['inconclusive', 'At least one month has no salary credit. Pay dates can also move two salaries into one month.'],
            abs($gap) * 100 <= $declared * 5 => ['indicative_only', 'The usual monthly credit is within 5% of the declared amount. The employer and the source are not confirmed.'],
            $basis === 'gross' && $gap < 0 => ['inconclusive', 'The usual credit is below the declared gross pay. Tax and provident fund deductions may explain this. A salary slip is needed.'],
            default => ['differs', 'The usual monthly credit is more than 5% away from the declared amount.'],
        };
        // Without descriptions a credit from this employer can be missed, so nothing may be held against the applicant.
        if ($hidden) [$result, $text] = [$result === 'indicative_only' ? $result : 'inconclusive', ($result === 'indicative_only' ? "$text " : '') . 'The descriptions were removed after the retention period, so credits could not be matched with the employer’s name. Only credits already marked as salary were counted.'];
        sort($other);
        $other = $other ? ['count' => count($other), 'typical' => $other[intdiv(count($other), 2)]] : null; // shown, never counted: neither the word nor the employer's name is there
        return compact('hidden', 'other', 'rows', 'months', 'missing', 'typical', 'gap', 'result', 'text');
    }
}
