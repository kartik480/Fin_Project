<?php
// Part of run.php, inside accounts.php: provider keys, the worker, Cashfree's adapter and webhooks, against tests/fake-provider.php. Nothing leaves this PC.
$fd = "$dir-fake"; mkdir($fd); $sock = stream_socket_server('tcp://127.0.0.1:0'); $fh = stream_socket_get_name($sock, false); fclose($sock);
$fsrv = proc_open([PHP_BINARY, '-d', 'opcache.enable=0', '-S', $fh, __DIR__ . '/fake-provider.php'], [['pipe', 'r'], ['file', "$fd/srv.txt", 'w'], ['file', "$fd/srv.txt", 'a']], $fp, null, ['FAKE_DIR' => $fd] + getenv(), ['bypass_shell' => true]);
register_shutdown_function(fn() => is_resource($fsrv) && proc_terminate($fsrv));
for ($i = 0; $i < 50 && !($x = @stream_socket_client("tcp://$fh")); $i++) usleep(100000); if ($x) fclose($x);
$was4 = $GLOBALS['config']; $mode = function (string $m) use ($scanner) { $GLOBALS['config']['provider_mode'] = $m; $scanner(''); };
$worker = fn() => $cmd('account-worker', 'once'); $hurry = fn() => Db::q('UPDATE provider_calls SET next_at=? WHERE next_at IS NOT NULL', [gmdate('Y-m-d H:i:s', time() - 5)]);
$paid = fn(string $no) => substr_count((string)@file_get_contents("$fd/paid.log"), "$no\n");
$cf = Db::insert('providers', ['code' => 'cashfree', 'name' => 'Cashfree', 'status' => 'sandbox', 'sandbox_url' => "http://$fh/verification", 'timeout_seconds' => 1, 'max_retries' => 1, 'calls_per_minute' => 1000, 'created_at' => now()]);
Db::insert('provider_methods', ['provider_id' => $cf, 'country_code' => 'IN', 'method' => 'penny_drop', 'is_active' => 1, 'cost' => '2.50', 'currency' => 'INR']);
Db::insert('bank_directory', ['country_code' => 'IN', 'kind' => 'ifsc', 'code' => 'ABCD0000007', 'bank_name' => 'Invented Bank', 'source' => 'Invented List', 'source_date' => '2026-12-15']);
$new = function (string $end, array $more = []) use ($w, $in, $yes): string { $r = AccountCheck::create($w, $more + ['identifier' => 'ABCD0000007', 'number' => "99887766$end"] + $in); AccountCheck::identify($w, $r); AccountCheck::grantConsent($w, $r, ...$yes); return $r; };
$call = fn(string $r) => Db::one('SELECT * FROM provider_calls WHERE check_id=? ORDER BY id DESC LIMIT 1', [$see($r)['id']]);
$run = function (string $end, int $rounds = 2) use ($new, $w, $worker, $hurry): string { $r = $new($end); AccountCheck::queue($w, $r); for ($i = 0; $i < $rounds; $i++) { $worker(); $hurry(); } return $r; };

$mode(''); $r = $new('0001'); $x = throws(fn() => AccountCheck::queue($w, $r), 'No provider is connected');
ok('without provider_mode nothing is queued, sent or received', $x && $state($r) === '2 CONSENT_GRANTED' && str_contains($worker()[1], 'no provider is called') && Provider::takeWebhook('cashfree', [], '{}') === 404);
$mode('magic'); ok('a misspelt provider_mode stops the worker', $worker()[0] !== 0); $mode('test');

// Keys
$opUser = ['tenant_id' => Db::insert('tenants', ['name' => 'Operator', 'is_operator' => 1, 'created_at' => now()]), 'role' => 'admin', 'email' => 'keys@example.test']; $opUser['id'] = Db::insert('users', ['tenant_id' => $opUser['tenant_id'], 'name' => 'K', 'email' => $opUser['email'], 'password_hash' => 'x', 'role' => 'admin', 'created_at' => now()]);
$k1 = ['client_id' => 'invented-client-id', 'client_secret' => 'invented-secret-0001'];
ok('only YEEDI’s administrator can save provider keys, and bad ones are refused', throws(fn() => Provider::saveKeys($B['admin'], 'cashfree', 'sandbox', $k1), 'Only an administrator') && throws(fn() => Provider::saveKeys(['role' => 'reviewer'] + $opUser, 'cashfree', 'sandbox', $k1), 'Only an administrator') && throws(fn() => Provider::saveKeys($opUser, 'cashfree', 'sandbox', ['client_secret' => "a b\nc" . str_repeat('x', 20)] + $k1), 'client secret') && throws(fn() => Provider::saveKeys($opUser, 'nobody', 'sandbox', $k1), 'Choose a provider'));
AccountCheck::queue($w, $r); $worker(); ok('without keys the check waits', $call($r)['status'] === 'waiting' && $state($r) === '2 PROCESSING');
Provider::saveKeys($opUser, 'cashfree', 'sandbox', ['client_secret' => 'invented-secret-0002'] + $k1); Provider::saveKeys($opUser, 'cashfree', 'sandbox', $k1); $ks = Db::all('SELECT * FROM provider_credentials ORDER BY version_no');
ok('keys are encrypted, a new version removes the old ones, and the audit log holds none', count($ks) === 2 && $ks[0]['secrets_enc'] === '' && $ks[0]['is_active'] == 0 && $ks[1]['last4'] === '0001' && !preg_match('/invented-(client|secret)/', $everything()) && audit_broken_at($opUser['tenant_id']) === null);

// One check from queue to report
$x1 = $worker(); $mid = [$call($r)['status'], $state($r)]; $hurry(); $worker(); $c = $call($r); $d = AccountCheck::report($see($r))['data'];
ok('a check goes out, is asked for and comes back with level 5', $mid === ['sent', '2 PROCESSING'] && $c['status'] === 'answered' && $c['answer_enc'] !== null && $c['next_at'] === null && Money::parse((string)$c['cost']) === 250 && $state($r) === '5 NAME_MATCHED' && $d['provider'] === 'Cashfree' && $d['provider_ref'] === '34' && $d['account_status'] === 'ACCOUNT_IS_VALID' && $paid($c['request_no']) === 1);
ok('a result from a test system says so in the report', $d['test_only'] === true && str_starts_with($d['limits'], 'TEST ONLY'));
ok('the holder’s name is not sent to the provider, and the worker prints counts only', !str_contains(file_get_contents("$fd/requests.log"), 'nvented') && str_contains(file_get_contents("$fd/requests.log"), '998877660001') && preg_match('/^[a-z ]+ \d+(, [a-z ]+ \d+)*\s*$/', $x1[1]) === 1);
foreach (['0002' => '3 MISMATCH', '0003' => '2 FAILED', '0004' => '2 PROVIDER_UNAVAILABLE', '0012' => '2 PROVIDER_UNAVAILABLE'] as $end => $want) $got[$end] = $state($run((string)$end)) === $want;
ok('another name, no such account, a failure at the bank and a blocked account each give their own result', array_filter($got, fn($x) => !$x) === []);
$r = $run('0005', 2); $x = $state($r); $worker(); ok('a result that is not ready is asked for again', $x === '2 PROCESSING' && $state($r) === '5 NAME_MATCHED');

// Money
$r = $new('0006'); AccountCheck::queue($w, $r); $worker(); $x = $call($r); for ($i = 0; $i < 30 && !$paid($x['request_no']); $i++) usleep(100000); $hurry(); usleep(1500000); $worker();
ok('after a timeout the worker asks for the result and does not pay twice', $x['status'] === 'unknown' && $state($r) === '5 NAME_MATCHED' && $paid($x['request_no']) === 1 && $call($r)['tries'] == 1);
$r = $run('0010'); ok('an answer that cannot be read is asked for, not sent again', $state($r) === '5 NAME_MATCHED' && $paid($call($r)['request_no']) === 1);
$r = $run('0007', 4); $c = $call($r); ok('a request that never arrived is sent again with the same number, and paid once', $state($r) === '5 NAME_MATCHED' && $c['tries'] == 2 && $paid($c['request_no']) === 1);
$r = $run('0013', 6); $c = $call($r); ok('it stops after the allowed number of tries', $state($r) === '2 PROVIDER_UNAVAILABLE' && $c['status'] === 'failed' && $c['error_code'] === 'never_arrived' && $c['tries'] == 2);
$r = $run('0008', 3); $c = $call($r); ok('too many calls: it waits and tries later', $state($r) === '5 NAME_MATCHED' && $c['tries'] == 1 && $paid($c['request_no']) === 1);
$r = $run('0009'); $c = $call($r); ok('a refusal by the provider is not a result', $state($r) === '2 PROVIDER_UNAVAILABLE' && $c['error_code'] === 'insufficient_balance' && $paid($c['request_no']) === 0);
$r = $new('0001'); AccountCheck::queue($w, $r); Db::q("UPDATE provider_calls SET status='sent', tries=1, sent_at=? WHERE id=?", [now(), $call($r)['id']]); touch("$fd/{$call($r)['request_no']}"); file_put_contents("$fd/{$call($r)['request_no']}", '0001'); $worker();
ok('after a crash between saving and sending, the worker asks first', $state($r) === '5 NAME_MATCHED' && $paid($call($r)['request_no']) === 0);
$r = $new('0001'); AccountCheck::queue($w, $r); $x = AccountCheck::queue($w, $r); ok('a check is queued once', !$x && Db::one('SELECT COUNT(*) c FROM provider_calls WHERE check_id=?', [$see($r)['id']])['c'] == 1);
AccountCheck::withdrawConsent($w, $r); $worker(); $c = $call($r); ok('consent withdrawn while it waits: nothing is sent', $c['error_code'] === 'cancelled' && $paid($c['request_no']) === 0 && $state($r) === '2 REVOKED');
$r = $new('0001'); AccountCheck::queue($w, $r); $worker(); AccountCheck::withdrawConsent($w, $r); $hurry(); $worker(); $c = $call($r); ok('consent withdrawn after sending: the answer is neither used nor kept', $c['error_code'] === 'not_used' && $c['answer_enc'] === null && $state($r) === '2 REVOKED');
$r = $new('0005'); AccountCheck::queue($w, $r); $worker(); Db::q('UPDATE provider_calls SET created_at=? WHERE id=?', [gmdate('Y-m-d H:i:s', time() - 90000), $call($r)['id']]); $hurry(); $worker(); ok('after a day without a result it stops, as not checked', $state($r) === '2 PROVIDER_UNAVAILABLE' && $call($r)['error_code'] === 'no_answer');
Db::q('DELETE FROM bank_directory'); $r = $new('0001'); ok('no money is spent while the bank is not identified', throws(fn() => AccountCheck::queue($w, $r), 'could not raise the level') && $state($r) === '1 CONSENT_GRANTED'); Db::insert('bank_directory', ['country_code' => 'IN', 'kind' => 'ifsc', 'code' => 'ABCD0000007', 'bank_name' => 'Invented Bank', 'source' => 'Invented List', 'source_date' => '2026-12-15']);
Db::q('UPDATE providers SET calls_per_minute=1 WHERE id=?', [$cf]); Db::q('UPDATE provider_calls SET sent_at=NULL'); $two = [$new('0001'), $new('0001')]; foreach ($two as $r) AccountCheck::queue($w, $r); $worker(); ok('the limit of calls a minute holds', array_map(fn($r) => $call($r)['status'], $two) === ['sent', 'waiting']); Db::q('UPDATE providers SET calls_per_minute=1000 WHERE id=?', [$cf]); $hurry(); $worker(); $hurry(); $worker();

// Safety of calls
Provider::saveKeys($opUser, 'cashfree', 'sandbox', ['client_id' => 'wrong-client-id'] + $k1); $r = $run('0001'); ok('wrong keys give no result', $state($r) === '2 PROVIDER_UNAVAILABLE' && $call($r)['error_code'] === 'authentication_failed'); Provider::saveKeys($opUser, 'cashfree', 'sandbox', $k1);
$r = $run('0011', 1); ok('a forwarding answer is not followed', $call($r)['status'] === 'unknown' && $state($r) === '2 PROCESSING'); Db::q("UPDATE provider_calls SET status='failed', next_at=NULL WHERE id=?", [$call($r)['id']]);
Db::q('UPDATE providers SET sandbox_url=? WHERE id=?', ['http://127.0.0.1:1/verification', $cf]); $r = $run('0001', 4); ok('a provider that cannot be reached is tried again, then reported as unavailable', $state($r) === '2 PROVIDER_UNAVAILABLE' && $call($r)['error_code'] === 'not_connected' && $call($r)['tries'] == 2);
$base = new ReflectionMethod('Provider', 'base'); $allowed = function (string $m, string $u) use ($base) { $GLOBALS['config']['provider_mode'] = $m; try { $base->invoke(null, ['code' => 'cashfree', 'sandbox_url' => $u, 'production_url' => $u]); return true; } catch (RuntimeException) { return false; } };
ok('only https to a named server, and test mode reaches only this PC', $allowed('sandbox', 'https://sandbox.cashfree.com/verification') && $allowed('production', 'https://api.cashfree.com') && !array_filter([['sandbox', 'http://sandbox.cashfree.com'], ['production', 'http://127.0.0.1:80'], ['sandbox', 'https://user@cashfree.com'], ['production', 'https://api.example.test'], ['production', 'https://notcashfree.com'], ['production', 'https://cashfree.com.example.test'], ['sandbox', 'https://127.0.0.1:8080'], ['sandbox', 'https://localhost'], ['sandbox', 'file:///c:/x'], ['test', 'https://api.cashfree.com'], ['test', 'http://127.0.0.1.example.test:80'], ['production', '']], fn($t) => $allowed(...$t)));
$rd = new ReflectionMethod('Provider', 'ready'); $GLOBALS['config']['provider_mode'] = 'production'; $full = ['code' => 'cashfree', 'status' => 'production', 'contract_note' => 'Contract 1', 'production_asked_by' => 1, 'production_approved_by' => 2]; $can = fn(array $m) => $rd->invoke(null, $m + $full);
ok('production needs its own status, a contract and approval by a second person', $can([]) && !$can(['status' => 'sandbox']) && !$can(['contract_note' => ' ']) && !$can(['production_approved_by' => null]) && !$can(['production_approved_by' => 1])); $mode('test');
Db::q('UPDATE providers SET sandbox_url=? WHERE id=?', ["http://$fh/verification", $cf]);

// Webhooks, through the real address
$hook = function (string $raw, ?string $secret, string $name = 'cashfree') use ($host): string { $t = (string)time(); $sig = $secret === null ? 'wrong' : base64_encode(hash_hmac('sha256', $t . $raw, $secret, true));
    @file_get_contents("http://$host/api/v1/bank-verification/webhooks/$name", false, stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'header' => "Content-Type: application/json\r\nx-webhook-timestamp: $t\r\nx-webhook-signature: $sig", 'content' => $raw]])); return explode(' ', $http_response_header[0])[1]; };
$evt = fn(string $no, string $name = 'RAVI SAMPLE') => json_encode(['event_type' => 'BANK_ACCOUNT_VERIFICATION_SUCCESS', 'version' => 'v2', 'data' => ['user_id' => $no, 'name_at_bank' => $name, 'account_status' => 'VALID', 'account_status_code' => 'ACCOUNT_IS_VALID']]);
$r = $new('0001'); AccountCheck::queue($w, $r); $worker(); Db::q('UPDATE provider_calls SET next_at=? WHERE id=?', ['2999-01-01 00:00:00', $call($r)['id']]); $no = $call($r)['request_no'];
$a = $hook($evt($no), null); $o1 = $worker()[1]; $st1 = $state($r); $left = Db::one('SELECT * FROM provider_webhooks ORDER BY id DESC LIMIT 1');
ok('a webhook with a wrong signature changes nothing, is counted, and is not kept', $a === '200' && str_contains($o1, 'refused webhooks 1') && $st1 === '2 PROCESSING' && $left['body_enc'] === null && $left['check_id'] === null && $left['handled_at'] !== null);
$a = $hook($evt($no), 'invented-secret-0001'); $enc = !str_contains($everything(), 'RAVI SAMPLE'); $o2 = $worker()[1];
ok('a right one makes the worker ask at once, and its own contents are never the result', $a === '200' && $enc && str_contains($o2, 'webhooks 1') && $state($r) === '5 NAME_MATCHED' && Db::one('SELECT check_id FROM provider_webhooks ORDER BY id DESC LIMIT 1')['check_id'] == $see($r)['id']);
$n1 = Db::one('SELECT COUNT(*) c FROM account_reports')['c']; $hook($evt($no), 'invented-secret-0001'); $worker(); ok('the same webhook again changes nothing', $state($r) === '5 NAME_MATCHED' && Db::one('SELECT COUNT(*) c FROM account_reports')['c'] === $n1);
ok('an unknown provider, an empty and an oversized webhook are refused', $hook('{}', null, 'nobody') === '404' && $hook('', null) === '413' && $hook(str_repeat('x', 70000), null) === '413');
Db::pdo()->beginTransaction(); for ($i = 0; $i < 500; $i++) Db::insert('provider_webhooks', ['provider_id' => $cf, 'event_hash' => hash('sha256', "flood$i"), 'body_enc' => 'x', 'received_at' => now()]); Db::pdo()->commit(); $x = $hook($evt($no), null); $worker(); $worker(); $worker();
ok('a flood of webhooks is limited, and broken ones do not stop the worker', $x === '503' && $hook($evt($no), null) === '200' && Db::one('SELECT COUNT(*) c FROM provider_webhooks WHERE handled_at IS NULL')['c'] <= 1);
ok('no server log holds a key, an account number or a name', !preg_match('/invented-secret|99887766|zubeda/i', file_get_contents("$dir/srv.log") . file_get_contents("$fd/srv.txt")) && audit_broken_at($tid) === null);

require __DIR__ . '/pages.php';

proc_terminate($fsrv); proc_close($fsrv); foreach (glob("$fd/*") as $f) unlink($f); rmdir($fd);
foreach (['provider_webhooks', 'provider_calls'] as $t) Db::q("DELETE FROM $t"); Db::q('DELETE FROM provider_credentials'); Db::q('DELETE FROM provider_methods'); Db::q('DELETE FROM bank_directory'); Db::q('UPDATE tenants SET is_operator=0');
$GLOBALS['config'] = $was4; $scanner(''); $c = $see($ref); // the tests that follow use this check
