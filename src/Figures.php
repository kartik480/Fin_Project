<?php
declare(strict_types=1);

/** Monthly income, balance and repayment figures. Whole paise only. Every method is explained in FINANCIAL-FIGURES.md. */
final class Figures
{
    public const MANDATE = '/\b(?:nach|ach|ecs)(?:[cd]r)?\b/i';

    /** $rows as Analyzer leaves them; $opening is the balance before the first row. */
    public static function of(array $rows, int $opening): array
    {
        $dates = array_column($rows, 'date'); $from = min($dates); $to = max($dates);
        $end = []; $m = []; $guess = !in_array('salary', array_column($rows, 'category'), true); $paidAs = $guess ? 'likely_salary' : 'salary';
        foreach ($rows as $r) $end[$r['date']] = $r['balance'];
        $balance = $opening;
        // Every day of every month touched: the end-of-day balance carries over days without a transaction.
        for ($d = new DateTime(substr($from, 0, 7) . '-01'), $last = date('Y-m-t', strtotime($to)); ($day = $d->format('Y-m-d')) <= $last; $d->modify('+1 day')) {
            $balance = $end[$day] ?? $balance; $k = substr($day, 0, 7);
            $m[$k] ??= ['credits' => 0, 'debits' => 0, 'income' => 0, 'salary' => 0, 'days' => 0, 'balances' => 0];
            $m[$k]['days']++; $m[$k]['balances'] += $balance;
        }
        foreach ($rows as $r) {
            $k = substr($r['date'], 0, 7);
            $m[$k]['credits'] += $r['credit']; $m[$k]['debits'] += $r['debit'];
            if (!in_array($r['category'], Analyzer::NOT_INCOME, true)) $m[$k]['income'] += $r['credit'];
            if ($r['category'] === $paidAs) $m[$k]['salary'] += $r['credit'];
        }
        // The first and last months count only when the transactions reach to within 3 days of their edge.
        if ((int)substr($from, 8) > 3) unset($m[substr($from, 0, 7)]);
        if ((int)substr($to, 8) < (int)date('t', strtotime($to)) - 2) unset($m[substr($to, 0, 7)]);
        $n = count($m); $avg = fn(string $k) => $n ? intdiv(array_sum(array_column($m, $k)), $n) : null;
        $income = $avg('income'); $paid = array_values(array_filter(array_column($m, 'salary')));
        $credits = array_filter($rows, fn($r) => $r['credit'] > 0 && !in_array($r['category'], Analyzer::NOT_INCOME, true));
        $all = array_sum(array_column($credits, 'credit')); $share = fn(int $x) => $all > 0 ? intdiv($x * 100, $all) : null;
        $emis = self::emis($rows, $to);
        $emi = array_sum(array_column(array_filter($emis, fn($e) => ($e['named'] || $e['likely']) && $e['months'] >= 2 && $e['current']), 'amount'));
        $likely = array_sum(array_column(array_filter($emis, fn($e) => $e['likely'] && $e['months'] >= 2 && $e['current']), 'amount'));
        $other = count(array_filter($emis, fn($e) => !$e['named'] && !$e['likely'] && $e['current']));
        $once = count(array_filter($emis, fn($e) => $e['named'] && $e['months'] === 1 && $e['current']));
        if (!$emi && ($once || $other)) $emi = null; // something may be a loan: a total of zero would mislead
        $days = array_map(fn($r) => (int)substr($r['date'], 8), array_filter($rows, fn($r) => $r['category'] === $paidAs));
        $loans = array_filter($rows, fn($r) => $r['category'] === 'loan_credit');
        return [
            'full_months' => array_keys($m),
            'avg_balance' => $n ? intdiv(array_sum(array_map(fn($x) => intdiv($x['balances'], $x['days']), $m)), $n) : null,
            'avg_credits' => $avg('credits'), 'avg_debits' => $avg('debits'), 'avg_net' => $n ? $avg('credits') - $avg('debits') : null,
            'months_paid_more' => count(array_filter($m, fn($x) => $x['debits'] > $x['credits'])),
            'income' => $income, 'lowest_income_percent' => $n >= 3 && $income > 0 ? intdiv(min(array_column($m, 'income')) * 100, $income) : null,
            'salary' => self::median($paid), 'salary_likely' => $guess && $paid, 'salary_months' => count($paid), 'salary_days' => $days ? [min($days), max($days)] : null,
            'cash_percent' => $share(array_sum(array_column(array_filter($credits, fn($r) => $r['category'] === 'cash_deposit'), 'credit'))),
            'largest_percent' => $credits ? $share(max(array_column($credits, 'credit'))) : null, 'income_credits' => count($credits),
            'emis' => $emis, 'emi' => $emi, 'emi_once' => $once, 'emi_likely' => $likely, 'emi_other' => $other, 'emi_percent' => $emi !== null && $income > 0 ? intdiv($emi * 100, $income) : null,
            'loans' => count($loans), 'loans_amount' => array_sum(array_column($loans, 'credit')),
        ];
    }

    /** Debits to one payee with nearly one amount, because a changing interest rate moves an EMI a little. A mandate that does not say EMI or loan may be an investment or insurance, so it is kept apart. */
    private static function emis(array $rows, string $to): array
    {
        $g = [];
        foreach ($rows as $i => $r) {
            $named = in_array($r['category'], ['emi', 'likely_emi'], true);
            if (!$r['debit'] || !$named && !($r['category'] !== 'cheque_return' && $r['category'] !== 'bank_charge' && preg_match(self::MANDATE, $r['narration']))) continue;
            $who = preg_replace('/\s+/', ' ', preg_replace('/\S*\d\S*|[^\p{L}]+/u', ' ', mb_strtolower($r['narration'])));
            foreach ($g as &$x) if ($x[0] === trim($who) && abs($rows[end($x[1])]['debit'] - $r['debit']) * 20 <= $r['debit']) { $x[1][] = $i; unset($x); continue 2; }
            unset($x); $g[] = [trim($who), [$i]];
        }
        $out = [];
        foreach ($g as [, $list]) {
            $months = count(array_unique(array_map(fn($i) => substr($rows[$i]['date'], 0, 7), $list))); $r = $rows[$list[0]]; $named = $r['category'] === 'emi'; $likely = $r['category'] === 'likely_emi';
            if (!$named && $months < 2) continue; // paid once is not a pattern
            $days = array_map(fn($i) => (int)substr($rows[$i]['date'], 8), $list); $late = max(array_map(fn($i) => $rows[$i]['date'], $list));
            $out[] = ['amount' => $rows[end($list)]['debit'], 'named' => $named, 'likely' => $likely, 'months' => $months, 'days' => [min($days), max($days)], 'current' => (strtotime($to) - strtotime($late)) / 86400 <= 35, 'rows' => array_map(fn($i) => $i + 1, $list)];
        }
        usort($out, fn($a, $b) => [$b['named'], $b['likely'], $b['amount']] <=> [$a['named'], $a['likely'], $a['amount']]);
        return array_slice($out, 0, 20);
    }

    public const DOUBT = 'Do not rely on these figures yet. There are signs of editing, the figures do not add up, or something could not be read. See the findings.';
    public const MISSING = 'Not worked out. This case was checked before these figures existed.';

    /** Which months the averages cover, and what the figures are not. */
    public static function scope(array $months): string
    {
        return 'Averages use full calendar months only' . ($months ? ': ' . implode(', ', array_map(fn($m) => date('M Y', strtotime("$m-01")), $months)) : ', and this statement has none') . '. They come from this one account and are not a credit decision.';
    }

    /** Label, value and method for a person to read. */
    public static function table(array $f): array
    {
        $n = count($f['full_months']); $months = $n . ' full month' . ($n === 1 ? '' : 's'); $pc = fn(?int $x) => $x === null ? 'Not enough data' : "$x%"; $rs = fn(?int $x) => $x === null ? 'Not enough data' : Money::show($x);
        $day = fn(?array $d) => $d[0] === $d[1] ? "day $d[0]" : "days $d[0] to $d[1]";
        return [
            ['Average monthly balance', $rs($f['avg_balance']), "Average of the end-of-day balances in each month, then over $months."],
            ['Average monthly credits', $rs($f['avg_credits']), "All credits in $months, divided by $n."],
            ['Average monthly debits', $rs($f['avg_debits']), "All debits in $months, divided by $n."],
            ['Average left over each month', $rs($f['avg_net']), "Average credits minus average debits. More was paid out than came in during {$f['months_paid_more']} of $months."],
            ['Average monthly income seen', $rs($f['income']), 'Credits without loans, refunds, own transfers and returned payments. It can still hold gifts and other money that is not income.'],
            ['Lowest month, as a share of that income', $pc($f['lowest_income_percent']), 'Near 100% is steady. Needs 3 full months.'],
            ['Usual monthly salary', $f['salary'] === null ? 'None found' : Money::show($f['salary']) . (($guess = !empty($f['salary_likely'])) ? ' (likely)' : ''), "Middle value of the monthly salary totals. Found in {$f['salary_months']} of $months" . ($f['salary_days'] ? ', on ' . $day($f['salary_days']) : '') . (empty($guess) ? '. Only descriptions that mention salary count.' : '. No description mentions salary. This is the largest regular transfer from one payer, so it can also be rent or a client.')],
            ['Cash in the income seen', $pc($f['cash_percent']), 'Cash deposits as a share of the income seen, over the whole statement.'],
            ['Largest single credit', $pc($f['largest_percent']), "Share of the income seen, out of {$f['income_credits']} credits over the whole statement."],
            ['EMIs each month', $f['emi'] === 0 ? 'None found' : $rs($f['emi']), 'Debits that say EMI or loan, or regular mandates to a finance company, that repeat in 2 or more months, and were paid in the last 35 days. The latest amount is used.' . ($f['emi_once'] ? " Not counted: {$f['emi_once']} seen in one month only." : '') . (!empty($f['emi_likely']) ? ' ' . Money::show($f['emi_likely']) . ' of this is only likely: the text does not say EMI or loan.' : '') . (!empty($f['emi_other']) ? " Not counted: {$f['emi_other']} regular mandate(s) that may be a loan, an investment or insurance." : '')],
            ['EMIs, as a share of income seen', $f['emi'] === 0 ? 'None found' : $pc($f['emi_percent']), 'Loans paid from another account are not visible here.'],
            ['Loans received', $f['loans'] . ', ' . Money::show($f['loans_amount']), 'Credits that say loan or disbursed.'],
        ];
    }

    private static function median(array $x): ?int { sort($x); $n = count($x); return $n ? intdiv($x[intdiv($n - 1, 2)] + $x[intdiv($n, 2)], 2) : null; }
}
