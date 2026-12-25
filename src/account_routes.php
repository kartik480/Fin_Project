<?php
declare(strict_types=1);

const ACREF = '(FT-AC-\d{8}-[A-F0-9]{10})';
const REVIEWABLE = "'PARTIAL_MATCH','MISMATCH','MANUAL_REVIEW'"; // the same as AccountCheck::REVIEWABLE, for SQL
const CONSENT_PURPOSE = 'Check of the bank account for a loan application';
const CONSENT_WORDING = 'I agree that this organisation has my bank account number and name checked with a bank or an authorised provider.';

function own_check(array $u, string $ref): array
{
    return AccountCheck::find((int)$u['tenant_id'], $ref) ?? fail(404, 'Account check not found', 'Check the reference. You can only open checks from your own organisation.');
}
function maker(array $u): array { return ['tenant_id' => $u['tenant_id'], 'created_by' => $u['id'], 'api_key_id' => null, 'actor' => $u['email']]; }
/** Runs one step, shows its message, and goes back. */
function step(string $back, string $done, callable $f): never
{
    try { $m = $f(); $m === null ? flash($done) : flash($m, 'warn'); } catch (StatementError $x) { flash($x->getMessage(), 'bad'); }
    redirect($back);
}
/** What the form needs: the chosen country, India unless another is asked for, and the countries on each side. */
function account_choices(string $want): array
{
    $all = array_column(array_map(fn($c) => $c + ['rule' => Db::one("SELECT kind, label, is_required FROM country_rules WHERE country_code=? AND kind<>'account_number' ORDER BY id LIMIT 1", [$c['code']]), 'number' => Db::one("SELECT label FROM country_rules WHERE country_code=? AND kind='account_number'", [$c['code']])['label'] ?? 'Account number', 'offer' => Provider::offer($c['code'])], Db::all('SELECT code, name FROM countries WHERE is_active=1 ORDER BY name')), null, 'code');
    $foreign = array_diff_key($all, [BankId::HOME => 1]); $abroad = $want !== '' && $want !== BankId::HOME;
    return ['foreign' => $foreign, 'abroad' => $abroad, 'c' => $abroad ? $foreign[$want] ?? null : $all[BankId::HOME] ?? null];
}

function account_routes(): array
{
    return [
        ['GET', '/app/accounts', function () {
            $u = Auth::need(); $w = 'tenant_id=?'; $p = [$u['tenant_id']]; $status = query('status'); $q = query('q'); $batch = query('batch'); $pg = min(100000, max(1, (int)query('page')));
            if (in_array($status, AccountCheck::STATUSES, true)) { $w .= ' AND status=?'; $p[] = $status; }
            if (preg_match('/^[a-f0-9]{20}\z/', $batch)) { $w .= ' AND idempotency_key LIKE ?'; $p[] = "bulk:$batch:%"; } else $batch = '';
            if ($q !== '') { $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%'; $w .= " AND (reference LIKE ? ESCAPE '!' OR customer_ref LIKE ? ESCAPE '!' OR bank_name LIKE ? ESCAPE '!')"; array_push($p, $like, $like, $like); }
            $total = (int)Db::one("SELECT COUNT(*) c FROM account_checks WHERE $w", $p)['c'];
            $rows = Db::all("SELECT * FROM account_checks WHERE $w ORDER BY id DESC LIMIT 25 OFFSET " . ($pg - 1) * 25, $p);
            view('account_list', ['title' => 'Account checks'] + compact('rows', 'total', 'status', 'q', 'pg', 'batch'));
        }],
        ['GET', '/app/accounts/new', function () {
            $u = Auth::need('create'); $case = query('case') === '' ? null : owned($u, query('case'));
            view('account_new', ['title' => 'New account check', 'error' => null, 'case' => $case] + account_choices(query('country')));
        }],
        ['POST', '/app/accounts/new', function () {
            $u = Auth::need('create'); $who = maker($u); $case = input('case') === '' ? null : owned($u, input('case'));
            $rule = Db::one("SELECT kind FROM country_rules WHERE country_code=? AND kind<>'account_number' ORDER BY id LIMIT 1", [input('country', 2)]);
            $in = ['customer_ref' => input('customer_ref', 81), 'country' => input('country', 2), 'identifier_kind' => $rule['kind'] ?? '', 'identifier' => input('identifier', 60), 'number' => input('number', 60), 'holder' => input('holder', 161), 'method' => input('method', 30), 'case' => $case['reference'] ?? ''];
            $consent = [input('purpose', 201), input('wording', 1001), input('record', 256), (int)input('days', 4)];
            try {
                // Everything is looked at first, so that a slip of the pen leaves no half-made check.
                $x = AccountCheck::clean((int)$u['tenant_id'], $in); if ($x['method']) AccountCheck::checkConsent(...$consent);
                if ($x['method'] && !isset(Provider::offer($x['country_code'])[$x['method']])) throw new StatementError('No provider is connected for this method. Choose the format and bank check instead.');
                $b = BankId::check($x['country_code'], $x['identifier_kind'], $x['identifier'], $x['number']); if ($b['evidence']['format'] === 'failed') throw new StatementError(implode(' ', $b['wrong']));
                $ref = AccountCheck::create($who, $in);
            } catch (StatementError $e) { http_response_code(422); view('account_new', ['title' => 'New account check', 'error' => $e->getMessage(), 'case' => $case] + account_choices(input('country', 2))); return; }
            step("/app/accounts/$ref", 'Saved.', function () use ($who, $ref, $x, $consent) {
                $wrong = AccountCheck::identify($who, $ref);
                if (!$x['method'] || $wrong) return $wrong ? implode(' ', $wrong) : null;
                AccountCheck::grantConsent($who, $ref, ...$consent);
                return AccountCheck::tryQueue($who, $ref);
            });
        }],
        ['GET', '/app/accounts/bulk', function () { Auth::need('create'); view('account_bulk', ['title' => 'Bulk account checks', 'error' => null] + account_choices(query('country'))); }],
        ['POST', '/app/accounts/bulk', function () {
            $u = Auth::need('create'); set_time_limit(300); $f = $_FILES['file'] ?? [];
            try {
                if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($f['tmp_name'] ?? null) || !is_uploaded_file($f['tmp_name'])) throw new StatementError('Choose a CSV file.');
                if ($f['size'] > 1048576) throw new StatementError('The file is too large. The limit is 1 MB.');
                $m = input('method', 30); if ($m !== '' && !isset(Provider::offer(input('country', 2))[$m])) throw new StatementError('No provider is connected for this method. Choose the format and bank check instead.');
                $batch = AccountCheck::bulk(maker($u), (string)file_get_contents($f['tmp_name']), input('country', 2), $m, input('purpose', 201), input('wording', 1001), (int)input('days', 4));
            } catch (StatementError $e) { http_response_code(422); view('account_bulk', ['title' => 'Bulk account checks', 'error' => $e->getMessage()] + account_choices(input('country', 2))); return; }
            flash('The file is saved. These are its checks.'); redirect("/app/accounts?batch=$batch");
        }],
        ['GET', '/app/accounts/' . ACREF, function (string $ref) {
            $u = Auth::need(); $c = own_check($u, $ref);
            audit((int)$u['tenant_id'], $u['email'], 'account_check_viewed', $ref);
            view('account_show', ['title' => $ref, 'c' => $c, 'd' => AccountCheck::snapshot($c), 'returned' => AccountCheck::returnedName($c), 'u' => $u,
                'maker' => $c['created_by'] ? Db::one('SELECT name FROM users WHERE id=? AND tenant_id=?', [$c['created_by'], $u['tenant_id']])['name'] ?? null : null,
                'case' => $c['verification_id'] ? Db::one('SELECT reference FROM verifications WHERE id=? AND tenant_id=?', [$c['verification_id'], $u['tenant_id']])['reference'] : null]);
        }],
        ['POST', '/app/accounts/' . ACREF . '/consent', function (string $ref) {
            $u = Auth::need('create'); own_check($u, $ref);
            step("/app/accounts/$ref", 'Consent saved, and the check is on its way.', function () use ($u, $ref) {
                AccountCheck::grantConsent(maker($u), $ref, input('purpose', 201), input('wording', 1001), input('record', 256), (int)input('days', 4));
                return AccountCheck::tryQueue(maker($u), $ref);
            });
        }],
        ['POST', '/app/accounts/' . ACREF . '/withdraw', function (string $ref) { $u = Auth::need('create'); own_check($u, $ref); step("/app/accounts/$ref", 'The withdrawal is recorded.', fn() => AccountCheck::withdrawConsent(maker($u), $ref)); }],
        ['POST', '/app/accounts/' . ACREF . '/send', function (string $ref) { $u = Auth::need('create'); own_check($u, $ref); step("/app/accounts/$ref", 'The check is on its way.', fn() => AccountCheck::tryQueue(maker($u), $ref)); }],
        ['POST', '/app/accounts/' . ACREF . '/review', function (string $ref) { $u = Auth::need('review'); own_check($u, $ref); step("/app/accounts/$ref", 'Your decision is saved beside the result.', fn() => AccountCheck::decide($u, $ref, input('decision', 20), input('note', 501))); }],

        // ---- YEEDI's own administrators: settings and counts, never a customer's record ----
        ['GET', '/app/operator/providers', function () {
            $u = Auth::need('operate'); $rows = array_column(Db::all('SELECT p.*, a.name AS asked, b.name AS approved FROM providers p LEFT JOIN users a ON a.id=p.production_asked_by LEFT JOIN users b ON b.id=p.production_approved_by'), null, 'code');
            view('operator_providers', ['title' => 'Providers', 'u' => $u, 'rows' => $rows, 'keys' => Db::all('SELECT provider_id, environment, version_no, last4, created_at FROM provider_credentials WHERE is_active=1'), 'methods' => Db::all('SELECT * FROM provider_methods'), 'countries' => Db::all('SELECT code, name FROM countries ORDER BY name')]);
        }],
        ['POST', '/app/operator/providers/([a-z]{2,30})/(save|status|keys|method)', function (string $code, string $what) {
            $u = Auth::need('operate');
            step('/app/operator/providers', 'Saved.', function () use ($u, $code, $what) {
                $raw = fn(string $k) => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
                match ($what) {
                    'save' => Provider::save($u, $code, array_map($raw, array_combine($k = ['name', 'sandbox_url', 'production_url', 'timeout_seconds', 'max_retries', 'calls_per_minute', 'contract_note'], $k))),
                    'status' => Provider::setStatus($u, $code, input('do', 10)),
                    'keys' => Provider::saveKeys($u, $code, input('environment', 10), array_map($raw, array_combine($k = isset(Provider::ADAPTERS[$code]) ? Provider::ADAPTERS[$code]::keyNames() : ['x'], $k))),
                    'method' => Provider::setMethod($u, $code, input('country', 2), input('method', 30), input('on', 1) === '1', input('cost', 20), strtoupper(input('currency', 3))),
                };
            });
        }],
        ['GET', '/app/operator/countries', function () {
            Auth::need('operate');
            view('operator_countries', ['title' => 'International countries', 'countries' => Db::all('SELECT c.*, (SELECT COUNT(*) FROM bank_directory b WHERE b.country_code=c.code) banks, (SELECT COUNT(*) FROM provider_methods m WHERE m.country_code=c.code AND m.is_active=1) methods FROM countries c WHERE c.code<>? ORDER BY c.name', [BankId::HOME]),
                'labels' => array_reduce(Db::all('SELECT country_code, label FROM country_rules ORDER BY id'), function ($r, $x) { $r[$x['country_code']][] = preg_split('/[,:]/', $x['label'])[0]; return $r; }, [])]);
        }],
        ['GET', '/app/operator/countries/([A-Z]{2})', function (string $code) {
            Auth::need('operate'); $c = Db::one('SELECT * FROM countries WHERE code=?', [$code]) ?? fail(404, 'Country not found', 'Choose a country from the list.');
            view('operator_country', ['title' => $c['name'], 'c' => $c, 'rules' => Db::all('SELECT * FROM country_rules WHERE country_code=? ORDER BY id', [$code]), 'lists' => Db::all('SELECT kind, source, source_date, COUNT(*) c FROM bank_directory WHERE country_code=? GROUP BY kind, source, source_date', [$code]),
                'methods' => Db::all('SELECT p.name, m.method, m.is_active, m.cost, m.currency FROM provider_methods m JOIN providers p ON p.id=m.provider_id WHERE m.country_code=? ORDER BY p.name, m.method', [$code])]);
        }],
        ['POST', '/app/operator/countries/([A-Z]{2})', function (string $code) {
            $u = Auth::need('operate');
            step("/app/operator/countries/$code", 'Saved.', function () use ($u, $code) {
                $min = input('name_partial_min', 3); $on = input('is_active', 1) === '1';
                if ($min !== '' && (!ctype_digit($min) || $min < 50 || $min > 100)) throw new StatementError('The limit for similar names must be between 50 and 100, or empty.');
                if (!Db::one('SELECT code FROM countries WHERE code=?', [$code])) throw new StatementError('Choose a country from the list.');
                Provider::act($u, 'country_saved', $code, function () use ($code, $min, $on) { Db::q('UPDATE countries SET is_active=?, name_partial_min=? WHERE code=?', [(int)$on, $min === '' ? null : (int)$min, $code]); return ($on ? 'on' : 'off') . " similar=$min"; });
            });
        }],
        ['GET', '/app/operator/usage', function () {
            Auth::need('operate'); $m = query('month'); if (!preg_match('/^20\d\d-(0[1-9]|1[0-2])\z/', $m)) $m = gmdate('Y-m');
            $in = ["$m-01 00:00:00", gmdate('Y-m-d H:i:s', strtotime("$m-01 00:00:00 UTC +1 month"))];
            view('operator_usage', ['title' => 'Usage', 'month' => $m,
                'customers' => Db::all('SELECT t.name, COUNT(*) c, SUM(CASE WHEN c.country_code=\'' . BankId::HOME . '\' THEN 1 ELSE 0 END) domestic, SUM(CASE WHEN c.level_no>=3 THEN 1 ELSE 0 END) found, SUM(CASE WHEN c.status IN (' . REVIEWABLE . ') AND c.review_decision IS NULL THEN 1 ELSE 0 END) waiting FROM account_checks c JOIN tenants t ON t.id=c.tenant_id WHERE c.created_at>=? AND c.created_at<? GROUP BY t.id, t.name ORDER BY t.name', $in),
                'providers' => Db::all("SELECT p.name, k.environment, k.currency, COUNT(*) c, SUM(CASE WHEN k.status='answered' THEN 1 ELSE 0 END) answered, SUM(CASE WHEN k.status='failed' THEN 1 ELSE 0 END) failed, SUM(CASE WHEN k.sent_at IS NOT NULL THEN k.cost ELSE 0 END) cost FROM provider_calls k JOIN providers p ON p.id=k.provider_id WHERE k.created_at>=? AND k.created_at<? GROUP BY p.id, p.name, k.environment, k.currency ORDER BY p.name", $in),
                'failed' => Db::all("SELECT k.id, p.name, t.name AS customer, k.error_code, k.created_at FROM provider_calls k JOIN providers p ON p.id=k.provider_id JOIN tenants t ON t.id=k.tenant_id WHERE k.status='failed' AND k.created_at>=? AND k.created_at<? ORDER BY k.id DESC LIMIT 100", $in)]);
        }],
    ];
}
