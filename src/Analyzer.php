<?php
declare(strict_types=1);

/** Fixed rules only: same input, same answer. */
final class Analyzer
{
    private const CATEGORY = [ // first match wins; side limits a rule to credits or debits
        ['cheque_return', null, '/\b(chq|cheque|ecs|nach|ach)\b.*\b(ret|rtn|return|returned|bounce|dishonou?r|unpaid)|\brtn\b.*\b(chq|nach)/i'],
        ['refund', 'credit', '/refund|reversal|\brev\b|cashback/i'],
        ['loan_credit', 'credit', '/loan|disburs/i'],
        ['salary', 'credit', '/salary|\bsal\b|payroll|wages/i'],
        ['interest', 'credit', '/\b(sb)?int(erest)?\b/i'],
        ['own_transfer', null, '/\bself\b|own (a\/?c|account)|sweep/i'],
        ['cash_deposit', 'credit', '/(?<![\w@.])cash(?!free|back|app|karo)|\bcdm\b/i'],
        ['cash_withdrawal', 'debit', '/\batm\b|\batw\b|\bnwd\b|(?<![\w@.])cash(?!free|back|app|karo)|self chq/i'],
        ['emi', 'debit', '/\bemi\b|loan/i'],
        ['bank_charge', 'debit', '/charge|\bchrg|\bfee\b|\bgst\b|penalty|min bal/i'],
        ['subscription', 'debit', '/netflix|spotify|prime|subscription|autopay|mandate/i'],
    ];

    /** Credits that are not income. */
    public const NOT_INCOME = ['refund', 'loan_credit', 'own_transfer', 'cheque_return'];

    // Merchant category codes from github.com/greggles/mcc-codes, compared with IRS Rev. Proc. 2004-43 (which lacks 5815 and 5816).
    private const MCC = [
        'food' => [5811, 5812, 5813, 5814],
        'groceries' => [5411, 5422, 5441, 5451, 5462, 5499],
        'travel' => [4111, 4112, 4121, 4131, 4511, 4722, 4784, 7011, 7523],
        'fuel' => [5172, 5541, 5542, 5983],
        'shopping' => [5200, 5251, 5311, 5331, 5399, 5611, 5621, 5641, 5651, 5655, 5661, 5691, 5699, 5712, 5722, 5732, 5734, 5942, 5944, 5945, 5977, 5999],
        'bills' => [4814, 4816, 4899, 4900],
        'health' => [5122, 5912, 5976, 8011, 8021, 8042, 8043, 8050, 8062, 8071, 8099],
        'education' => [8211, 8220, 8241, 8244, 8249, 8299],
        'entertainment' => [5815, 5816, 7832, 7922, 7929, 7941, 7991, 7994, 7996, 7999],
        'financial_services' => [5960, 6012, 6051, 6211, 6300],
    ];

    public static function analyse(array $s): array
    {
        $rows = $s['rows']; $n = count($rows);
        $cr = $dr = 0; $cat = []; $months = []; $seen = []; $dups = []; $breaks = []; $neg = 0;
        $prev = $s['opening'];
        foreach ($rows as &$r) { $r['channel'] = self::channel($r['narration']); $r['category'] = self::category($r); }
        unset($r);
        $rows = self::likely($rows);
        foreach ($rows as $i => &$r) {
            $r['expected'] = $prev === null ? null : $prev - $r['debit'] + $r['credit'];
            if ($r['expected'] !== null && $r['expected'] !== $r['balance']) $breaks[] = $i;
            $prev = $r['balance']; // continue from the printed figure, so one fault is reported once
            $cr += $r['credit']; $dr += $r['debit'];
            $cat[$r['category']] ??= ['count' => 0, 'credit' => 0, 'debit' => 0];
            $cat[$r['category']]['count']++; $cat[$r['category']]['credit'] += $r['credit']; $cat[$r['category']]['debit'] += $r['debit'];
            $mo = substr($r['date'], 0, 7);
            $months[$mo] ??= ['credit' => 0, 'debit' => 0];
            $months[$mo]['credit'] += $r['credit']; $months[$mo]['debit'] += $r['debit'];
            if ($r['balance'] < 0) $neg++;
            $k = "{$r['date']}|{$r['debit']}|{$r['credit']}|" . strtolower($r['narration']) . '|' . ($r['ref'] ?? '');
            if (isset($seen[$k])) $dups[] = [$seen[$k], $i]; else $seen[$k] = $i;
        }
        unset($r);
        ksort($months); ksort($cat);

        $openingStated = $s['opening'] !== null;
        $opening = $s['opening'] ?? $rows[0]['balance'] + $rows[0]['debit'] - $rows[0]['credit'];
        $closing = $s['closing'] ?? $rows[$n - 1]['balance'];
        $bal = array_column($rows, 'balance');
        $excluded = array_sum(array_map(fn($k) => $cat[$k]['credit'] ?? 0, self::NOT_INCOME));

        // Page subtotals differ from the full sum, so one matching line is enough, and a lone or "grand" total must match.
        $sum = [$dr, $cr]; sort($sum); $printed = $s['totals'] ?? []; $match = false; $wrong = null;
        foreach ($printed as $t) {
            $pair = [$t[0], $t[1]]; sort($pair);
            if ($pair === $sum) $match = true;
            elseif ($t[2] || count($printed) === 1) $wrong = $t;
        }

        $ordered = array_column($rows, 'date'); $sorted = $ordered; sort($sorted);
        return [
            'rows' => $rows, 'opening' => $opening, 'opening_stated' => $openingStated, 'closing' => $closing,
            'credits' => $cr, 'debits' => $dr, 'total_gap' => $closing - ($opening + $cr - $dr),
            'totals_wrong' => $match ? null : $wrong, 'totals_match' => $match,
            'breaks' => $breaks, 'duplicates' => $dups, 'out_of_order' => $ordered !== $sorted,
            'summary' => [
                'transactions' => $n, 'min_balance' => min($bal), 'max_balance' => max($bal),
                'avg_daily_balance' => self::averageDaily($rows), 'negative_balance_rows' => $neg,
                'credits_excluding_loans_refunds_transfers' => $cr - $excluded,
                'categories' => $cat, 'months' => $months, 'figures' => Figures::of($rows, $opening),
            ],
        ];
    }

    /** Marks regular payments as likely salary or likely EMI when the bank's text does not name them. The regularity is the reason, so both stay a guess. */
    private static function likely(array $rows): array
    {
        $pay = $emi = [];
        foreach ($rows as $i => $r) {
            $who = implode(' ', Rules::words($r['narration'])); $m = substr($r['date'], 0, 7);
            if ($who === '') continue;
            if ($r['category'] === 'other_credit' && !in_array($r['channel'], ['UPI', 'Cash', 'Cheque'], true) && !preg_match('/\brent\b|pension|dividend|matur/i', $r['narration'])) $pay[$who][] = $i;
            if (in_array($r['category'], ['other_debit', 'subscription'], true) && preg_match(Figures::MANDATE, $r['narration']) && preg_match('/\bfin(?:ance|serv|corp)|\bhfl\b|\bhousing\b|\blending\b/i', $r['narration']) && !preg_match('/mutual|insur|\blife\b|\bsip\b/i', $r['narration'])) $emi[$who][$m][] = $i;
        }
        foreach ($emi as $months) if (count($months) >= 2) foreach (array_merge(...array_values($months)) as $i) $rows[$i]['category'] = 'likely_emi';
        if (in_array('salary', array_column($rows, 'category'), true)) return $rows;
        // shortcut: 3 payments, 24 to 37 days apart, within 25% of the middle one; tune these on real statements
        $best = 0; $list = [];
        foreach ($pay as $in) {
            $sum = array_map(fn($i) => $rows[$i]['credit'], $in); sort($sum); $mid = $sum[intdiv(count($sum), 2)];
            $gaps = array_map(fn($a, $b) => (int)round(abs(strtotime($rows[$b]['date']) - strtotime($rows[$a]['date'])) / 86400), array_slice($in, 0, -1), array_slice($in, 1));
            if (count($in) >= 3 && min($gaps) >= 24 && max($gaps) <= 37 && ($mid - $sum[0]) * 4 <= $mid && (end($sum) - $mid) * 4 <= $mid && $mid > $best) [$best, $list] = [$mid, $in];
        }
        foreach ($list as $i) $rows[$i]['category'] = 'likely_salary';
        return $rows;
    }

    /** Average of end-of-day balances over every calendar day in the period. */
    public static function averageDaily(array $rows): int
    {
        $end = [];
        foreach ($rows as $r) $end[$r['date']] = $r['balance'];
        ksort($end);
        $dates = array_keys($end); $sum = 0; $days = 0;
        foreach ($dates as $i => $d) {
            $span = isset($dates[$i + 1]) ? (int)round((strtotime($dates[$i + 1]) - strtotime($d)) / 86400) : 1;
            $sum += $end[$d] * $span; $days += $span;
        }
        return intdiv($sum, $days);
    }

    private static function channel(string $t): string
    {
        if (preg_match('/(?<![A-Za-z])UPI(OUT|IN)(?![A-Za-z])/i', $t)) return 'UPI';
        foreach (['UPI', 'NEFT', 'RTGS', 'IMPS', 'NACH', 'ATM'] as $c) if (preg_match("/(?<![A-Za-z])$c(?![A-Za-z])/i", $t)) return $c;
        if (preg_match('/\b(chq|cheque|clg)\b/i', $t)) return 'Cheque';
        return preg_match('/\bcash\b/i', $t) ? 'Cash' : 'Other';
    }

    private static function category(array $r): string
    {
        $side = $r['credit'] > 0 ? 'credit' : 'debit';
        foreach (self::CATEGORY as [$name, $only, $re]) if ((!$only || $only === $side) && preg_match($re, $r['narration'])) return $name;
        if ($r['channel'] === 'UPI' && preg_match('/\/\s*(\d{4})$/', $r['narration'], $m)) {
            // No bank has confirmed what 0000 means, so the name says only what is printed.
            if ($m[1] === '0000') return 'upi_no_merchant_' . ($side === 'credit' ? 'in' : 'out');
            foreach (self::MCC as $name => $codes) if (in_array((int)$m[1], $codes, true)) return $name;
        }
        return "other_$side";
    }
}
