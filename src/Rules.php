<?php
declare(strict_types=1);

/**
 * Payment patterns that a person should look at. They describe the customer's payments, not signs of editing, and never say fraud.
 * Evidence gives transaction numbers and amounts, never a description. The rules are explained in FRAUD-RULES.md.
 * shortcut: fixed limits chosen by judgement, tune them on real statements before relying on them
 */
final class Rules
{
    public const CODES = ['NEGATIVE_BALANCE', 'CASH_DEPOSITS', 'ROUND_TRIP', 'SUDDEN_CREDIT', 'PAY_CHANGED', 'RETURNED_PAYMENT', 'UNUSUAL_NARRATION'];
    private const LARGE = 50_000_00; // paise
    private const NOISE = '/^(salary|payroll|wages|neft|rtgs|imps|nach|transfer|payment|from|bank|hdfc|icici|sbin|axis|january|february|march|april|june|july|august|september|october|november|december)$/';

    /** $a: the result of Analyzer::analyse(). Returns findings in the order used by Verification. */
    public static function check(array $a): array
    {
        $rows = $a['rows']; $f = []; $skipped = [];
        $no = fn(array $keys) => implode(', ', array_map(fn($i) => $i + 1, array_slice($keys, 0, 8))) . (count($keys) > 8 ? ' and ' . (count($keys) - 8) . ' more' : '');
        $of = fn(string $category) => array_filter($rows, fn($r) => $r['category'] === $category);
        $add = function (string $code, string $severity, string $confidence, string $title, string $evidence, string $text, int $row) use (&$f, $rows) {
            $f[] = ['code' => $code, 'fraud_indicators', 'warning', $severity, $confidence, $title, $evidence, $text, $rows[$row]['page']];
        };

        $neg = array_filter($rows, fn($r) => $r['balance'] < 0);
        if ($neg) {
            $low = array_search(min(array_column($rows, 'balance')), array_column($rows, 'balance'), true);
            $add('NEGATIVE_BALANCE', 'medium', 'high', 'Balance below zero', count($neg) . ' transaction(s) end below zero. Lowest: ' . Money::show($rows[$low]['balance']) . ' at transaction ' . ($low + 1) . ', ' . day($rows[$low]['date']) . '.', 'Normal for an overdraft or cash credit account, unusual for a savings account. Recommended: check the account type and any agreed limit.', $low);
        }

        $cash = $of('cash_deposit'); $sum = array_sum(array_column($cash, 'credit')); $why = [];
        $under = array_filter($cash, fn($r) => $r['credit'] >= self::LARGE * 9 / 10 && $r['credit'] < self::LARGE);
        if ($sum >= self::LARGE && $sum * 10 >= $a['credits'] * 3) $why[] = Money::show($sum) . ' in cash is ' . intdiv($sum * 100, $a['credits']) . '% of all credits';
        if (count($under) >= 3) $why[] = count($under) . ' deposits are just under ' . Money::show(self::LARGE);
        if ($why) $add('CASH_DEPOSITS', 'medium', 'medium', 'Cash deposits stand out', implode('; ', $why) . '. Transactions ' . $no(array_keys($cash)) . '.', 'Common for shops and other cash businesses. Recommended: ask for the source of the cash, with receipts or sales records.', array_key_first($cash));

        $trips = self::roundTrips($rows);
        if ($trips) {
            $named = array_filter($trips, fn($t) => $t[2]);
            $add('ROUND_TRIP', 'medium', $named ? 'medium' : 'low', count($trips) . ' amount(s) went and came back within 3 days', ucfirst(implode('; ', array_map(fn($t) => 'transactions ' . ($t[0] + 1) . ' and ' . ($t[1] + 1) . ', ' . Money::show($rows[$t[0]]['debit'] ?: $rows[$t[0]]['credit']) . ($t[2] ? ', a name in common' : ''), array_slice($trips, 0, 5)))) . '.', 'It can make income or turnover look larger. A cancelled deal or a move between own accounts also looks like this. Recommended: ask who the other party is and why the money moved.', $trips[0][0]);
        }

        $start = min(array_column($rows, 'date')); $end = max(array_column($rows, 'date'));
        if (self::days($start, $end) < 30) $skipped[] = 'sudden credits need 30 days';
        $big = [];
        foreach ($rows as $i => $r) {
            if ($r['credit'] < self::LARGE || in_array($r['category'], ['salary', 'likely_salary', 'refund', 'interest', 'loan_credit', 'cheque_return'], true) || self::days($start, $r['date']) < 30) continue;
            if ($r['credit'] < 3 * max(0, Analyzer::averageDaily(array_slice($rows, 0, $i)))) continue;
            $out = array_sum(array_map(fn($x) => $x['date'] >= $r['date'] && self::days($r['date'], $x['date']) <= 7 ? $x['debit'] : 0, array_slice($rows, $i + 1)));
            $big[$i] = [self::days($r['date'], $end) <= 10, $out * 10 >= $r['credit'] * 8];
        }
        if ($big) {
            $say = fn($i) => 'transaction ' . ($i + 1) . ', ' . Money::show($rows[$i]['credit']) . ($big[$i][0] ? ', in the last 10 days' : '') . ($big[$i][1] ? ', mostly paid out again within 7 days' : '');
            $add('SUDDEN_CREDIT', array_filter($big, fn($x) => $x[0] || $x[1]) ? 'medium' : 'low', 'low', count($big) . ' credit(s) far above the usual balance', ucfirst(implode('; ', array_map($say, array_slice(array_keys($big), 0, 5)))) . '.', 'At least three times the average balance before it. A sale, a gift or a matured deposit also looks like this. Recommended: ask for the source, and judge the average balance without it.', array_key_first($big));
        }

        $pay = $of('salary'); $why = []; $at = [];
        if (count($pay) < 3) $skipped[] = 'salary patterns need 3 salary credits';
        else {
            foreach ($pay as $i => $r) {
                $rest = array_column(array_diff_key($pay, [$i => 1]), 'credit'); sort($rest); $usual = $rest[intdiv(count($rest) - 1, 2)];
                if ($r['credit'] * 2 >= $usual * 3) { $why[] = 'transaction ' . ($i + 1) . ' is ' . Money::show($r['credit']) . ', usual ' . Money::show($usual); $at[] = $i; }
            }
            $known = [];
            foreach ($pay as $i => $r) {
                $words = self::words($r['narration']);
                if ($known && $words && !array_intersect($words, $known)) { $why[] = 'the sender’s name changes at transaction ' . ($i + 1); $at[] = $i; }
                $known = [...$known, ...$words];
            }
        }
        $first = array_key_first($pay);
        if ($pay && self::days($start, $rows[$first]['date']) >= 60) { $why[] = 'the first salary comes ' . self::days($start, $rows[$first]['date']) . ' days after the statement starts, at transaction ' . ($first + 1); $at[] = $first; }
        if ($why) $add('PAY_CHANGED', 'medium', 'low', 'Salary pattern changes', ucfirst(implode('; ', array_slice($why, 0, 5))) . '.', 'A bonus, arrears, a pay rise or a new job also looks like this. Recommended: compare with salary slips, and confirm employment with the employer.', min($at));

        $ret = array_filter($of('cheque_return'), fn($r) => !preg_match('/charge|\bchrg|\bfee\b|\bgst\b/i', $r['narration'])) ?: array_slice($of('cheque_return'), 0, 1, true); // the fee for a return is not another return
        if ($ret) {
            $many = count($ret) >= 3;
            $add('RETURNED_PAYMENT', $many ? 'high' : 'medium', 'medium', count($ret) . ' returned payment(s)', 'The description mentions a returned cheque or mandate. Transactions ' . $no(array_keys($ret)) . '.', ($many ? 'Three or more returns are frequent. ' : '') . 'This is a repayment signal, not a fraud signal by itself. Recommended: ask why, and check whether the payment was made later.', array_key_first($ret));
        }

        $empty = array_keys(array_filter($rows, fn($r) => !preg_match('/\p{L}/u', $r['narration'])));
        // Customers type their own UPI notes, so spelling is checked only in text the bank writes.
        $spelt = array_keys(array_filter($rows, fn($r) => $r['channel'] !== 'UPI' && self::misspelt($r['narration'])));
        if ($empty || $spelt) $add('UNUSUAL_NARRATION', 'low', 'low', 'Unusual descriptions', implode('; ', array_filter([$empty ? 'no words: transactions ' . $no($empty) : '', $spelt ? 'a common word is misspelt: transactions ' . $no($spelt) : ''])) . '.', 'Banks print most descriptions by computer, so a spelling mistake is unusual. A misread scan or a customer’s own note also causes this. Recommended: compare these lines with the page.', min([...$empty, ...$spelt]));

        if ($skipped) $f[] = ['code' => 'PATTERNS_NOT_CHECKED', 'fraud_indicators', 'not_checked', 'none', 'high', 'Some payment patterns not checked', ucfirst(implode('; ', $skipped)) . '.', 'This statement holds too little for these rules.'];
        return $f;
    }

    /** [first row, second row, whether a name matches]. Money that comes in and leaves again is ordinary, so that direction needs the same name. */
    private static function roundTrips(array $rows): array
    {
        $large = array_filter($rows, fn($r) => $r['debit'] + $r['credit'] >= self::LARGE && !in_array($r['category'], ['refund', 'cheque_return', 'salary', 'likely_salary', 'emi', 'likely_emi'], true) && !preg_match('/sweep|\bfd\b|fixed dep|term dep/i', $r['narration']));
        $used = $out = [];
        foreach ($large as $i => $x) foreach ($large as $j => $y) {
            if ($j <= $i || isset($used[$i]) || isset($used[$j]) || ($x['debit'] > 0) === ($y['debit'] > 0)) continue;
            $m = $x['debit'] + $x['credit']; $gap = self::days($x['date'], $y['date']);
            if ($gap < 0 || $gap > 3 || abs($m - $y['debit'] - $y['credit']) * 100 > $m) continue;
            $named = (bool)array_intersect(self::words($x['narration']), self::words($y['narration']));
            if ($x['debit'] > 0 || $named) { $out[] = [$i, $j, $named]; $used[$i] = $used[$j] = true; }
        }
        return $out;
    }

    /** Words that may name a party: 4 letters or more, no digits, no banking terms. */
    public static function words(string $s): array
    {
        return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s)), fn($w) => mb_strlen($w) >= 4 && !preg_match('/\d/', $w) && !preg_match(self::NOISE, $w)));
    }

    private static function misspelt(string $s): bool
    {
        // A cut or longer word (TRANSF, PAYMENTS) is not a mistake.
        foreach (preg_split('/[^a-z]+/', strtolower($s)) as $w) foreach (['salary', 'interest', 'transfer', 'payment'] as $right)
            if (strlen($w) >= 5 && $w !== $right && $w[0] === $right[0] && !str_starts_with($w, $right) && !str_starts_with($right, $w) && levenshtein($w, $right) === 1) return true;
        return false;
    }

    private static function days(string $from, string $to): int { return (int)round((strtotime($to) - strtotime($from)) / 86400); }
}
