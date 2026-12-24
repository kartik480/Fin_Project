<?php
declare(strict_types=1);

final class Verification
{
    public const DIMENSIONS = ['malware_scan', 'document_integrity', 'format_recognition', 'extraction_quality', 'digital_signature', 'reconciliation', 'identity_consistency', 'account_ownership', 'source_authentication', 'official_confirmation', 'fraud_indicators', 'risk_assessment', 'human_review'];
    public const BASIS = ['consent' => 'Customer consent', 'contract' => 'Contract with the customer', 'legal_duty' => 'Legal duty'];
    public const CONFIDENCE = 'Confidence says how directly a finding was seen: high, medium or low. It is set for each rule and was not measured. It is not the chance that a statement is false.';
    /** Shown in place of a description that bin/purge.php removed. */
    public const REMOVED = 'Removed after the retention period';
    public const STATUSES = ['completed', 'pending_review', 'info_requested', 'escalated', 'accepted', 'rejected'];
    /** One headline for the document, worst first. The first status with a matching reason code wins. */
    public const FINAL = [
        'modification_confirmed' => ['The signed content is not what was signed.', ['SIGNED_CONTENT_CHANGED']],
        'digital_signature_invalid' => ['The digital signature itself is wrong.', ['SIGNATURE_INVALID']],
        'tampering_suspected' => ['There are signs of editing. This is a reason to investigate, not proof.', ['TEXT_OVERLAP', 'TEXT_OVERLAP_MORE', 'HIDDEN_TEXT', 'TEXT_COVERED', 'IMAGE_OVER_TEXT', 'PICTURE_DIFFERS', 'AMOUNT_FONT', 'AMOUNT_FONT_MORE', 'ADDED_AFTER_SIGNING', 'DIFFERS_FROM_EARLIER_FILE']],
        'financial_data_mismatch' => ['The figures do not add up.', ['BALANCE_BREAK', 'BALANCE_BREAK_MORE', 'CLOSING_MISMATCH', 'TOTALS_MISMATCH']],
        'review_required' => ['A check raised a warning that a person must look at.', []], // any other warning
        'unable_to_verify' => ['The file gives no way to check whether it was edited, or a part of it could not be checked.', ['CSV_NO_EVIDENCE', 'SCAN_READ', 'DETAILS_UNREAD', 'TEXT_UNREAD', 'PAGES_UNREAD', 'SIGNATURE_UNREAD']],
        'no_anomalies_detected' => ['No check raised a warning. This does not prove the document is genuine.', []],
    ];
    private const RANK = ['failed' => 6, 'warning' => 5, 'manual_review_required' => 4, 'inconclusive' => 3, 'source_unavailable' => 2, 'passed' => 1, 'not_checked' => 0, 'not_applicable' => 0];

    /**
     * Runs every check and saves the result in one transaction.
     * $who: tenant_id, created_by, api_key_id, actor. The PDF password is used once and never saved.
     */
    public static function create(array $who, array $file, array $meta, string $password, ?string $idem = null): string
    {
        $type = self::checkUpload($file);
        if ($meta['customer_ref'] === '') throw new StatementError('Enter your customer or loan reference.');
        if (!isset(self::BASIS[$meta['legal_basis']])) throw new StatementError('Choose the legal basis for processing this statement.');
        foreach (['customer_ref', 'consent_note'] as $k) if (self::looksLikeId($meta[$k])) throw new StatementError('This looks like an Aadhaar or PAN number. Use your own reference instead, such as LOAN-10422. If it is your own number, add letters in front.');
        if ($meta['consent_note'] === '') throw new StatementError('Enter the consent or contract record, such as a form number.');
        $tenant = (int)$who['tenant_id'];

        $path = $file['tmp_name'];
        $bytes = file_get_contents($path);
        $sha = hash('sha256', $bytes);
        $malware = self::malware($who, $sha, $bytes, $password); // before any other program opens the file
        $s = Statement::read($path, $type, $password);
        $unread = count($s['skipped']);
        if ($why = self::tooManyUnread($unread, $unread + count($s['rows']), $s['format'])) throw new StatementError($why);
        $a = Analyzer::analyse($s); $a['summary']['printed_period'] = $s['period'];
        $earlier = Db::one('SELECT reference, customer_ref FROM verifications WHERE tenant_id=? AND sha256=? ORDER BY id LIMIT 1', [$tenant, $sha]);
        $findings = self::findings($s, $a, $type === 'pdf' ? Forensics::pdf($path, $password) : null, $earlier, self::compare($tenant, $meta['customer_ref'], $s['account'], $s['format'], $sha, $a['rows']), self::shared($tenant, $meta['customer_ref'], $s['account'], $sha, $a));
        $findings[] = $malware;
        // A check that could not run is not a pass, so a person must look.
        $review = (bool)array_filter($findings, fn($f) => in_array($f[1], ['failed', 'warning', 'manual_review_required'], true) || in_array($f['code'], ['DETAILS_UNREAD', 'TEXT_UNREAD', 'PAGES_UNREAD', 'SIGNATURE_UNREAD', 'MALWARE_LOCKED'], true));
        $all = config('review_all') ?? true; // a clean result cannot rule out a perfect fake
        $findings[] = $review || $all
            ? ['code' => 'HUMAN_REVIEW', 'human_review', 'manual_review_required', 'none', 'high', 'Waiting for a reviewer', $review ? 'One or more checks raised a warning or could not run.' : 'No check raised a warning, but every case is reviewed by a person.', 'A person other than the one who uploaded it must decide.']
            : ['code' => 'HUMAN_REVIEW', 'human_review', 'not_applicable', 'none', 'high', 'No review needed', 'No check raised a warning.', 'You can still read the evidence before relying on it.'];

        $ref = 'FT-IN-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
        $stored = Vault::put($bytes, $ref);
        $db = Db::pdo();
        $db->beginTransaction();
        try {
            Db::lockTenant($tenant);
            $rows = $a['rows'];
            $id = Db::insert('verifications', [
                'tenant_id' => $tenant, 'reference' => $ref, 'customer_ref' => $meta['customer_ref'], 'legal_basis' => $meta['legal_basis'], 'consent_note' => $meta['consent_note'],
                'created_by' => $who['created_by'], 'api_key_id' => $who['api_key_id'], 'idempotency_key' => $idem, 'status' => $review || $all ? 'pending_review' : 'completed',
                'original_name' => clip(basename((string)$file['name']), 255), 'file_type' => $type, 'file_size' => strlen($bytes), 'sha256' => $sha, 'storage_name' => $stored,
                'bank_name' => $s['bank'], 'account_mask' => $s['account'], 'period_from' => min(array_column($rows, 'date')), 'period_to' => max(array_column($rows, 'date')),
                'opening_balance' => Money::dec($a['opening']), 'closing_balance' => Money::dec($a['closing']), 'total_credits' => Money::dec($a['credits']), 'total_debits' => Money::dec($a['debits']),
                'summary_json' => json_encode($a['summary']), 'created_at' => now(),
            ]);
            $st = $db->prepare('INSERT INTO statement_transactions (tenant_id,verification_id,seq,txn_date,narration_enc,debit,credit,balance,expected_balance,channel,category,page_no,source_line) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($rows as $i => $r) $st->execute([$tenant, $id, $i + 1, $r['date'], self::lockText($id, $i + 1, $r['narration']), Money::dec($r['debit']), Money::dec($r['credit']), Money::dec($r['balance']), Money::dec($r['expected']), $r['channel'], $r['category'], $r['page'], $r['line']]);
            foreach ($findings as $f) Db::insert('findings', ['tenant_id' => $tenant, 'verification_id' => $id, 'dimension' => $f[0], 'reason_code' => $f['code'], 'result' => $f[1], 'severity' => $f[2], 'confidence' => $f[3], 'title' => $f[4], 'evidence' => clip($f[5], 500), 'explanation' => $f[6], 'page_no' => $f[7] ?? null]);
            audit($tenant, $who['actor'], 'verification_created', $ref, "type=$type transactions=" . count($rows));
            self::seal($tenant, $id);
            $db->commit();
        } catch (Throwable $t) {
            $db->rollBack();
            Vault::delete($stored);
            throw $t;
        }
        return $ref;
    }

    /** The scan's finding. An infected file is refused, and only its hash and the threat's name are kept, in the audit log. */
    private static function malware(array $who, string $sha, string $bytes, string $password): array
    {
        if (!Malware::ready()) return ['code' => 'MALWARE_NOT_CHECKED', 'malware_scan', 'not_checked', 'none', 'high', 'Malware scan not checked', 'No scanner is set on this development PC.', 'A server refuses files without a scanner.'];
        if (($threat = Malware::threat($bytes)) !== null) {
            audit((int)$who['tenant_id'], $who['actor'], 'malware_refused', $sha, "threat=$threat");
            throw new StatementError("The malware scanner found a threat in this file ($threat), so it was refused. Nothing from the file was saved. Do not open it.");
        }
        // ClamAV cannot look inside a PDF that needs a password, and still answers OK.
        if ($password !== '' && str_contains($bytes, '/Encrypt')) return ['code' => 'MALWARE_LOCKED', 'malware_scan', 'inconclusive', 'none', 'high', 'Malware scan could not see inside', 'The file has a password. The scanner found no known threat in the parts it can read.', 'Open the original file with care.'];
        return ['code' => 'MALWARE_NOT_FOUND', 'malware_scan', 'passed', 'none', 'high', 'No known malware found', 'ClamAV checked the whole file before it was opened.', 'It knows only the threats on its list. This says nothing about whether the statement is genuine.'];
    }

    /** A PAN, or 12 digits that pass Aadhaar's checksum. */
    public static function looksLikeId(string $s): bool
    {
        if (preg_match('/(?<![A-Z0-9])[A-Z]{3}[ABCFGHJLPT][A-Z]\d{4}[A-Z](?![A-Z0-9])/i', $s)) return true;
        preg_match_all('/(?<![\w-])[2-9]\d{3}[ -]?\d{4}[ -]?\d{4}(?![\w])/', $s, $m);
        foreach ($m[0] as $n) {
            $c = 0; // Verhoeff checksum, worked in the dihedral group of order 10
            foreach (array_reverse(str_split(preg_replace('/\D/', '', $n))) as $i => $d) {
                $d = (int)$d;
                for ($j = 0; $j < $i % 8; $j++) $d = [1, 5, 7, 6, 2, 8, 3, 0, 9, 4][$d];
                $c = $c < 5 ? ($d < 5 ? ($c + $d) % 5 : 5 + ($c + $d) % 5) : ($d < 5 ? 5 + ($c - $d) % 5 : ($c - $d + 5) % 5);
            }
            if ($c === 0) return true;
        }
        return false;
    }

    /** Why a file with this many unread lines is refused, or null. */
    public static function tooManyUnread(int $unread, int $lines, string $format): ?string
    {
        // shortcut: one fixed limit for every bank and format, measure it on real files
        if ($unread * 10 <= $lines) return null;
        return "$unread of $lines transaction lines could not be read, so the results would be wrong. " . ($format === 'scan' ? Scan::ADVICE : 'Upload the original PDF or Excel file from the bank’s website or app.');
    }

    private static function checkUpload(array $f): string
    {
        if (is_array($f['error'] ?? null)) throw new StatementError('Send one file at a time.');
        $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) throw new StatementError('Choose a statement file.');
        $max = (int)config('max_upload_mb');
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || ($f['size'] ?? 0) > $max * 1048576) throw new StatementError("The file is too large. The limit is $max MB or lower if the server is set lower.");
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) && PHP_SAPI !== 'cli') throw new StatementError('The upload did not finish. Try again.');
        $start = file_get_contents($f['tmp_name'], false, null, 0, 4096);
        if (str_contains(substr($start, 0, 1024), '%PDF-')) return 'pdf';
        if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) === 'csv' && $start !== '' && !str_contains($start, "\0")) return 'csv';
        if (str_starts_with($start, "PK\x03\x04") && strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) === 'xlsx') return 'xlsx';
        if (str_starts_with($start, "\xFF\xD8\xFF")) return 'jpg';
        if (str_starts_with($start, "\x89PNG\r\n\x1a\n")) return 'png';
        if (str_starts_with($start, "\xD0\xCF\x11\xE0")) throw new StatementError('This is an older Excel file or has a password. Open it in Excel and save it as .xlsx without a password.');
        // Some banks name a plain text table .xls.
        if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) === 'xls' && $start !== '' && !str_contains($start, "\0")) return preg_match('/^\W*</', $start) ? throw new StatementError('This Excel file is really a web page. Open it in Excel and save it as .xlsx.') : 'csv';
        throw new StatementError('Upload a PDF, CSV, Excel (.xlsx, or .xls saved as text), JPG or PNG statement.');
    }

    private static function findings(array $s, array $a, ?array $forensic, ?array $earlier, ?array $compared, ?array $shared = null): array
    {
        $rows = $a['rows']; [$kind, $a_kind] = $s['format'] === 'csv' ? ['CSV', 'a CSV'] : ['Excel', 'an Excel file'];
        if (isset($s['scan'])) {
            $c = $s['scan'];
            // Text checks find nothing in a picture, so their "no signs" must not be shown as a pass.
            $f = array_values(array_filter($forensic ?? [['code' => 'NOT_SIGNED', 'digital_signature', 'not_applicable', 'none', 'high', 'A picture has no signature to check', 'The file is not a PDF.', 'Signature checks apply to PDF only.']], fn($x) => $x['code'] !== 'NO_EDITING_SIGNS'));
            $f[] = ['code' => 'NOT_CHECKED', 'document_integrity', 'not_checked', 'none', 'high', 'Picture not checked for editing', 'No image check exists yet.', 'A changed figure in a scan would only show if the balances break.'];
            $f[] = ['code' => 'SCAN_READ', 'extraction_quality', 'manual_review_required', 'none', 'high', 'Read from a scan or photo', "{$c['words']} words on {$c['pages']} page(s). Lowest confidence {$c['lowest']}%, average {$c['average']}%.", 'Text recognition can misread a digit, and no figure is corrected. Compare the figures with the page. The picture itself was not checked for editing.'];
            foreach ($c['unsure'] as $page => $list) foreach (array_chunk($list, 15) as $some) $f[] = ['code' => 'SCAN_AMOUNT_UNSURE', 'extraction_quality', 'warning', 'medium', 'high', count($some) . ' amount(s) read with low confidence', implode('; ', array_map(fn($x) => clip($x, 30), $some)), 'Compare each one with the page. They were used exactly as read.', $page];
        } else $f = $forensic ?? [
            ['code' => 'CSV_NO_EVIDENCE', 'document_integrity', 'manual_review_required', 'none', 'high', "$kind has no tamper evidence", $s['format'] === 'csv' ? 'The file is plain text.' : 'The file is a spreadsheet.', "Anyone can edit $a_kind without a trace. Use the bank PDF when the source matters."],
            ['code' => 'NOT_SIGNED', 'digital_signature', 'not_applicable', 'none', 'high', "$kind has no signature to check", 'The file is not a PDF.', 'Signature checks apply to PDF only.'],
        ];
        $f[] = $s['bank']
            ? ['code' => 'BANK_NAMED', 'format_recognition', 'passed', 'none', 'medium', 'Statement names ' . $s['bank'], 'Found by ' . $s['basis'] . '.', 'This is what the document says. It is not confirmed with the bank.']
            : ['code' => 'BANK_UNKNOWN', 'format_recognition', 'inconclusive', 'low', 'high', 'Bank not recognised', 'No known IFSC code or bank name in the heading.', 'Rows were still read using the column headings.'];

        $n = count($rows); $sk = count($s['skipped']);
        $list = implode(', ', array_slice($s['skipped'], 0, 8));
        if ($sk) $f[] = ['code' => 'ROWS_UNREAD', 'extraction_quality', 'warning', 'medium', 'high', "$sk line(s) could not be read", "Read $n transactions. Unread: " . (['csv' => 'line ', 'xlsx' => 'row '][$s['format']] ?? '') . $list, 'Totals may be incomplete. Compare these lines with the document.'];
        elseif ($s['inferred']) $f[] = ['code' => 'COLUMNS_INFERRED', 'extraction_quality', 'warning', 'low', 'medium', 'Debit and credit columns not found', "Direction of {$s['inferred']} transactions was taken from the balance change.", 'Amounts are as printed. Only the direction is worked out.'];
        else $f[] = ['code' => 'ROWS_READ', 'extraction_quality', 'passed', 'none', 'medium', "$n transactions read", 'Every dated line with amounts was read.', 'Check the count against the document if it matters.'];

        foreach (array_slice($a['breaks'], 0, 25) as $i) {
            $r = $rows[$i];
            $f[] = ['code' => 'BALANCE_BREAK', 'reconciliation', 'failed', 'high', 'high', 'Balance does not follow at transaction ' . ($i + 1),
                day($r['date']) . ': expected ' . Money::show($r['expected']) . ', printed ' . Money::show($r['balance']) . ', difference ' . Money::show($r['balance'] - $r['expected']) . '.',
                'A changed figure, a missing row, wrong order or a reading error can cause this.', $r['page']];
        }
        if (count($a['breaks']) > 25) $f[] = ['code' => 'BALANCE_BREAK_MORE', 'reconciliation', 'failed', 'high', 'high', 'More balance breaks', count($a['breaks']) . ' breaks in total; the first 25 are listed.', 'Many breaks usually mean the layout was misread.'];
        if ($a['total_gap'] !== 0 && !$a['breaks']) $f[] = ['code' => 'CLOSING_MISMATCH', 'reconciliation', 'failed', 'high', 'high', 'Closing balance does not match', 'Difference ' . Money::show($a['total_gap']) . '.', 'Opening plus credits minus debits should equal closing.'];
        if ($a['totals_wrong']) $f[] = ['code' => 'TOTALS_MISMATCH', 'reconciliation', 'failed', 'high', 'high', 'Printed totals do not match the transactions', 'Printed: ' . Money::show($a['totals_wrong'][0]) . ' and ' . Money::show($a['totals_wrong'][1]) . '. Added up: debits ' . Money::show($a['debits']) . ', credits ' . Money::show($a['credits']) . '.', 'Amounts may have been changed without changing the totals. A line that was not read can also cause this.'];
        if (!$a['breaks'] && $a['total_gap'] === 0) $f[] = $a['opening_stated']
            ? ['code' => 'BALANCES_FOLLOW', 'reconciliation', 'passed', 'none', 'high', 'Every balance follows', Money::show($a['opening']) . ' + ' . Money::show($a['credits']) . ' − ' . Money::show($a['debits']) . ' = ' . Money::show($a['closing']) . ($a['totals_match'] ? '. The printed totals match too.' : ''), 'The arithmetic holds. A false statement can also add up.']
            : ['code' => 'BALANCES_FOLLOW', 'reconciliation', 'passed', 'none', 'medium', 'Balances follow from the first row', 'No opening balance is printed, so it was worked out from transaction 1.', 'The first transaction itself could not be checked.'];
        if ($a['out_of_order']) $f[] = ['code' => 'DATES_OUT_OF_ORDER', 'reconciliation', 'warning', 'low', 'high', 'Dates are out of order', 'At least one date is earlier than the one above it.', 'Some banks print by value date. Check the sequence.'];

        $f[] = self::period($s['period'] ?? null, array_column($rows, 'date'));

        $before = count($f);
        $late = array_filter($rows, fn($r) => $r['date'] > gmdate('Y-m-d', time() + 86400));
        if ($late) $f[] = ['code' => 'FUTURE_DATE', 'fraud_indicators', 'warning', 'high', 'high', count($late) . ' transaction(s) dated in the future', 'First: transaction ' . (array_key_first($late) + 1) . ', ' . day($late[array_key_first($late)]['date']) . '.', 'A statement cannot list payments that have not happened. A date read in the wrong order can also cause this.', $late[array_key_first($late)]['page']];
        if ($earlier) $f[] = ['code' => 'REPEAT_FILE', 'fraud_indicators', 'warning', 'medium', 'high', 'Same file submitted before', "Matches {$earlier['reference']} (customer reference {$earlier['customer_ref']}).", 'It may be a repeat upload, or one statement used for two customers.'];
        if ($compared) $f[] = $compared;
        if ($shared) $f[] = $shared;
        foreach (array_slice($a['duplicates'], 0, 10) as [$x, $y]) $f[] = ['code' => 'DUPLICATE_ROW', 'fraud_indicators', 'warning', 'low', 'medium', 'Possible duplicate transaction', 'Transactions ' . ($x + 1) . ' and ' . ($y + 1) . ' have the same date, amount and description.', 'Two equal payments on one day can be real.', $rows[$y]['page']];
        $patterns = Rules::check($a); $f = [...$f, ...array_filter($patterns, fn($x) => $x[1] === 'warning')];
        if (count($f) === $before) $f[] = ['code' => 'NO_INDICATORS', 'fraud_indicators', 'passed', 'none', 'low', 'No indicators from the current rules', 'Checked repeat files, future dates, duplicate rows, returned payments, negative balance, cash, round trips, sudden credits, salary changes and descriptions.', 'The limits are not yet measured on real statements. Absence of a flag is not proof.'];
        $f = [...$f, ...array_filter($patterns, fn($x) => $x[1] === 'not_checked')];

        foreach (['identity_consistency' => 'Identity', 'account_ownership' => 'Account ownership', 'source_authentication' => 'Source login', 'official_confirmation' => 'Bank confirmation', 'risk_assessment' => 'Risk score'] as $d => $label)
            $f[] = ['code' => 'NOT_CHECKED', $d, 'not_checked', 'none', 'high', "$label not checked", 'No authorised provider is connected.', 'This needs a contract with a permitted provider.'];
        return $f;
    }

    /** Compares the printed period with the first and last transaction. */
    private static function period(?array $p, array $dates): array
    {
        if (!$p) return ['code' => 'PERIOD_NOT_FOUND', 'reconciliation', 'not_checked', 'none', 'high', 'Printed period not found', 'No start and end date were found above the transactions.', 'Compare the period on the page with the first and last transaction.'];
        [$from, $to] = $p; $first = min($dates); $last = max($dates); $printed = 'Printed: ' . day($from) . ' to ' . day($to) . '. Transactions: ' . day($first) . ' to ' . day($last) . '.';
        $out = count(array_filter($dates, fn($d) => $d < $from || $d > $to));
        if ($out) return ['code' => 'OUTSIDE_PERIOD', 'reconciliation', 'warning', 'medium', 'high', 'Transactions outside the printed period', "$printed $out transaction(s) are outside.", 'The period or a date may have been changed, or a date was misread.'];
        $days = fn(string $a, string $b) => (int)round((strtotime($b) - strtotime($a)) / 86400); $gap = max($days($from, $first), $days($last, $to));
        // shortcut: 31 days for every account, measure it on real statements
        if ($gap > 31) return ['code' => 'PERIOD_GAP', 'reconciliation', 'warning', 'medium', 'medium', 'Part of the printed period has no transactions', "$printed No transactions for $gap days at one end.", 'Pages may be missing or the period may have been changed. A little-used account can also cause this.'];
        return ['code' => 'PERIOD_COVERED', 'reconciliation', 'passed', 'none', 'medium', 'Transactions fit the printed period', $printed, 'Both come from the document. A gap in the middle is not checked.'];
    }

    /** Looks for the same transactions in another customer's case. Date, amount and running balance together hardly ever repeat by chance. */
    private static function shared(int $tenant, string $customer, ?string $account, string $sha, array $a): ?array
    {
        $key = fn(string $d, int ...$m) => $d . '|' . implode('|', $m); $dates = array_column($a['rows'], 'date'); $n = count($a['rows']);
        $mine = array_fill_keys(array_map(fn($r) => $key($r['date'], $r['debit'], $r['credit'], $r['balance']), $a['rows']), true);
        // One equal figure is enough to look closer, because a name, account number or salary may have been changed. Zero is too common.
        $fig = array_map(fn($k) => $a[$k] ? Money::dec($a[$k]) : null, ['opening', 'closing', 'debits', 'credits']); $best = 0;
        // shortcut: the 20 newest candidates, add an index on date, amount and balance when an organisation has many thousands of cases
        foreach (Db::all('SELECT id, tenant_id, reference, customer_ref, account_mask FROM verifications WHERE tenant_id=? AND customer_ref<>? AND sha256<>? AND period_from<=? AND period_to>=? AND (account_mask=? OR opening_balance=? OR closing_balance=? OR total_debits=? OR total_credits=?) ORDER BY id DESC LIMIT 20', [$tenant, $customer, $sha, max($dates), min($dates), $account, ...$fig]) as $c) {
            $theirs = array_fill_keys(array_map(fn($t) => $key($t['txn_date'], ...array_map(fn($k) => Money::parse((string)$t[$k]), ['debit', 'credit', 'balance'])), Db::all('SELECT txn_date, debit, credit, balance FROM statement_transactions WHERE tenant_id=? AND verification_id=?', [$tenant, $c['id']])), true);
            if (($same = count(array_intersect_key($mine, $theirs))) > $best) { $best = $same; $v = $c; }
        }
        if ($best < 3) return null;
        $other = $account && $v['account_mask'] && $account !== $v['account_mask'];
        return ['code' => 'SAME_ROWS_OTHER_CUSTOMER', 'fraud_indicators', 'warning', $other ? 'high' : 'medium', 'high', 'Same transactions in another customer’s case', "$best of $n transactions have the same date, amount and balance as {$v['reference']} (customer reference {$v['customer_ref']})." . ($other ? ' The account numbers differ.' : ''),
            'One statement may have been used for two people. A joint account or a second application by the same person can also cause this.'];
    }

    /** Compares the rows with this customer's last different file for the same account, where the dates overlap. */
    private static function compare(int $tenant, string $customer, ?string $account, string $type, string $sha, array $rows): ?array
    {
        $dates = array_column($rows, 'date'); $from = min($dates); $to = max($dates);
        $v = $account ? Db::one('SELECT id, tenant_id, reference, file_type, period_from, period_to FROM verifications WHERE tenant_id=? AND customer_ref=? AND account_mask=? AND sha256<>? AND period_from<=? AND period_to>=? ORDER BY id DESC LIMIT 1', [$tenant, $customer, $account, $sha, $to, $from]) : null;
        if (!$v) return null;
        $scan = $type === 'scan' || Db::one("SELECT id FROM findings WHERE tenant_id=? AND verification_id=? AND reason_code='SCAN_READ' LIMIT 1", [$tenant, $v['id']]);
        // A file may start or stop part way through a day, so an edge day counts only when both files share it.
        $lo = max($from, $v['period_from']); $hi = min($to, $v['period_to']);
        $in = fn(string $d) => $d > $lo && $d < $hi || $d === $lo && $from === $v['period_from'] || $d === $hi && $to === $v['period_to'];
        $stored = self::transactions($v); $noText = in_array(null, array_column($stored, 'narration'), true);
        $keep = function (array $list) use ($in, $v, $type, $scan, $noText): array {
            $r = []; $seen = [];
            foreach ($list as [$no, $date, $text, $debit, $credit, $balance, $page]) if ($in($date)) {
                $x = ['debit' => $debit, 'credit' => $credit, 'balance' => $balance];
                if ($v['file_type'] === $type && !$scan && !$noText) $x['description'] = preg_replace('/\s+/', '', $text); // PDF and CSV word these differently
                $k = $date . json_encode($x); $n = $seen[$k] = ($seen[$k] ?? 0) + 1;
                $r["$k#$n"] = [$no, $x, $page];
            }
            return $r;
        };
        $new = []; foreach ($rows as $i => $r) $new[] = [$i + 1, $r['date'], $r['narration'], Money::show($r['debit']), Money::show($r['credit']), Money::show($r['balance']), $r['page']];
        $old = array_map(fn($t) => [(int)$t['seq'], $t['txn_date'], $t['narration'], Money::rupees($t['debit']), Money::rupees($t['credit']), Money::rupees($t['balance']), null], $stored);
        $less = $noText ? ' The descriptions of the earlier file were removed after the retention period, so only dates, amounts and balances were compared.' : '';
        $new = $keep($new); $old = $keep($old);
        $added = array_values(array_diff_key($new, $old)); $gone = array_values(array_diff_key($old, $new));
        if (!$new && !$old) return null;
        if (!$added && !$gone) return ['code' => 'MATCHES_EARLIER_FILE', 'fraud_indicators', 'passed', 'none', 'medium', 'Same transactions as an earlier file', count($new) . " transactions match {$v['reference']} on the dates both files cover.", 'Both files came from an upload, so this does not confirm either with the bank.' . $less];
        $say = count($added) . " transaction(s) here are not in {$v['reference']}, and " . count($gone) . ' there are not here.';
        if ($added && $gone) {
            [$no, $x] = $added[0]; [$was, $y] = $gone[0];
            $say .= " First: transaction $no here, $was there";
            foreach ($x as $k => $val) if ($val !== $y[$k]) $say .= $k === 'description' ? '; description differs' : "; $k $val here, {$y[$k]} there";
            $say .= '.';
        }
        return ['code' => 'DIFFERS_FROM_EARLIER_FILE', 'fraud_indicators', 'warning', 'high', 'high', 'Differs from an earlier file for this account', $say, 'At least one of the two files may have been changed. This does not show which. A later download can also include corrected or late entries.' . ($scan ? ' One of them is a scan, so a misread figure can also cause this.' : '') . $less, $added[0][2] ?? null];
    }

    public static function find(int $tenant, string $ref): ?array { return Db::one('SELECT v.*, u.name AS maker FROM verifications v LEFT JOIN users u ON u.id=v.created_by WHERE v.tenant_id=? AND v.reference=?', [$tenant, $ref]); }

    /** Runs $use on a short-lived readable copy of the stored PDF. */
    public static function withFile(array $v, callable $use): mixed
    {
        if ($v['file_type'] !== 'pdf') fail(404, 'No pages', 'Only a PDF has pages to show.');
        if (!$v['storage_name']) fail(410, 'Document deleted', 'The file was removed under the retention policy. The results are still here.');
        $tmp = tempnam(sys_get_temp_dir(), 'ft');
        try { file_put_contents($tmp, Vault::get($v['storage_name'], $v['reference'])); return $use($tmp); }
        finally { unlink($tmp); }
    }

    /** Worst first. */
    public static function findingsFor(array $v): array
    {
        $f = Db::all('SELECT dimension,reason_code,result,severity,confidence,page_no,title,evidence,explanation FROM findings WHERE tenant_id=? AND verification_id=? ORDER BY id', [$v['tenant_id'], $v['id']]);
        foreach ($f as $i => &$x) $x = ['evidence_id' => sprintf('%s-E%02d', $v['reference'], $i + 1)] + $x; // saved order never changes
        unset($x);
        usort($f, fn($a, $b) => self::RANK[$b['result']] <=> self::RANK[$a['result']]);
        return $f;
    }
    /** The description is null when it was removed. */
    public static function transactions(array $v): array
    {
        $t = Db::all('SELECT * FROM statement_transactions WHERE tenant_id=? AND verification_id=? ORDER BY seq', [$v['tenant_id'], $v['id']]);
        foreach ($t as &$r) { $r['narration'] = self::openText($r); unset($r['narration_enc']); }
        return $t;
    }
    /** The case and row are part of the seal, so an encrypted description cannot be moved to another row. */
    public static function lockText(int $case, int $seq, string $text): string { return base64_encode(Vault::encrypt($text, 'descriptions', "txn:$case:$seq")); }
    public static function openText(array $row): ?string
    {
        // A row from before migration 001 is readable until bin/encrypt-descriptions.php has reached it.
        return isset($row['narration_enc']) ? Vault::decrypt(base64_decode($row['narration_enc']), 'descriptions', "txn:{$row['verification_id']}:{$row['seq']}") : $row['narration'];
    }
    /** Findings no longer quote words from the page. This hides them in older findings too. */
    public static function withoutQuotes(string $code, string $evidence): string
    {
        return match ($code) {
            'TEXT_OVERLAP' => preg_replace_callback('/^(".*") and (".*") share one place/su', fn($m) => Forensics::quote($m[1]) . ' and ' . Forensics::quote($m[2]) . ' share one place', $evidence),
            'SCAN_AMOUNT_UNSURE' => Scan::figure($evidence),
            default => $evidence,
        };
    }
    /** The final decision, if there is one. */
    public static function lastReview(array $v): ?array { return Db::one('SELECT r.*, u.name AS reviewer FROM reviews r JOIN users u ON u.id=r.reviewer_id WHERE r.tenant_id=? AND r.verification_id=? AND r.decision IN (\'accepted\',\'rejected\') ORDER BY r.id DESC LIMIT 1', [$v['tenant_id'], $v['id']]); }

    /** Worst result in each dimension. */
    public static function results(array $findings): array
    {
        $r = array_fill_keys(self::DIMENSIONS, 'not_checked'); $seen = [];
        foreach ($findings as $f) {
            $d = $f['dimension'];
            if (!isset($seen[$d]) || self::RANK[$f['result']] > self::RANK[$r[$d]]) $r[$d] = $f['result'];
            $seen[$d] = true;
        }
        return $r;
    }

    /** A key of FINAL, or null for a case saved before reason codes existed. */
    public static function finalStatus(array $findings): ?string
    {
        $codes = array_column($findings, 'reason_code');
        if (!$codes || in_array(null, $codes, true)) return null;
        $warned = array_filter($findings, fn($f) => in_array($f['result'], ['failed', 'warning'], true));
        foreach (self::FINAL as $status => [, $match]) if (array_intersect($match, $codes) || $status === 'review_required' && $warned) return $status;
        return 'no_anomalies_detected';
    }

    /** Every review step so far, oldest first. */
    public static function history(array $v): array { return Db::all('SELECT r.*, u.name AS reviewer FROM reviews r JOIN users u ON u.id=r.reviewer_id WHERE r.tenant_id=? AND r.verification_id=? ORDER BY r.id', [$v['tenant_id'], $v['id']]); }

    /** Maker-checker: the steps this user may take on this case now. Nobody decides a case they uploaded, replied to or escalated. */
    public static function steps(array $user, array $v): array
    {
        $own = $v['created_by'] !== null && $v['created_by'] == $user['id']; $admin = $user['role'] === 'admin';
        if ($v['status'] === 'info_requested') {
            // An admin can reply for an uploader who has left, so the case does not get stuck.
            $may = $own || $v['created_by'] === null || $admin && !Db::one('SELECT id FROM users WHERE id=? AND is_active=1', [$v['created_by']]);
            return $may && in_array($user['role'], ['admin', 'officer'], true) ? ['answered'] : [];
        }
        if ($own || !($admin || $user['role'] === 'reviewer' && $v['status'] === 'pending_review') || !in_array($v['status'], ['pending_review', 'escalated'], true)) return [];
        if (Db::one("SELECT id FROM reviews WHERE tenant_id=? AND verification_id=? AND reviewer_id=? AND decision IN ('answered','escalated')", [$v['tenant_id'], $v['id'], $user['id']])) return [];
        return $v['status'] === 'escalated' ? ['accepted', 'rejected'] : ['accepted', 'rejected', 'returned', 'escalated'];
    }

    public static function decide(array $user, array $v, string $decision, string $note): void
    {
        [$status, $result, $title] = [
            'accepted' => ['accepted', 'passed', 'Reviewer accepted this case'],
            'rejected' => ['rejected', 'failed', 'Reviewer rejected this case'],
            'returned' => ['info_requested', 'manual_review_required', 'Reviewer asked for information'],
            'answered' => ['pending_review', 'manual_review_required', 'Information given, waiting for a reviewer'],
            'escalated' => ['escalated', 'manual_review_required', 'Escalated to an admin'],
        ][$decision] ?? throw new StatementError('Choose one of the listed steps.');
        if (mb_strlen($note) < 5) throw new StatementError('Write a short reason.');
        $db = Db::pdo();
        $db->beginTransaction();
        try {
            Db::lockTenant((int)$user['tenant_id']);
            // Matching the old status stops two people from deciding at the same moment.
            $ok = in_array($decision, self::steps($user, $v), true) && Db::q('UPDATE verifications SET status=? WHERE tenant_id=? AND id=? AND status=?', [$status, $user['tenant_id'], $v['id'], $v['status']])->rowCount() === 1;
            if (!$ok) throw new StatementError('You cannot take this step. You uploaded it yourself, already acted on it, need another role, or it is already decided.');
            Db::insert('reviews', ['tenant_id' => $user['tenant_id'], 'verification_id' => $v['id'], 'reviewer_id' => $user['id'], 'decision' => $decision, 'note' => $note, 'created_at' => now()]);
            Db::q("UPDATE findings SET result=?, title=?, evidence=?, explanation=? WHERE tenant_id=? AND verification_id=? AND dimension='human_review'",
                [$result, $title, clip(rtrim($note, '.') . '.', 500), 'By ' . $user['name'] . '.', $user['tenant_id'], $v['id']]);
            audit((int)$user['tenant_id'], $user['email'], "review_$decision", $v['reference']);
            self::seal((int)$user['tenant_id'], (int)$v['id']);
            $db->commit();
        } catch (Throwable $t) { $db->rollBack(); throw $t; }
    }

    /** What the API returns and what each report version freezes. */
    public static function snapshot(array $v): array
    {
        $f = self::findingsFor($v); $rv = self::lastReview($v); $sum = json_decode((string)$v['summary_json'], true); $fig = $sum['figures'] ?? null; $p = $sum['printed_period'] ?? null;
        return [
            'reference' => $v['reference'], 'division' => 'YEEDI FINTRUST INDIA', 'service' => 'bank_statement', 'customer_ref' => $v['customer_ref'], 'status' => $v['status'],
            'created_at' => $v['created_at'] . ' UTC', 'document_sha256' => $v['sha256'], 'file_type' => $v['file_type'],
            'bank_name' => $v['bank_name'], 'account' => $v['account_mask'], 'period_from' => $v['period_from'], 'period_to' => $v['period_to'], 'printed_period' => $p ? ['from' => $p[0], 'to' => $p[1]] : null, 'currency' => 'INR',
            'opening_balance' => Money::dec(Money::parse((string)$v['opening_balance'])), 'total_credits' => Money::dec(Money::parse((string)$v['total_credits'])),
            'total_debits' => Money::dec(Money::parse((string)$v['total_debits'])), 'closing_balance' => Money::dec(Money::parse((string)$v['closing_balance'])),
            'final_status' => self::finalStatus($f), 'results' => self::results($f), 'findings' => $f,
            'review' => $rv ? ['decision' => $rv['decision'], 'reviewer' => $rv['reviewer'], 'note' => $rv['note'], 'at' => $rv['created_at'] . ' UTC'] : null,
            // The method is saved with each result, so a sealed report still explains itself after the program changes.
            'monthly_figures' => $fig ? ['in_doubt' => self::figuresInDoubt($f), 'full_months' => $fig['full_months'],
                'figures' => array_map(fn($x) => array_combine(['name', 'result', 'method'], $x), Figures::table($fig))] : null,
        ];
    }

    /** Signs of editing, sums that fail, or unread text make every monthly figure doubtful. */
    public static function figuresInDoubt(array $findings): bool
    {
        return in_array(self::finalStatus($findings), ['modification_confirmed', 'digital_signature_invalid', 'tampering_suspected', 'financial_data_mismatch'], true)
            || array_intersect(array_column($findings, 'reason_code'), ['ROWS_UNREAD', 'FUTURE_DATE', 'SCAN_AMOUNT_UNSURE']);
    }

    private static function seal(int $tenant, int $id): void
    {
        $v = Db::one('SELECT * FROM verifications WHERE tenant_id=? AND id=?', [$tenant, $id]);
        $ver = (int)Db::one('SELECT COALESCE(MAX(version_no),0)+1 n FROM reports WHERE verification_id=?', [$id])['n']; $now = now();
        $json = json_encode(['report_id' => "{$v['reference']}-V$ver", 'report_made_at' => "$now UTC"] + self::snapshot($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        Db::insert('reports', ['tenant_id' => $tenant, 'verification_id' => $id, 'version_no' => $ver, 'snapshot_json' => $json, 'seal' => self::sealOf($json, $ver), 'created_at' => $now]);
    }

    public static function sealOf(string $json, int $ver): string { return hash_hmac('sha256', "$ver|$json", Vault::key('reports')); }
    public static function report(array $v): array { return Db::one('SELECT * FROM reports WHERE tenant_id=? AND verification_id=? ORDER BY version_no DESC LIMIT 1', [$v['tenant_id'], $v['id']]); }

    /** Public report check, by report ID or by reference alone. Returns only what the holder of the report already has on paper. */
    public static function checkReport(string $ref, string $code): ?array
    {
        $code = strtolower(preg_replace('/[^a-f0-9]/i', '', $code));
        if (strlen($code) !== 24) return null;
        preg_match('/^(.*?)(?:-V(\d+))?$/', strtoupper($ref), $m); // a report ID is the reference and the version
        foreach (Db::all('SELECT r.* FROM reports r JOIN verifications v ON v.id=r.verification_id WHERE v.reference=? ORDER BY r.version_no DESC', [$m[1]]) as $i => $r) {
            if (($m[2] ?? '') !== '' && (int)$m[2] !== (int)$r['version_no']) continue;
            if (hash_equals(substr($r['seal'], 0, 24), $code) && hash_equals($r['seal'], self::sealOf($r['snapshot_json'], (int)$r['version_no'])))
                return ['latest' => $i === 0, 'version' => $r['version_no'], 'data' => json_decode($r['snapshot_json'], true)];
        }
        return null;
    }

    public static function code(string $seal): string { return strtoupper(implode('-', str_split(substr($seal, 0, 24), 6))); }
}
