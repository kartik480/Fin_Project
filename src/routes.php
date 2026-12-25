<?php
declare(strict_types=1);

const REF = '(FT-IN-\d{8}-[A-F0-9]{10})';
const ENQUIRY = ['demo' => 'A demonstration', 'sales' => 'Pricing or a contract', 'global' => 'A country outside India', 'other' => 'Something else'];

function owned(array $u, string $ref): array
{
    return Verification::find((int)$u['tenant_id'], $ref) ?? fail(404, 'Verification not found', 'Check the reference. You can only open cases from your own organisation.');
}

function csv_out(string $name, array $head, iterable $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$name\"");
    $o = fopen('php://output', 'w');
    fputcsv($o, $head, ',', '"', '');
    // A leading quote stops Excel from running text as a formula.
    foreach ($rows as $r) fputcsv($o, array_map(fn($c) => is_string($c) && preg_match('/^[=+@\t\r]|^-(?![\d.]+$)/', $c) ? "'$c" : $c, $r), ',', '"', '');
}

require __DIR__ . '/account_routes.php';

function routes(): array
{
    $page = fn(string $v, string $t) => fn() => view($v, ['title' => $t], 'public');
    return [
        // ---- Public website ----
        ['GET', '/', $page('home', 'Bank statement verification for Indian lenders')],
        ['GET', '/about', $page('about', 'About')],
        ['GET', '/services', $page('services', 'What it checks')],
        ['GET', '/india', $page('india', 'India services')],
        ['GET', '/global', $page('global', 'Global services')],
        ['GET', '/solutions/(banking|fintech|government|enterprise)', fn(string $s) => view('solutions', ['title' => ucfirst($s) . ' solutions', 'which' => $s], 'public')],
        ['GET', '/pricing', $page('pricing', 'Pricing')],
        ['GET', '/security', $page('security', 'Security')],
        ['GET', '/developers', $page('developers', 'API for developers')],
        ['GET', '/contact', fn() => view('contact', ['title' => 'Contact', 'error' => null, 'about' => query('about')], 'public')],
        ['POST', '/contact', function () {
            $d = ['name' => input('name', 120), 'organisation' => input('organisation', 160), 'email' => input('email', 190), 'message' => input('message', 1000)];
            $recent = Db::one('SELECT COUNT(*) c FROM demo_requests WHERE ip=? AND created_at>?', [ip(), gmdate('Y-m-d H:i:s', time() - 3600)])['c'];
            $error = !$d['name'] || !$d['organisation'] ? 'Enter your name and organisation.'
                : (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) ? 'Enter a valid email address.' : ($recent >= 5 ? 'Too many requests from this connection. Try again in an hour.' : null));
            if ($error) { http_response_code(422); view('contact', ['title' => 'Contact', 'error' => $error, 'about' => input('about')], 'public'); return; }
            $d['message'] = clip('[' . (ENQUIRY[input('about')] ?? ENQUIRY['demo']) . '] ' . $d['message'], 1000);
            Db::insert('demo_requests', $d + ['ip' => ip(), 'created_at' => now()]);
            flash('Request received. We will reply to ' . $d['email'] . '.');
            redirect('/contact');
        }],
        ['GET', '/check-report', fn() => view('check_report', ['title' => 'Check a report', 'result' => null, 'tried' => false], 'public')],
        ['POST', '/check-report', fn() => view('check_report', ['title' => 'Check a report', 'tried' => true, 'result' => Verification::checkReport(input('reference', 40), input('code', 60))], 'public')],
        ['GET', '/login', fn() => Auth::user() ? redirect('/app') : view('login', ['title' => 'Sign in', 'error' => null], 'public')],
        ['POST', '/login', function () {
            $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $error = Auth::login(input('email', 190), $pw);
            if (!$error) redirect(Auth::pending() ? '/login/code' : '/app');
            http_response_code(401);
            view('login', ['title' => 'Sign in', 'error' => $error], 'public');
        }],
        ['GET', '/login/code', fn() => Auth::pending() ? view('login_code', ['title' => 'Enter your code', 'error' => null], 'public') : redirect('/login')],
        ['POST', '/login/code', function () {
            $u = Auth::pending() ?? redirect('/login');
            if ($error = Auth::secondFactor($u, input('code', 20))) {
                http_response_code(401);
                view('login_code', ['title' => 'Enter your code', 'error' => $error], 'public');
                return;
            }
            Auth::start($u);
            audit((int)$u['tenant_id'], $u['email'], 'login');
            redirect('/app');
        }],
        ['POST', '/logout', function () { if ($u = Auth::user()) audit((int)$u['tenant_id'], $u['email'], 'logout'); Auth::logout(); redirect('/login'); }],

        // ---- Application ----
        ['GET', '/app', function () {
            $u = Auth::need(); $t = $u['tenant_id'];
            $by = array_column(Db::all('SELECT status, COUNT(*) c FROM verifications WHERE tenant_id=? GROUP BY status', [$t]), 'c', 'status');
            $month = Db::one('SELECT COUNT(*) c FROM verifications WHERE tenant_id=? AND created_at>=?', [$t, gmdate('Y-m-01 00:00:00')])['c'];
            $broken = Db::one("SELECT COUNT(DISTINCT verification_id) c FROM findings WHERE tenant_id=? AND dimension='reconciliation' AND result='failed'", [$t])['c'];
            $recent = Db::all('SELECT * FROM verifications WHERE tenant_id=? ORDER BY id DESC LIMIT 8', [$t]);
            $asked = Auth::can('create') ? Db::all("SELECT * FROM verifications WHERE tenant_id=? AND status='info_requested' AND (created_by=? OR created_by IS NULL) ORDER BY id LIMIT 50", [$t, $u['id']]) : [];
            view('dashboard', ['title' => 'Dashboard'] + compact('by', 'month', 'broken', 'recent', 'asked'));
        }],
        ['GET', '/app/verifications', function () {
            $u = Auth::need(); $w = 'tenant_id=?'; $p = [$u['tenant_id']];
            $status = query('status'); $q = query('q'); $pg = min(100000, max(1, (int)query('page')));
            if (in_array($status, Verification::STATUSES, true)) { $w .= ' AND status=?'; $p[] = $status; }
            if ($q !== '') { $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%'; $w .= " AND (reference LIKE ? ESCAPE '!' OR customer_ref LIKE ? ESCAPE '!' OR bank_name LIKE ? ESCAPE '!')"; array_push($p, $like, $like, $like); }
            $total = (int)Db::one("SELECT COUNT(*) c FROM verifications WHERE $w", $p)['c'];
            $rows = Db::all("SELECT * FROM verifications WHERE $w ORDER BY id DESC LIMIT 25 OFFSET " . ($pg - 1) * 25, $p);
            view('verifications', ['title' => 'Verifications'] + compact('rows', 'total', 'status', 'q', 'pg'));
        }],
        ['GET', '/app/new', function () { Auth::need('create'); view('new', ['title' => 'New verification', 'error' => null]); }],
        ['POST', '/app/new', function () {
            $u = Auth::need('create'); set_time_limit(300);
            $pw = is_string($_POST['pdf_password'] ?? null) ? $_POST['pdf_password'] : '';
            try {
                $ref = Verification::create(['tenant_id' => $u['tenant_id'], 'created_by' => $u['id'], 'api_key_id' => null, 'actor' => $u['email']], $_FILES['statement'] ?? [],
                    ['customer_ref' => input('customer_ref', 80), 'legal_basis' => input('legal_basis', 30), 'consent_note' => input('consent_note')], $pw);
            } catch (StatementError $x) { http_response_code($x->getCode() ?: 422); view('new', ['title' => 'New verification', 'error' => $x->getMessage()]); return; }
            redirect("/app/verifications/$ref");
        }],
        ['GET', '/app/verifications/' . REF, function (string $ref) {
            $u = Auth::need(); $v = owned($u, $ref);
            audit((int)$u['tenant_id'], $u['email'], 'verification_viewed', $ref);
            $findings = Verification::findingsFor($v);
            view('show', ['title' => $ref, 'v' => $v, 'findings' => $findings, 'results' => Verification::results($findings), 'final' => Verification::finalStatus($findings), 'txns' => Verification::transactions($v), 'sum' => json_decode($v['summary_json'], true), 'history' => Verification::history($v), 'steps' => Verification::steps($u, $v), 'u' => $u]);
        }],
        ['POST', '/app/verifications/' . REF . '/review', function (string $ref) {
            $u = Auth::need(); $v = owned($u, $ref); // decide() checks the role, because the uploader may reply
            try { Verification::decide($u, $v, input('decision', 20), input('note', 500)); flash('Saved. A new report version is ready.'); }
            catch (StatementError $x) { flash($x->getMessage(), 'bad'); }
            redirect("/app/verifications/$ref");
        }],
        ['GET', '/app/verifications/' . REF . '/document', function (string $ref) {
            $u = Auth::need(); $v = owned($u, $ref);
            if (!$v['storage_name']) fail(410, 'Document deleted', 'The file was removed under the retention policy. The results are still here.');
            $bytes = Vault::get($v['storage_name'], $ref);
            audit((int)$u['tenant_id'], $u['email'], 'document_downloaded', $ref);
            header('Content-Type: application/octet-stream');
            header("Content-Disposition: attachment; filename=\"$ref.{$v['file_type']}\"");
            echo $bytes;
        }],
        ['GET', '/app/verifications/' . REF . '/evidence', function (string $ref) {
            $u = Auth::need(); $v = owned($u, $ref);
            $findings = [];
            foreach (Verification::findingsFor($v) as $f) if (in_array($f['result'], ['failed', 'warning'], true)) $findings[(int)substr(strrchr($f['evidence_id'], 'E'), 1)] = $f; // box number = evidence number
            $pages = Verification::withFile($v, fn($path) => Forensics::evidence($path, $findings, Verification::transactions($v)));
            view('evidence', ['title' => "Evidence $ref"] + compact('v', 'findings', 'pages'), 'print');
        }],
        ['GET', '/app/verifications/' . REF . '/page/(\d{1,4})', function (string $ref, string $page) {
            $u = Auth::need(); $v = owned($u, $ref);
            $png = Verification::withFile($v, fn($path) => Forensics::image($path, (int)$page));
            if (!$png) fail(404, 'Page not available', 'This page could not be drawn.');
            audit((int)$u['tenant_id'], $u['email'], 'page_viewed', $ref, "page=$page");
            header('Content-Type: image/png');
            echo $png;
        }],
        ['GET', '/app/verifications/' . REF . '/transactions', function (string $ref) {
            $u = Auth::need(); $v = owned($u, $ref);
            audit((int)$u['tenant_id'], $u['email'], 'transactions_exported', $ref);
            csv_out("$ref-transactions.csv", ['No', 'Date', 'Description', 'Debit', 'Credit', 'Balance', 'Expected balance', 'Channel', 'Category', 'Page', 'Line'],
                array_map(fn($t) => [$t['seq'], $t['txn_date'], $t['narration'] ?? '[' . Verification::REMOVED . ']', $t['debit'], $t['credit'], $t['balance'], $t['expected_balance'], $t['channel'], $t['category'], $t['page_no'], $t['source_line']], Verification::transactions($v)));
        }],
        ['GET', '/app/verifications/' . REF . '/report', function (string $ref) {
            $u = Auth::need(); $v = owned($u, $ref); $r = Verification::report($v);
            if (query('format') === 'pdf') {
                if (!hash_equals($r['seal'], Verification::sealOf($r['snapshot_json'], (int)$r['version_no']))) fail(409, 'Report does not match its check code', 'The saved report was changed outside the application. Tell your administrator.');
                $pdf = ReportPdf::make($r);
                audit((int)$u['tenant_id'], $u['email'], 'report_downloaded', $ref, 'format=pdf version=' . $r['version_no']);
                header('Content-Type: application/pdf');
                header("Content-Disposition: attachment; filename=\"$ref-report-v{$r['version_no']}.pdf\"");
                echo $pdf;
                return;
            }
            audit((int)$u['tenant_id'], $u['email'], 'report_opened', $ref, 'version=' . $r['version_no']);
            if (query('format') === 'json') {
                header("Content-Disposition: attachment; filename=\"$ref-report.json\"");
                json_out(200, ['version' => (int)$r['version_no'], 'check_code' => Verification::code($r['seal']), 'report' => json_decode($r['snapshot_json'], true)]);
            }
            view('report', ['title' => "Report $ref", 'r' => $r, 'd' => json_decode($r['snapshot_json'], true), 'tenant' => $u['tenant_name']], 'print');
        }],
        ['GET', '/app/verifications/' . REF . '/income', function (string $ref) { $u = Auth::need(); view('income', ['title' => "Income $ref", 'v' => owned($u, $ref), 'error' => null]); }],
        ['POST', '/app/verifications/' . REF . '/income', function (string $ref) {
            $u = Auth::need(); $v = owned($u, $ref);
            $d = ['applicant' => input('applicant', 120), 'employer' => input('employer', 120), 'designation' => input('designation', 120), 'residence' => input('residence', 200), 'start' => input('start', 10), 'basis' => input('basis', 10)];
            $pay = Money::parse(input('salary', 20)); $day = DateTime::createFromFormat('!Y-m-d', $d['start']);
            $error = match (true) {
                $d['applicant'] === '' || $d['employer'] === '' => 'Enter the applicant and the employer.',
                !$pay || $pay < 0 => 'Enter the monthly salary as an amount, such as 70,000.',
                !isset(Income::BASIS[$d['basis']]) => 'Choose whether the salary is take-home or gross pay.',
                $d['start'] !== '' && (!$day || $day->format('Y-m-d') !== $d['start']) => 'Enter the start date as a date.',
                default => null,
            };
            if ($error) { http_response_code(422); view('income', ['title' => "Income $ref"] + compact('v', 'error')); return; }
            audit((int)$u['tenant_id'], $u['email'], 'income_report_made', $ref); // the declared details are not saved or logged
            view('income_report', ['title' => "Income report $ref", 'tenant' => $u['tenant_name'], 'pay' => $pay, 'final' => Verification::finalStatus(Verification::findingsFor($v)),
                'r' => Income::compare(Verification::transactions($v), $d['employer'], $pay, $d['basis'], $v['period_from'], $v['period_to'])] + compact('v', 'd'), 'print');
        }],
        ['GET', '/app/review', function () {
            $u = Auth::need('review');
            view('review', ['title' => 'Review queue', 'u' => $u, 'rows' => Db::all("SELECT v.*, u.name AS maker FROM verifications v LEFT JOIN users u ON u.id=v.created_by WHERE v.tenant_id=? AND v.status IN ('pending_review','escalated','info_requested') ORDER BY v.id LIMIT 200", [$u['tenant_id']]),
                'checks' => Db::all('SELECT c.*, u.name AS maker FROM account_checks c LEFT JOIN users u ON u.id=c.created_by WHERE c.tenant_id=? AND c.status IN (' . REVIEWABLE . ') AND c.review_decision IS NULL ORDER BY c.id LIMIT 200', [$u['tenant_id']])]);
        }],

        ['GET', '/app/number-check', function () { Auth::need(); view('number_check', ['title' => 'Number check', 'type' => '', 'result' => null, 'error' => null]); }],
        ['POST', '/app/number-check', function () {
            // The number stays in this request: never in flash(), the audit entry or an error message.
            $u = Auth::need(); $raw = is_string($_POST['number'] ?? null) ? $_POST['number'] : ''; $type = input('type', 10); $number = NumberCheck::clean($raw); $result = null;
            $error = match (true) {
                NumberCheck::mayBeAadhaar($raw) => 'This page does not accept Aadhaar numbers. Nothing was saved.',
                !isset(NumberCheck::TYPES[$type]) => 'Choose the type of number.',
                $number === '' => 'Enter a number.',
                default => null,
            };
            if ($error) http_response_code(422);
            else { $result = NumberCheck::check($type, $number); audit((int)$u['tenant_id'], $u['email'], 'number_format_checked', '', "type=$type result=" . ($result['wrong'] ? 'wrong' : 'right')); }
            view('number_check', ['title' => 'Number check'] + compact('type', 'result', 'error'));
        }],

        ...account_routes(),

        // ---- Administration ----
        ['GET', '/app/users', function () { $u = Auth::need('manage'); view('users', ['title' => 'Users', 'u' => $u, 'rows' => Db::all('SELECT * FROM users WHERE tenant_id=? ORDER BY id', [$u['tenant_id']])]); }],
        ['POST', '/app/users', function () {
            $u = Auth::need('manage'); $email = strtolower(input('email', 190)); $name = input('name', 120); $role = input('role', 20); $pw = (string)($_POST['password'] ?? '');
            $err = !$name || !filter_var($email, FILTER_VALIDATE_EMAIL) ? 'Enter a name and a valid email.' : (!isset(Auth::ROLES[$role]) ? 'Choose a role.' : Auth::passwordProblem($pw));
            if (!$err && Db::one('SELECT id FROM users WHERE email=?', [$email])) $err = 'That email cannot be used. Try another one.';
            if ($err) flash($err, 'bad');
            else {
                Db::insert('users', ['tenant_id' => $u['tenant_id'], 'name' => $name, 'email' => $email, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'role' => $role, 'created_at' => now()]);
                audit((int)$u['tenant_id'], $u['email'], 'user_added', $email, "role=$role");
                flash("$name can now sign in.");
            }
            redirect('/app/users');
        }],
        ['POST', '/app/users/(\d+)/toggle', function (string $id) {
            $u = Auth::need('manage'); $x = Db::one('SELECT * FROM users WHERE id=? AND tenant_id=?', [$id, $u['tenant_id']]);
            if (!$x || $x['id'] == $u['id']) flash('You cannot switch off your own account.', 'bad');
            else {
                Db::q('UPDATE users SET is_active=? WHERE id=? AND tenant_id=?', [$x['is_active'] ? 0 : 1, $id, $u['tenant_id']]);
                audit((int)$u['tenant_id'], $u['email'], $x['is_active'] ? 'user_disabled' : 'user_enabled', $x['email']);
                flash($x['name'] . ($x['is_active'] ? ' can no longer sign in.' : ' can sign in again.'));
            }
            redirect('/app/users');
        }],
        ['POST', '/app/users/(\d+)/reset-two-step', function (string $id) {
            $u = Auth::need('manage'); $x = Db::one('SELECT * FROM users WHERE id=? AND tenant_id=? AND totp_secret IS NOT NULL', [$id, $u['tenant_id']]);
            if (!$x || $x['id'] == $u['id']) flash('Two-step sign-in was not reset. Use Your account for your own.', 'bad');
            else { Auth::disableTwoStep($x, $u['email']); flash($x['name'] . ' can sign in with a password and set it up again.'); }
            redirect('/app/users');
        }],
        ['GET', '/app/api-keys', function () { $u = Auth::need('manage'); $new = $_SESSION['new_key'] ?? null; unset($_SESSION['new_key']); view('keys', ['title' => 'API keys', 'new' => $new, 'rows' => Db::all('SELECT * FROM api_keys WHERE tenant_id=? ORDER BY id DESC', [$u['tenant_id']])]); }],
        ['POST', '/app/api-keys', function () {
            $u = Auth::need('manage'); $label = input('label', 100);
            if (!$label) { flash('Name the system that will use this key.', 'bad'); redirect('/app/api-keys'); }
            $key = 'ft_' . bin2hex(random_bytes(24));
            Db::insert('api_keys', ['tenant_id' => $u['tenant_id'], 'label' => $label, 'key_prefix' => substr($key, 0, 9), 'key_hash' => hash('sha256', $key), 'created_at' => now()]);
            audit((int)$u['tenant_id'], $u['email'], 'api_key_created', $label);
            $_SESSION['new_key'] = $key;
            redirect('/app/api-keys');
        }],
        ['POST', '/app/api-keys/(\d+)/revoke', function (string $id) {
            $u = Auth::need('manage'); $k = Db::one('SELECT * FROM api_keys WHERE id=? AND tenant_id=?', [$id, $u['tenant_id']]);
            if ($k) { Db::q('UPDATE api_keys SET is_active=0 WHERE id=?', [$id]); audit((int)$u['tenant_id'], $u['email'], 'api_key_revoked', $k['label']); flash('Key revoked. Systems using it are cut off now.'); }
            redirect('/app/api-keys');
        }],
        ['GET', '/app/audit', function () {
            $u = Auth::need('audit'); $pg = min(100000, max(1, (int)query('page')));
            $total = (int)Db::one('SELECT COUNT(*) c FROM audit_events WHERE tenant_id=?', [$u['tenant_id']])['c'];
            view('audit', ['title' => 'Audit log', 'pg' => $pg, 'total' => $total, 'broken' => audit_broken_at((int)$u['tenant_id']), 'rows' => Db::all('SELECT * FROM audit_events WHERE tenant_id=? ORDER BY id DESC LIMIT 50 OFFSET ' . ($pg - 1) * 50, [$u['tenant_id']])]);
        }],
        ['GET', '/app/account', fn() => view('account', ['title' => 'Your account', 'u' => Auth::need()])],
        ['POST', '/app/account', function () {
            $u = Auth::need(); $new = (string)($_POST['new_password'] ?? '');
            $err = !password_verify((string)($_POST['password'] ?? ''), $u['password_hash']) ? 'Your current password is not correct.' : Auth::passwordProblem($new);
            if ($err) { flash($err, 'bad'); redirect('/app/account'); }
            Db::q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            audit((int)$u['tenant_id'], $u['email'], 'password_changed');
            Auth::start(Db::one('SELECT * FROM users WHERE id=?', [$u['id']]));
            flash('Password changed. Other devices are signed out.');
            redirect('/app/account');
        }],

        ['GET', '/app/two-step', function () {
            $u = Auth::need(null, true); $codes = $_SESSION['new_codes'] ?? null; unset($_SESSION['new_codes']);
            if ($u['totp_secret'] === null) $_SESSION['totp_new'] ??= random_bytes(20);
            view('two_step', ['title' => 'Two-step sign-in', 'u' => $u, 'codes' => $codes, 'key' => Totp::base32($_SESSION['totp_new'] ?? ''), 'left' => Db::one('SELECT COUNT(*) c FROM recovery_codes WHERE user_id=?', [$u['id']])['c']]);
        }],
        ['POST', '/app/two-step', function () {
            $u = Auth::need(null, true); $secret = $_SESSION['totp_new'] ?? null;
            if ($u['totp_secret'] !== null || !$secret) redirect('/app/two-step');
            if (!password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) { flash('Your current password is not correct.', 'bad'); redirect('/app/two-step'); }
            $codes = Auth::enableTwoStep($u, $secret, input('code', 20));
            if (!$codes) { flash('That code is not correct. Check the key and the time on your phone.', 'bad'); redirect('/app/two-step'); }
            Auth::start(Db::one('SELECT * FROM users WHERE id=?', [$u['id']]));
            $_SESSION['new_codes'] = $codes;
            redirect('/app/two-step');
        }],
        ['POST', '/app/two-step/off', function () {
            $u = Auth::need();
            if ($u['totp_secret'] === null) redirect('/app/two-step');
            $err = !password_verify((string)($_POST['password'] ?? ''), $u['password_hash']) ? 'Your current password is not correct.' : Auth::secondFactor($u, input('code', 20));
            if ($err) { flash($err, 'bad'); redirect('/app/two-step'); }
            Auth::disableTwoStep($u, $u['email']);
            Auth::start(Db::one('SELECT * FROM users WHERE id=?', [$u['id']]));
            flash('Two-step sign-in is off.');
            redirect('/app/two-step');
        }],

        // ---- API ----
        ['POST', '/api/v1/india/bank-statements', function () {
            $k = Auth::apiKey(); set_time_limit(300); $t = (int)$k['tenant_id']; $idem = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
            if (!preg_match('/^[\w.:-]{8,100}$/', $idem)) json_out(400, ['error' => 'idempotency_key_required', 'message' => 'Send an Idempotency-Key header of 8 to 100 letters, digits or . : _ -']);
            $same = fn() => Db::one('SELECT * FROM verifications WHERE tenant_id=? AND idempotency_key=?', [$t, $idem]);
            if ($v = $same()) json_out(200, Verification::snapshot($v));
            try {
                $ref = Verification::create(['tenant_id' => $t, 'created_by' => null, 'api_key_id' => $k['id'], 'actor' => 'api:' . $k['label']], $_FILES['statement'] ?? [],
                    ['customer_ref' => input('customer_ref', 80), 'legal_basis' => input('legal_basis', 30), 'consent_note' => input('consent_note')], (string)($_POST['pdf_password'] ?? ''), $idem);
            } catch (StatementError $x) { json_out($x->getCode() ?: 422, ['error' => $x->getCode() ? 'scanner_unavailable' : 'statement_rejected', 'message' => $x->getMessage()]); }
            catch (PDOException $x) { if ($v = $same()) json_out(200, Verification::snapshot($v)); throw $x; } // two identical calls at once
            json_out(201, Verification::snapshot(Verification::find($t, $ref)));
        }],
        ['GET', '/api/v1/india/bank-statements/' . REF, function (string $ref) {
            $k = Auth::apiKey();
            $v = Verification::find((int)$k['tenant_id'], $ref) ?? json_out(404, ['error' => 'not_found', 'message' => 'No verification with this reference.']);
            audit((int)$k['tenant_id'], 'api:' . $k['label'], 'verification_viewed', $ref);
            json_out(200, Verification::snapshot($v));
        }],
        // Checked by its signature, in the worker, and not by an API key.
        ['POST', '/api/v1/bank-verification/webhooks/([a-z]{2,30})', function (string $provider) {
            $code = Provider::takeWebhook($provider, ['x-webhook-timestamp' => $_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '', 'x-webhook-signature' => $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? ''], (string)file_get_contents('php://input', false, null, 0, 65537));
            json_out($code, $code === 200 ? ['received' => true] : ['error' => 'not_accepted', 'message' => 'This message was not accepted.']);
        }],
    ];
}
