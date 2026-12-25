<?php
// Part of run.php, inside providers.php: the account check pages, bulk upload, statement comparison and YEEDI's pages, through the real website. Invented data only.
$mode('test'); $post = function (string $path, array $fields, ?string $csv = null) use ($host, &$cookie, &$body): string { // like $go, with a file
    preg_match('/name="_csrf" value="(\w+)"/', $body, $m); $x = 'invented' . bin2hex(random_bytes(6)); $out = '';
    foreach ($fields + ['_csrf' => $m[1] ?? ''] as $k => $v) $out .= "--$x\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
    if ($csv !== null) $out .= "--$x\r\nContent-Disposition: form-data; name=\"file\"; filename=\"a.csv\"\r\nContent-Type: text/csv\r\n\r\n$csv\r\n";
    $body = (string)file_get_contents("http://$host$path", false, stream_context_create(['http' => ['method' => 'POST', 'follow_location' => 0, 'ignore_errors' => true, 'header' => "Cookie: $cookie\r\nContent-Type: multipart/form-data; boundary=$x", 'content' => "$out--$x--\r\n"]]));
    foreach ($http_response_header as $h) if (preg_match('/^Location: (.+)/i', $h, $m)) return $m[1];
    return explode(' ', $http_response_header[0])[1];
};
$rc = []; $enter = function (array $who) use ($signin, $go, $secret, $at, &$rc) { // everyone needs two-step sign-in
    $rc[$who['email']] ??= Auth::enableTwoStep(Db::one('SELECT * FROM users WHERE id=?', [$who['id']]), $secret, $at(0)); $signin($who['email']); $go('/login/code'); $go('/login/code', ['code' => array_shift($rc[$who['email']])]);
};
$count = fn() => (int)Db::one('SELECT COUNT(*) c FROM account_checks')['c']; $last = fn() => Db::one('SELECT * FROM account_checks ORDER BY id DESC LIMIT 1');
$agree = ['purpose' => 'Check for a loan', 'wording' => 'I agree to the check.', 'record' => 'FORM-9', 'days' => '30'];
$form = ['customer_ref' => 'LOAN-WEB', 'country' => 'IN', 'identifier' => 'abcd0000007', 'number' => '9988 7766 0001', 'holder' => 'Zubeda <b>Inventedname', 'method' => ''] + $agree;

// A customer's officer
$enter($B['officer']); $go('/app/accounts/new'); $x = str_contains($body, 'Penny Drop') && str_contains($body, 'INR 2.50'); $r = $go('/app/accounts/new', $form); $ref1 = $last()['reference']; $go($r);
ok('page: a check without a provider reaches level 2, hides the number and is escaped', $x && $r === "/app/accounts/$ref1" && $state($ref1) === '2 BANK_IDENTIFIED' && str_contains($body, 'XXXX0001') && !str_contains($body, '99887766') && !str_contains($body, 'Zubeda <b>') && str_contains($body, 'Zubeda &lt;b&gt;'));
ok('page: level 2 is not shown in green, and existence is not checked', str_contains($body, 't-not_checked">Bank identified') && str_contains($body, 'Not checked'));
$n = $count(); $go('/app/accounts/new'); $a = $go('/app/accounts/new', ['identifier' => 'ABCDO000007'] + $form); $go('/app/accounts/new'); $b = $go('/app/accounts/new', ['method' => 'penny_drop', 'record' => ''] + $form); $go('/app/accounts/new'); $c2 = $go('/app/accounts/new', ['method' => 'penniless'] + $form);
ok('page: a wrong IFSC, no consent record or a method nobody offers saves nothing', [$a, $b, $c2] === ['422', '422', '422'] && $count() === $n && str_contains($body, 'No provider is connected'));
$go('/app/accounts/new'); $r = $go('/app/accounts/new', ['method' => 'penny_drop', 'holder' => 'Zubeda Inventedname'] + $form); $ref2 = $last()['reference']; $q = $state($ref2); $worker(); $hurry(); $worker(); $go($r);
ok('page: with consent the check goes to the provider and comes back with level 5, marked as a test', $q === '2 PROCESSING' && $state($ref2) === '5 NAME_MATCHED' && str_contains($body, 'TEST ONLY') && str_contains($body, 'ZUBEDA INVENTEDNAME') && str_contains($body, '5 of 5'));
$go("/app/accounts/$ref2/withdraw", []); $go("/app/accounts/$ref2"); ok('page: a withdrawal is recorded and shown', str_contains($body, 'Withdrawn') && AccountCheck::consent($see($ref2))['withdrawn_at'] !== null);
$go('/app/accounts/new'); $r = $go('/app/accounts/new', ['method' => 'penny_drop', 'number' => '998877660002'] + $form); $ref3 = $last()['reference']; $worker(); $hurry(); $worker(); $go($r); $own = str_contains($body, 'Decide this check'); $x = $go("/app/accounts/$ref3/review", ['decision' => 'accepted', 'note' => 'I say so']);
ok('page: an officer cannot decide', $state($ref3) === '3 MISMATCH' && !$own && $x === '403' && $see($ref3)['review_decision'] === null);
$go('/app/accounts?q=LOAN-WEB&status=MISMATCH'); ok('page: the list can be searched', str_contains($body, $ref3) && !str_contains($body, $ref2) && !preg_match('/9988776/', $body));

// Compared with a statement
file_put_contents("$dir/pg.csv", file_get_contents("$S/clean.csv") . "\n\n\n"); $cs = Verification::create($w, ['name' => 'pg.csv', 'tmp_name' => "$dir/pg.csv", 'size' => filesize("$dir/pg.csv"), 'error' => 0], ['customer_ref' => 'LOAN-PG'] + $meta, '');
$cmpr = fn(array $m) => array_column(AccountCheck::comparison($see(AccountCheck::create($w, $m + ['case' => $cs, 'method' => ''] + $in))), 3);
ok('statement comparison: the same, different, and never the name', $cmpr(['number' => '5000001234', 'identifier' => 'HDFC0000000']) === ['same', 'same', 'same', 'not_checked'] && $cmpr(['number' => '5000009999', 'identifier' => 'ICIC0000001']) === ['different', 'different', 'different', 'not_checked']);
ok('statement comparison: what is not known is not checked', $cmpr(['number' => '12345', 'identifier' => 'ABCD0000007']) === ['not_checked', 'not_checked', 'different', 'not_checked'] && AccountCheck::comparison($see($ref1)) === []);
$go("/app/accounts/new?case=$cs"); $x = str_contains($body, $cs) && str_contains($body, 'LOAN-PG'); $go('/app/accounts/new', ['case' => $cs, 'number' => '5000001234'] + $form); $go("/app/accounts/{$last()['reference']}");
ok('statement comparison: opened from the statement, and shown with its limits', $x && str_contains($body, 'proves nothing about the statement') && str_contains($body, 'Different'));

// Bulk
$head = "customer_ref,ifsc,account_number,holder,consent_record\n"; $two = $head . "L-1,ABCD0000007,998877660001,Zubeda Inventedname,F-1\nL-2,ABCD0000007,998877660002,Zubeda Inventedname,F-2\n"; $bulk = ['country' => 'IN', 'method' => 'penny_drop'] + $agree; $n = $count();
$go('/app/accounts/bulk'); $a = $post('/app/accounts/bulk', $bulk, $head . "L-1,ABCD0000007,998877660001,A B,F-1\nL-2,WRONG,9988,A B,F-2\nL-3,ABCD0000007,99887766,A B,\n"); $msg = $body;
ok('bulk: one wrong line saves nothing, and each wrong line is named', $a === '422' && $count() === $n && str_contains($msg, 'Line 3') && str_contains($msg, 'Line 4') && !str_contains($msg, 'Line 2:'));
$go('/app/accounts/bulk'); $r = $post('/app/accounts/bulk', $bulk, "\xEF\xBB\xBF$two"); $made = $count() - $n; $go($r); $shown2 = substr_count($body, 'href="/app/accounts/FT-AC-'); $worker(); $hurry(); $worker(); $st = array_map(fn($x) => "{$x['level_no']} {$x['status']}", Db::all('SELECT * FROM account_checks ORDER BY id DESC LIMIT 2'));
ok('bulk: each line becomes a check with its own consent record and result', $made === 2 && $shown2 === 2 && $st === ['3 MISMATCH', '5 NAME_MATCHED'] && AccountCheck::consent($last())['record_ref'] === 'F-2');
$go('/app/accounts/bulk'); $a = $post('/app/accounts/bulk', $bulk, $two); ok('bulk: the same file again makes nothing and costs nothing', $a === '422' && str_contains($body, 'uploaded before') && $count() === $n + 2);
$id2 = $last()['id']; $k2 = $last()['idempotency_key']; Db::q('UPDATE account_checks SET idempotency_key=NULL WHERE id=?', [$id2]); $go('/app/accounts/bulk'); $post('/app/accounts/bulk', $bulk, $two); ok('bulk: a file that stopped half-way continues with the missing line only', $count() === $n + 3 && $last()['idempotency_key'] === $k2);
$many = $head . str_repeat("L-1,ABCD0000007,998877660001,A B,F-1\n", AccountCheck::BULK_MAX + 1);
ok('bulk: too many lines, missing columns or a wrong character set are refused', throws(fn() => AccountCheck::bulk($w, $many, 'IN', '', '', '', 0), 'at most') && throws(fn() => AccountCheck::bulk($w, "a,b\n1,2\n", 'IN', '', '', '', 0), 'must name these columns') && throws(fn() => AccountCheck::bulk($w, $head . "L-1,ABCD0000007,99887766,Jos\xE9,F\n", 'IN', '', '', '', 0), 'UTF-8') && throws(fn() => AccountCheck::bulk($w, $head, 'IN', '', '', '', 0), 'no lines'));

// Others
Db::q('UPDATE users SET password_hash=? WHERE id=?', [password_hash('test-password-1', PASSWORD_DEFAULT), $B['reviewer']['id']]); $enter($B['reviewer']); $go('/app/review'); $x = str_contains($body, $ref3); $a = [$go('/app/accounts/new'), $go('/app/accounts/bulk')]; $go("/app/accounts/$ref3"); $go("/app/accounts/$ref3/review", ['decision' => 'accepted', 'note' => 'Maiden name, seen on the passport']); $go("/app/accounts/$ref3");
ok('page: a reviewer finds it in the queue and decides, and the level stays', $x && $a === ['403', '403'] && $state($ref3) === '3 MISMATCH' && $see($ref3)['review_decision'] === 'accepted' && str_contains($body, 'Decision by a person'));
$oper = ['/app/operator/providers', '/app/operator/countries', '/app/operator/usage'];
$enter($A['officer']); $go('/app/accounts'); $x = !str_contains($body, 'FT-AC-'); $go('/app/accounts/new');
ok('page: another organisation sees no check, and cannot change or compare', $x && $go("/app/accounts/$ref1") === '404' && $go('/app/accounts/new') === '200' && $go("/app/accounts/$ref1/withdraw", []) === '404' && $go("/app/accounts/new?case=$cs") === '404' && array_map($go, $oper) === ['403', '403', '403']);
$cookie = ''; ok('page: nobody opens them without signing in', $go('/app/accounts') === '/login' && $go("/app/accounts/$ref1") === '/login' && $go($oper[0]) === '/login');

// YEEDI's administrators
$ops = []; foreach (['one', 'two'] as $z) { $ops[$z] = Db::one('SELECT * FROM users WHERE id=?', [Db::insert('users', ['tenant_id' => $opUser['tenant_id'], 'name' => "Op $z", 'email' => "$z@operator.test", 'password_hash' => password_hash('test-password-1', PASSWORD_DEFAULT), 'role' => 'admin', 'created_at' => now()])]); }
$enter($ops['one']); $x = array_map($go, $oper); $go($oper[2]); $use = $body;
ok('YEEDI pages: usage shows counts, and no reference, name or number', $x === ['200', '200', '200'] && str_contains($use, 'Cashfree') && !preg_match('/FT-AC-|LOAN-|zubeda|9988776/i', $use) && $go("/app/accounts/$ref1") === '404');
$pv = '/app/operator/providers'; $cfg = ['name' => 'Cashfree', 'sandbox_url' => 'https://sandbox.cashfree.com/verification', 'production_url' => 'https://api.cashfree.com/verification', 'timeout_seconds' => '30', 'max_retries' => '1', 'calls_per_minute' => '60', 'contract_note' => 'Invented contract 1']; $prow = fn() => Db::one("SELECT * FROM providers WHERE code='cashfree'");
$go($pv); $go("$pv/cashfree/save", ['sandbox_url' => 'https://evil.example.test/'] + $cfg); $go($pv); $x = str_contains($body, 'belong to cashfree.com') && str_starts_with($prow()['sandbox_url'], 'http://127.'); $go("$pv/cashfree/save", $cfg); $go($pv);
ok('YEEDI pages: keys can only go to the provider’s own domain', $x && $prow()['sandbox_url'] === $cfg['sandbox_url']);
$go("$pv/cashfree/status", ['do' => 'approve']); $s0 = $prow()['status']; $go($pv); $go("$pv/cashfree/status", ['do' => 'ask']); $go($pv); $go("$pv/cashfree/status", ['do' => 'approve']); $s1 = $prow()['status']; $enter($ops['two']); $go($pv); $go("$pv/cashfree/status", ['do' => 'approve']); $s2 = $prow()['status'];
ok('YEEDI pages: production needs two different people', [$s0, $s1, $s2] === ['sandbox', 'sandbox', 'production'] && $prow()['production_approved_by'] == $ops['two']['id']);
$go($pv); $go("$pv/cashfree/save", ['production_url' => 'https://api.cashfree.com/other'] + $cfg); ok('YEEDI pages: another address ends the approval', $prow()['status'] === 'paused' && $prow()['production_approved_by'] === null);
$go($pv); $go("$pv/cashfree/keys", ['environment' => 'sandbox', 'client_id' => 'page-invented-id-1', 'client_secret' => 'page-invented-secret-77']); $go($pv);
ok('YEEDI pages: keys are saved, and never shown or logged again', str_contains($body, 'ends in t-77') && !preg_match('/page-invented/', $body . $everything() . file_get_contents("$dir/srv.log")));
$go("$pv/cashfree/method", ['country' => 'IN', 'method' => 'penny_drop', 'on' => '1', 'cost' => '3.25', 'currency' => 'inr']); $m1 = Db::one('SELECT * FROM provider_methods WHERE provider_id=?', [$cf]); $go($pv); $go("$pv/cashfree/method", ['country' => 'IN', 'method' => 'penniless', 'on' => '1', 'cost' => '1', 'currency' => 'INR']);
ok('YEEDI pages: a price is saved, and a method the provider lacks is refused', Money::parse((string)$m1['cost']) === 325 && $m1['currency'] === 'INR' && Db::one('SELECT COUNT(*) c FROM provider_methods WHERE provider_id=?', [$cf])['c'] == 1);
$go($oper[1]); $go("$oper[1]/IN", ['is_active' => '0', 'name_partial_min' => '85']); $x = Db::one("SELECT * FROM countries WHERE code='IN'"); $go($oper[1]); $go("$oper[1]/IN", ['is_active' => '1', 'name_partial_min' => '20']); $go($oper[1]); $msg = $body; $go("$oper[1]/IN", ['is_active' => '1', 'name_partial_min' => '80']);
ok('YEEDI pages: a country is switched and its limit kept within bounds', $x['is_active'] == 0 && $x['name_partial_min'] == 85 && str_contains($msg, 'between 50 and 100') && Db::one("SELECT * FROM countries WHERE code='IN'")['is_active'] == 1);
$log = implode(' ', array_column(Db::all('SELECT action FROM audit_events WHERE tenant_id=?', [$opUser['tenant_id']]), 'action'));
ok('YEEDI pages: every change is in the audit log', !array_filter(['provider_saved', 'provider_ask', 'provider_approve', 'provider_keys_saved', 'provider_method_saved', 'country_saved'], fn($x) => !str_contains($log, $x)) && audit_broken_at((int)$opUser['tenant_id']) === null);
require __DIR__ . '/countries.php';
$r = $ref1; // the tests that follow use it
