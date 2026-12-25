<?php
declare(strict_types=1);

/** One bank account check: consent, level, status, review and sealed report. It never says anything about a statement. */
final class AccountCheck
{
    public const LEVELS = [1 => 'FORMAT_VALIDATED', 2 => 'BANK_IDENTIFIED', 3 => 'ACCOUNT_VERIFIED', 4 => 'OWNERSHIP_VERIFIED', 5 => 'NAME_MATCHED'];
    public const METHODS = ['penny_drop' => 'Penny Drop', 'penniless' => 'Penniless', 'reverse_penny_drop' => 'Reverse Penny Drop', 'bank_api' => 'Bank API', 'open_banking' => 'Open Banking'];
    public const REVIEWABLE = ['PARTIAL_MATCH', 'MISMATCH', 'MANUAL_REVIEW'];
    public const LIMITS = 'A right format does not show that an account exists. An existing account does not show who owns it. This check says nothing about whether a bank statement or any transaction in it is genuine.';
    public const BULK_MAX = 500;
    public const STATUSES = ['PENDING', 'CONSENT_REQUIRED', 'CONSENT_GRANTED', 'PROCESSING', 'FORMAT_VALIDATED', 'BANK_IDENTIFIED', 'ACCOUNT_VERIFIED', 'OWNERSHIP_VERIFIED', 'NAME_MATCHED', 'PARTIAL_MATCH', 'MISMATCH', 'FAILED', 'PROVIDER_UNAVAILABLE', 'EXPIRED', 'REVOKED', 'MANUAL_REVIEW'];
    public const TEST = 'TEST ONLY: the answer came from a test system, not from a bank.';
    /** What may be recorded. "holder" is the provider's own yes or no about the person; "name" is our comparison with the name it returned. */
    private const EVIDENCE = [
        'format' => ['passed', 'failed', 'not_checked'], 'bank' => ['passed', 'failed', 'not_checked'],
        'account' => ['exists', 'not_found', 'unavailable'], 'holder' => [true, false], 'name' => ['exact', 'normalised', 'partial', 'mismatch', 'review'],
    ];

    /** Colour of a status. Levels 1 and 2 are not green, because they do not show that an account exists. */
    public static function tone(string $status): string
    {
        return match ($status) { 'ACCOUNT_VERIFIED', 'OWNERSHIP_VERIFIED', 'NAME_MATCHED' => 't-passed', 'MISMATCH', 'FAILED' => 't-failed', 'PARTIAL_MATCH', 'MANUAL_REVIEW', 'CONSENT_REQUIRED', 'EXPIRED' => 't-warning', default => 't-not_checked' };
    }

    /** The highest level reached and the status. A level counts only when every level below it is reached. */
    public static function level(array $e): array
    {
        $format = $e['format'] ?? 'not_checked'; $bank = $e['bank'] ?? 'not_checked'; $account = $e['account'] ?? null; $name = $e['name'] ?? null; $holder = $e['holder'] ?? null;
        if ($format !== 'passed') return [0, $format === 'failed' ? 'FAILED' : 'PENDING'];
        $level = $bank === 'passed' ? 2 : 1;
        if ($bank === 'failed' || $account === 'not_found') return [$level, 'FAILED'];
        if ($account === 'unavailable') return [$level, 'PROVIDER_UNAVAILABLE'];
        if ($account === 'exists') {
            if ($level === 2) $level = 3;
            if ($name === 'mismatch' || $holder === false) return [$level, 'MISMATCH'];
            if ($name === 'partial') return [$level, 'PARTIAL_MATCH'];
            if ($name === 'review') return [$level, 'MANUAL_REVIEW'];
            if ($level === 3 && $name !== null) $level = 5;
            elseif ($level === 3 && $holder === true) $level = 4;
        }
        return [$level, self::LEVELS[$level]];
    }

    /** The five questions, each with its own answer. */
    public static function steps(array $e): array
    {
        $name = $e['name'] ?? null; $holder = $e['holder'] ?? null;
        return [
            'identifier_validation' => $e['format'] ?? 'not_checked',
            'bank_identification' => $e['bank'] ?? 'not_checked',
            'account_existence' => match ($e['account'] ?? null) { 'exists' => 'passed', 'not_found' => 'failed', default => 'not_checked' },
            'account_ownership' => match (true) {
                $name === 'mismatch' || $holder === false => 'failed',
                in_array($name, ['partial', 'review'], true) => 'manual_review_required',
                in_array($name, ['exact', 'normalised'], true) || $holder === true => 'passed',
                default => 'not_checked',
            },
            'name_matching' => $name ?? 'not_checked',
        ];
    }

    /** The input in its saved form, or a StatementError that says what to correct. */
    public static function clean(int $tenant, array $in): array
    {
        $case = null;
        $number = strtoupper(preg_replace('/[\s-]/', '', $in['number'] ?? '')); $code = strtoupper(preg_replace('/[\s-]/', '', $in['identifier'] ?? ''));
        $holder = trim($in['holder'] ?? ''); $customer = trim($in['customer_ref'] ?? ''); $method = ($in['method'] ?? '') ?: null;
        if ($customer === '' || mb_strlen($customer) > 80) throw new StatementError('Enter your customer or loan reference, at most 80 characters.');
        if (Verification::looksLikeId($customer)) throw new StatementError('This looks like an Aadhaar or PAN number. Use your own reference instead, such as LOAN-10422.');
        if (!Db::one('SELECT code FROM countries WHERE code=? AND is_active=1', [strtoupper($in['country'] ?? '')])) throw new StatementError('Choose a country from the list.');
        if (!preg_match('/^[A-Z0-9]{4,34}$/', $number)) throw new StatementError('Enter the account number: 4 to 34 letters and digits.');
        if (!preg_match('/^[A-Z0-9]{0,34}$/', $code)) throw new StatementError('The bank code may hold only letters and digits.');
        if ($holder === '' || mb_strlen($holder) > 160) throw new StatementError('Enter the account holder’s name, at most 160 characters.');
        if ($method !== null && !isset(self::METHODS[$method])) throw new StatementError('Choose one of the listed methods.');
        if (($in['case'] ?? '') !== '' && !$case = Verification::find($tenant, $in['case'])) throw new StatementError('No statement with that reference.');
        return ['customer_ref' => $customer, 'verification_id' => $case['id'] ?? null, 'country_code' => strtoupper($in['country']), 'identifier_kind' => $code === '' ? null : clip($in['identifier_kind'] ?? '', 20), 'identifier' => $code === '' ? null : $code, 'method' => $method, 'number' => $number, 'holder' => $holder];
    }

    /** $who: tenant_id, created_by, api_key_id, actor, as in Verification. Returns the reference. */
    public static function create(array $who, array $in, ?string $idem = null): string
    {
        $tenant = (int)$who['tenant_id']; $x = self::clean($tenant, $in); ['number' => $number, 'holder' => $holder, 'method' => $method] = $x; unset($x['number'], $x['holder']);
        $ref = 'FT-AC-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
        $db = Db::pdo();
        $db->beginTransaction();
        try {
            Db::lockTenant($tenant);
            Db::insert('account_checks', [
                'tenant_id' => $tenant, 'reference' => $ref,
                'number_enc' => self::lock($number, "number:$ref"), 'number_last4' => strlen($number) > 6 ? substr($number, -4) : '****', 'holder_enc' => self::lock($holder, "holder:$ref"),
                'status' => $method ? 'CONSENT_REQUIRED' : 'PENDING', 'evidence_json' => '{}',
                'created_by' => $who['created_by'], 'api_key_id' => $who['api_key_id'], 'idempotency_key' => $idem, 'created_at' => now(),
            ] + $x);
            audit($tenant, $who['actor'], 'account_check_created', $ref, 'method=' . ($method ?? 'none'));
            $db->commit();
        } catch (Throwable $t) { $db->rollBack(); throw $t; }
        return $ref;
    }

    public static function find(int $tenant, string $ref): ?array { return Db::one('SELECT * FROM account_checks WHERE tenant_id=? AND reference=?', [$tenant, $ref]); }

    /** Null when it was removed after the retention period. */
    public static function number(array $c): ?string { return $c['number_enc'] === null ? null : self::unlock($c['number_enc'], "number:{$c['reference']}"); }
    public static function holder(array $c): ?string { return $c['holder_enc'] === null ? null : self::unlock($c['holder_enc'], "holder:{$c['reference']}"); }

    public static function consent(array $c): ?array { return Db::one('SELECT * FROM account_consents WHERE tenant_id=? AND check_id=? ORDER BY id DESC LIMIT 1', [$c['tenant_id'], $c['id']]); }

    public static function checkConsent(string $purpose, string $wording, string $record, int $days): void
    {
        foreach (['purpose' => [$purpose, 200], 'wording' => [$wording, 1000], 'record, such as a form number' => [$record, 255]] as $what => [$x, $max]) if (trim($x) === '' || mb_strlen($x) > $max) throw new StatementError("Enter the consent $what, at most $max characters.");
        if (Verification::looksLikeId("$purpose $record")) throw new StatementError('Leave Aadhaar and PAN numbers out of the consent record.');
        if ($days < 1 || $days > 365) throw new StatementError('Consent must last between 1 and 365 days.');
    }

    public static function grantConsent(array $who, string $ref, string $purpose, string $wording, string $record, int $days): void
    {
        self::checkConsent($purpose, $wording, $record, $days);
        self::change($who, $ref, function (array $c) use ($who, $purpose, $wording, $record, $days) {
            if (!in_array($c['status'], ['CONSENT_REQUIRED', 'EXPIRED'], true)) throw new StatementError('This check is not waiting for consent.');
            Db::insert('account_consents', ['tenant_id' => $c['tenant_id'], 'check_id' => $c['id'], 'purpose' => $purpose, 'wording' => $wording, 'record_ref' => $record, 'recorded_by' => $who['actor'], 'given_at' => now(), 'expires_at' => gmdate('Y-m-d H:i:s', time() + $days * 86400)]);
            return [['status' => 'CONSENT_GRANTED'], 'account_consent_given', "days=$days"];
        });
    }

    /** Stops a check that has no answer yet. After an answer the result stays, and the report shows the withdrawal. */
    public static function withdrawConsent(array $who, string $ref): void
    {
        self::change($who, $ref, function (array $c) {
            if (Db::q('UPDATE account_consents SET withdrawn_at=? WHERE tenant_id=? AND check_id=? AND withdrawn_at IS NULL', [now(), $c['tenant_id'], $c['id']])->rowCount() === 0) throw new StatementError('There is no consent to withdraw.');
            return [in_array(json_decode($c['evidence_json'], true)['account'] ?? '', ['exists', 'not_found'], true) ? [] : ['status' => 'REVOKED'], 'account_consent_withdrawn', ''];
        });
    }

    /** Puts a check in the queue of bin/account-worker.php. False when consent has ended. */
    public static function queue(array $who, string $ref): bool
    {
        $c = self::find((int)$who['tenant_id'], $ref) ?? throw new StatementError('No account check with that reference.');
        if ($c['method'] === null) throw new StatementError('This check has no method that needs a provider.');
        if ($c['level_no'] < 2) throw new StatementError('The bank is not identified yet, so a paid check could not raise the level.');
        return self::start($who, $ref, Provider::newCall(Provider::choose($c['country_code'], $c['method'])));
    }

    /**
     * Makes one check for each line of a CSV file, all or nothing as far as the input goes. Returns the name of the batch.
     * The same file again continues where it stopped and never makes a check twice.
     */
    public static function bulk(array $who, string $csv, string $country, string $method, string $purpose, string $wording, int $days): string
    {
        $tenant = (int)$who['tenant_id']; $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv); $f = fopen('php://temp', 'r+'); fwrite($f, $csv); rewind($f);
        if (!mb_check_encoding($csv, 'UTF-8')) throw new StatementError('Save the file as CSV UTF-8, so that names stay right.');
        $kind = Db::one("SELECT kind FROM country_rules WHERE country_code=? AND kind<>'account_number' ORDER BY id LIMIT 1", [$country])['kind'] ?? throw new StatementError('Choose a country from the list.');
        $want = ['customer_ref', $kind, 'account_number', 'holder', 'consent_record']; $head = array_map(fn($x) => strtolower(trim((string)$x)), fgetcsv($f, 0, ',', '"', '') ?: []);
        if (array_diff($want, $head)) throw new StatementError('The first line must name these columns: ' . implode(',', $want));
        $lines = $wrong = []; $n = 1;
        while (($c = fgetcsv($f, 0, ',', '"', '')) !== false) {
            $n++; if (trim(implode('', $c)) === '') continue;
            if (count($lines) >= self::BULK_MAX) throw new StatementError('A file may hold at most ' . self::BULK_MAX . ' lines.');
            $v = array_combine($want, array_map(fn($k) => trim((string)($c[array_search($k, $head, true)] ?? '')), $want));
            $in = ['customer_ref' => $v['customer_ref'], 'country' => $country, 'identifier_kind' => $kind, 'identifier' => $v[$kind], 'number' => $v['account_number'], 'holder' => $v['holder'], 'method' => $method];
            try {
                $x = self::clean($tenant, $in); if ($method !== '') self::checkConsent($purpose, $wording, $v['consent_record'], $days);
                $b = BankId::check($country, $kind, $x['identifier'], $x['number']); if ($b['evidence']['format'] === 'failed') throw new StatementError(implode(' ', $b['wrong']));
            } catch (StatementError $e) { $wrong[] = "Line $n: " . $e->getMessage(); }
            $lines[$n] = [$in, $v['consent_record']];
        }
        if ($wrong) throw new StatementError('Nothing was saved. ' . implode(' ', array_slice($wrong, 0, 10)) . (count($wrong) > 10 ? ' And ' . (count($wrong) - 10) . ' more.' : ''));
        if (!$lines) throw new StatementError('The file has no lines to check.');
        $batch = substr(hash_hmac('sha256', "$country|$method|$csv", Vault::key('account-bulk')), 0, 20); $made = 0;
        foreach ($lines as $n => [$in, $record]) {
            if (Db::one('SELECT id FROM account_checks WHERE tenant_id=? AND idempotency_key=?', [$tenant, "bulk:$batch:$n"])) continue;
            $ref = self::create($who, $in, "bulk:$batch:$n"); $made++; self::identify($who, $ref);
            if ($method !== '' && self::find($tenant, $ref)['status'] === 'CONSENT_REQUIRED') { self::grantConsent($who, $ref, $purpose, $wording, $record, $days); self::tryQueue($who, $ref); }
        }
        if (!$made) throw new StatementError('This file was uploaded before. No new check was made.');
        audit($tenant, $who['actor'], 'account_bulk_uploaded', $batch, "lines=" . count($lines) . " new=$made method=" . ($method ?: 'none'));
        return $batch;
    }

    /** Queues a check when that is possible now, and otherwise returns why not. */
    public static function tryQueue(array $who, string $ref): ?string
    {
        try { return self::queue($who, $ref) ? null : 'The consent has ended, or the check was sent already.'; } catch (StatementError $e) { return $e->getMessage(); }
    }

    /** What was typed beside what the linked statement shows: [what, typed, on the statement, same | different | not_checked]. A statement can be false, so "same" proves nothing about it. */
    public static function comparison(array $c): array
    {
        if ($c['verification_id'] === null) return [];
        $v = Db::one('SELECT account_mask, bank_name FROM verifications WHERE tenant_id=? AND id=?', [$c['tenant_id'], $c['verification_id']]);
        $found = Db::one("SELECT evidence FROM findings WHERE tenant_id=? AND verification_id=? AND reason_code='BANK_NAMED' LIMIT 1", [$c['tenant_id'], $c['verification_id']])['evidence'] ?? '';
        $ifsc = preg_match('/IFSC code ([A-Z]{4}0[A-Z0-9]{6})/', $found, $m) ? $m[1] : null; $last = preg_match('/(\d{4})$/', (string)$v['account_mask'], $m) ? $m[1] : null;
        $bank = $c['identifier_kind'] === 'ifsc' ? Statement::BANKS[substr((string)$c['identifier'], 0, 4)] ?? null : null;
        $row = fn(string $what, ?string $typed, ?string $seen) => [$what, $typed, $seen, $typed === null || $seen === null || str_contains($typed, '*') ? 'not_checked' : ($typed === $seen ? 'same' : 'different')];
        return [$row('Last 4 digits of the account number', $c['number_last4'], $last), $row('Bank', $bank, $v['bank_name']), $row('IFSC', $c['identifier_kind'] === 'ifsc' ? $c['identifier'] : null, $ifsc), ['Account holder’s name', null, null, 'not_checked']];
    }

    /** The name the provider returned, for the person who decides. */
    public static function returnedName(array $c): ?string
    {
        $r = Db::one('SELECT returned_enc FROM account_names WHERE tenant_id=? AND check_id=? ORDER BY id DESC LIMIT 1', [$c['tenant_id'], $c['id']])['returned_enc'] ?? null;
        return $r === null ? null : self::unlock($r, "returned:{$c['reference']}");
    }

    /** The only way to a provider. True for one caller only, so a check is never sent, or paid for, twice. */
    public static function start(array $who, string $ref, array $call = []): bool
    {
        $go = false;
        self::change($who, $ref, function (array $c) use (&$go, $call) {
            if ($c['status'] !== 'CONSENT_GRANTED') return null;
            $k = self::consent($c); $go = $k && $k['withdrawn_at'] === null && $k['expires_at'] > now();
            if ($go && $call) Db::insert('provider_calls', ['tenant_id' => $c['tenant_id'], 'check_id' => $c['id']] + $call);
            return $go ? [['status' => 'PROCESSING'], 'account_check_started', ''] : [['status' => 'EXPIRED'], 'account_consent_expired', ''];
        });
        return $go;
    }

    /** Levels 1 and 2, without any provider. Returns what the person should correct. */
    public static function identify(array $who, string $ref): array
    {
        $c = self::find((int)$who['tenant_id'], $ref) ?? throw new StatementError('No account check with that reference.');
        $r = BankId::check($c['country_code'], $c['identifier_kind'], $c['identifier'], (string)self::number($c));
        self::record($who, $ref, $r['evidence'], $r['facts']);
        return $r['wrong'];
    }

    /** A provider's answer, with our own comparison when it returned a name. $holder is the provider's own yes or no, if it gives one. */
    public static function answer(array $who, string $ref, string $account, ?string $returned = null, ?bool $holder = null, array $facts = []): void
    {
        $c = self::find((int)$who['tenant_id'], $ref) ?? throw new StatementError('No account check with that reference.');
        $e = ['account' => $account] + ($holder === null ? [] : ['holder' => $holder]); $m = null;
        if ($account === 'exists' && trim((string)$returned) !== '') {
            $min = Db::one('SELECT name_partial_min FROM countries WHERE code=?', [$c['country_code']])['name_partial_min'];
            $m = NameMatch::compare((string)self::holder($c), $returned, $min === null ? null : (int)$min); $e['name'] = $m['result'];
        }
        self::record($who, $ref, $e, $facts, $m['names'] ?? null);
    }

    /**
     * Saves what was found and works out level and status. $facts: bank_name, branch_name, bank_list, account_status, provider_ref, provider_id.
     * $names: returned, given_normal, returned_normal, method; needed with a name result.
     */
    public static function record(array $who, string $ref, array $evidence, array $facts = [], ?array $names = null): void
    {
        foreach ($evidence as $k => $v) if (!in_array($v, self::EVIDENCE[$k] ?? [], true)) throw new InvalidArgumentException("Unknown evidence: $k");
        if (isset($evidence['name']) !== ($names !== null)) throw new InvalidArgumentException('A name result and the names belong together.');
        if (isset($evidence['name']) && ($evidence['account'] ?? null) !== 'exists') throw new InvalidArgumentException('A name result needs an account that exists.');
        self::change($who, $ref, function (array $c) use ($evidence, $facts, $names) {
            $answer = array_intersect_key($evidence, ['account' => 1, 'holder' => 1, 'name' => 1]);
            // An answer after consent was withdrawn, or a second answer, changes nothing.
            if ($answer ? $c['status'] !== 'PROCESSING' : !in_array($c['status'], ['PENDING', 'CONSENT_REQUIRED', 'CONSENT_GRANTED', 'FORMAT_VALIDATED', 'BANK_IDENTIFIED'], true)) throw new StatementError('This check does not take this result now.');
            $e = array_merge(json_decode($c['evidence_json'], true), $evidence, array_intersect_key($facts, ['bank_list' => 1]));
            [$level, $status] = self::level($e);
            if (!$answer && $c['method'] !== null && $status !== 'FAILED') $status = $c['status']; // still waiting for consent or the provider
            if ($names) Db::insert('account_names', ['tenant_id' => $c['tenant_id'], 'check_id' => $c['id'], 'method' => $names['method'], 'result' => $e['name'], 'created_at' => now()]
                + array_combine(['returned_enc', 'given_normal_enc', 'returned_normal_enc'], array_map(fn($k) => self::lock(clip($names[$k], 200), "$k:{$c['reference']}"), ['returned', 'given_normal', 'returned_normal'])));
            $facts = array_intersect_key($facts, array_flip(['bank_name', 'branch_name', 'account_status', 'provider_ref', 'provider_id']));
            return [['evidence_json' => json_encode($e, JSON_FORCE_OBJECT), 'level_no' => $level, 'status' => $status] + $facts, 'account_check_result', "level=$level status=$status"];
        });
    }

    /** Maker-checker, as for statements: nobody decides a check they made. */
    public static function mayDecide(array $user, array $c): bool
    {
        return in_array($user['role'], ['admin', 'reviewer'], true) && $user['tenant_id'] == $c['tenant_id'] && $c['created_by'] != $user['id'] && $c['review_decision'] === null && in_array($c['status'], self::REVIEWABLE, true);
    }

    /** The decision is shown beside the result. It never raises the level or changes the status. */
    public static function decide(array $user, string $ref, string $decision, string $note): void
    {
        if (!in_array($decision, ['accepted', 'rejected'], true)) throw new StatementError('Choose one of the listed steps.');
        if (mb_strlen($note) < 5 || mb_strlen($note) > 500) throw new StatementError('Write a short reason, at most 500 characters.');
        self::change(['tenant_id' => $user['tenant_id'], 'actor' => $user['email']], $ref, function (array $c) use ($user, $decision, $note) {
            if (!self::mayDecide($user, $c)) throw new StatementError('You cannot take this step. You made this check yourself, need another role, or it is already decided.');
            return [['review_decision' => $decision, 'review_note' => $note, 'reviewer_id' => $user['id'], 'reviewed_at' => now()], "account_review_$decision", ''];
        });
    }

    /** What the API returns and what each report version freezes. The account number is always masked. */
    public static function snapshot(array $c): array
    {
        $e = json_decode($c['evidence_json'], true); $k = self::consent($c); $name = Db::one('SELECT method FROM account_names WHERE tenant_id=? AND check_id=? ORDER BY id DESC LIMIT 1', [$c['tenant_id'], $c['id']]); $level = (int)$c['level_no'];
        $provider = $c['provider_id'] ? Db::one('SELECT name FROM providers WHERE id=?', [$c['provider_id']])['name'] : null;
        $reviewer = $c['reviewer_id'] ? Db::one('SELECT name FROM users WHERE id=? AND tenant_id=?', [$c['reviewer_id'], $c['tenant_id']])['name'] : null;
        $sandbox = (Db::one('SELECT environment FROM provider_calls WHERE tenant_id=? AND check_id=? ORDER BY id DESC LIMIT 1', [$c['tenant_id'], $c['id']])['environment'] ?? '') === 'sandbox';
        return [
            'reference' => $c['reference'], 'service' => 'bank_account', 'organisation' => Db::one('SELECT name FROM tenants WHERE id=?', [$c['tenant_id']])['name'], 'customer_ref' => $c['customer_ref'],
            'country' => $c['country_code'], 'bank_name' => $c['bank_name'], 'branch_name' => $c['branch_name'], 'bank_list' => $e['bank_list'] ?? null, 'identifier_kind' => $c['identifier_kind'], 'identifier' => $c['identifier'],
            'account' => 'XXXX' . $c['number_last4'], 'holder_given' => self::holder($c), 'method' => $c['method'], 'provider' => $provider,
            'status' => $c['status'], 'level' => $level, 'level_name' => self::LEVELS[$level] ?? null, 'steps' => self::steps($e), 'name_result' => $e['name'] ?? 'not_checked', 'name_method' => $name['method'] ?? null,
            'statement_comparison' => array_map(fn($r) => array_combine(['what', 'typed', 'on_statement', 'result'], $r), self::comparison($c)), 'account_status' => $c['account_status'], 'provider_ref' => $c['provider_ref'], 'created_at' => $c['created_at'] . ' UTC',
            'consent' => $k ? ['purpose' => $k['purpose'], 'record' => $k['record_ref'], 'given_at' => $k['given_at'] . ' UTC', 'expires_at' => $k['expires_at'] . ' UTC', 'withdrawn_at' => $k['withdrawn_at'] ? $k['withdrawn_at'] . ' UTC' : null] : null,
            'review' => $c['review_decision'] ? ['decision' => $c['review_decision'], 'reviewer' => $reviewer, 'note' => $c['review_note'], 'at' => $c['reviewed_at'] . ' UTC'] : null,
            'test_only' => $sandbox, 'limits' => ($sandbox ? self::TEST . ' ' : '') . self::LIMITS,
        ];
    }

    public static function sealOf(string $json, int $ver): string { return hash_hmac('sha256', "$ver|$json", Vault::key('account-reports')); }

    /** The newest sealed report, opened, or null before the first result. Throws when it was changed. */
    public static function report(array $c): ?array
    {
        $r = Db::one('SELECT * FROM account_reports WHERE tenant_id=? AND check_id=? ORDER BY version_no DESC LIMIT 1', [$c['tenant_id'], $c['id']]);
        return $r ? ['version' => (int)$r['version_no'], 'seal' => $r['seal'], 'data' => json_decode(self::openReport($r, $c['reference']), true)] : null;
    }

    public static function openReport(array $r, string $ref): string
    {
        $json = self::unlock($r['snapshot_enc'], "report:$ref:{$r['version_no']}");
        if (!hash_equals($r['seal'], self::sealOf($json, (int)$r['version_no']))) throw new RuntimeException('Stored data failed its integrity check.');
        return $json;
    }

    /** Removes the number, names and provider answers. The level, the masked number and the sealed reports stay. */
    public static function purge(int $days): int
    {
        $n = 0;
        foreach (Db::all('SELECT id,tenant_id,reference FROM account_checks WHERE created_at<? AND data_deleted_at IS NULL', [gmdate('Y-m-d H:i:s', time() - $days * 86400)]) as $c) {
            $of = [$c['tenant_id'], $c['id']]; $db = Db::pdo(); $db->beginTransaction();
            try {
                Db::lockTenant((int)$c['tenant_id']);
                Db::q('UPDATE account_checks SET number_enc=NULL, holder_enc=NULL, data_deleted_at=? WHERE tenant_id=? AND id=?', [now(), ...$of]);
                Db::q('UPDATE account_names SET returned_enc=NULL, given_normal_enc=NULL, returned_normal_enc=NULL WHERE tenant_id=? AND check_id=?', $of);
                Db::q('UPDATE provider_calls SET answer_enc=NULL WHERE tenant_id=? AND check_id=?', $of);
                Db::q('UPDATE provider_webhooks SET body_enc=NULL WHERE tenant_id=? AND check_id=?', $of);
                audit((int)$c['tenant_id'], 'retention', 'account_data_removed', $c['reference'], "older than $days days");
                $db->commit();
            } catch (Throwable $t) { $db->rollBack(); throw $t; }
            $n++;
        }
        return $n;
    }

    /** Removes the check with its reports. Call it inside a transaction, after Db::lockTenant. */
    public static function erase(array $c): void
    {
        foreach (['provider_webhooks', 'provider_calls', 'account_reports', 'account_names', 'account_consents'] as $t) Db::q("DELETE FROM $t WHERE tenant_id=? AND check_id=?", [$c['tenant_id'], $c['id']]);
        Db::q('DELETE FROM account_checks WHERE tenant_id=? AND id=?', [$c['tenant_id'], $c['id']]);
        audit((int)$c['tenant_id'], 'server command', 'account_check_erased', $c['reference']);
    }

    /** One step on one check: locked, saved, audited and sealed together. $f gets the current row and returns [columns, audit action, detail], or null for no change. */
    private static function change(array $who, string $ref, callable $f): void
    {
        $tenant = (int)$who['tenant_id']; $db = Db::pdo();
        $db->beginTransaction();
        try {
            Db::lockTenant($tenant); // everyone changing a check of this organisation waits here
            $c = self::find($tenant, $ref) ?? throw new StatementError('No account check with that reference.');
            if ($c['data_deleted_at'] !== null) throw new StatementError('The details were removed after the retention period, so this check can no longer change.');
            if ($did = $f($c)) {
                [$set, $action, $detail] = $did;
                if ($set) Db::q('UPDATE account_checks SET ' . implode(',', array_map(fn($k) => "$k=?", array_keys($set))) . ' WHERE tenant_id=? AND id=?', [...array_values($set), $tenant, $c['id']]);
                audit($tenant, $who['actor'], $action, $ref, $detail);
                self::seal(self::find($tenant, $ref));
            }
            $db->commit();
        } catch (Throwable $t) { $db->rollBack(); throw $t; }
    }

    private static function seal(array $c): void
    {
        $ver = (int)Db::one('SELECT COALESCE(MAX(version_no),0)+1 n FROM account_reports WHERE tenant_id=? AND check_id=?', [$c['tenant_id'], $c['id']])['n']; $now = now();
        $json = json_encode(['report_id' => "{$c['reference']}-V$ver", 'report_made_at' => "$now UTC"] + self::snapshot($c), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        Db::insert('account_reports', ['tenant_id' => $c['tenant_id'], 'check_id' => $c['id'], 'version_no' => $ver, 'snapshot_enc' => self::lock($json, "report:{$c['reference']}:$ver"), 'seal' => self::sealOf($json, $ver), 'created_at' => $now]);
    }

    /** The place is part of the seal, so an encrypted value cannot be moved to another check. */
    private static function lock(string $text, string $place): string { return base64_encode(Vault::encrypt($text, 'accounts', $place)); }
    private static function unlock(string $raw, string $place): string { return Vault::decrypt(base64_decode($raw), 'accounts', $place); }
}
