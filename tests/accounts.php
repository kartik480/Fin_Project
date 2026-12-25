<?php
// Part of run.php: bank account checks. Levels, consent, review, seal, isolation and the database changes. Invented data only.
$lv = fn(array $e) => implode(' ', AccountCheck::level($e)); $f = ['format' => 'passed']; $b = $f + ['bank' => 'passed']; $x = $b + ['account' => 'exists'];
ok('account level: format, then bank, then account', $lv([]) === '0 PENDING' && $lv(['format' => 'failed'] + $x) === '0 FAILED' && $lv($f) === '1 FORMAT_VALIDATED' && $lv($b) === '2 BANK_IDENTIFIED' && $lv($x) === '3 ACCOUNT_VERIFIED');
ok('account level: owner and name', $lv($x + ['holder' => true]) === '4 OWNERSHIP_VERIFIED' && $lv($x + ['name' => 'exact']) === '5 NAME_MATCHED' && $lv($x + ['name' => 'normalised']) === '5 NAME_MATCHED');
ok('a mismatch, a partial match or an unclear name never goes above level 3, even when the provider says yes', $lv($x + ['name' => 'mismatch', 'holder' => true]) === '3 MISMATCH' && $lv($x + ['holder' => false]) === '3 MISMATCH' && $lv($x + ['name' => 'exact', 'holder' => false]) === '3 MISMATCH' && $lv($x + ['name' => 'partial', 'holder' => true]) === '3 PARTIAL_MATCH' && $lv($x + ['name' => 'review', 'holder' => true]) === '3 MANUAL_REVIEW');
ok('a failed or missing answer never becomes a success', $lv($b + ['account' => 'unavailable']) === '2 PROVIDER_UNAVAILABLE' && $lv($b + ['account' => 'not_found']) === '2 FAILED' && $lv($f + ['bank' => 'failed', 'account' => 'exists', 'name' => 'exact']) === '1 FAILED' && AccountCheck::steps($b + ['account' => 'unavailable'])['account_existence'] === 'not_checked');
$high = 0; foreach (['passed', 'failed', 'not_checked'] as $p) foreach (['passed', 'failed', 'not_checked'] as $q) foreach (['exists', 'not_found', 'unavailable', null] as $r) foreach ([true, false, null] as $s) foreach (['exact', 'normalised', 'partial', 'mismatch', 'review', null] as $t) {
    $l = AccountCheck::level(['format' => $p, 'bank' => $q, 'account' => $r, 'holder' => $s, 'name' => $t])[0];
    if ($l > 0 && $p !== 'passed' || $l > 1 && $q !== 'passed' || $l > 2 && $r !== 'exists' || $l > 3 && ($s === false || in_array($t, ['partial', 'mismatch', 'review'], true) || $s !== true && $t === null) || $l > 4 && !in_array($t, ['exact', 'normalised'], true)) $high++;
}
ok('no level is skipped in any of the 648 combinations', $high === 0);

Db::insert('countries', ['code' => 'ZZ', 'name' => 'Switched off', 'currency' => 'XXX']);
$prov = Db::insert('providers', ['code' => 'test', 'name' => 'Invented Provider', 'created_at' => now()]);
$o = $B['officer']; $tid = (int)$o['tenant_id']; $w = $who($o); $rv = $B['reviewer'];
$in = ['customer_ref' => 'LOAN-AC', 'country' => 'in', 'identifier_kind' => 'ifsc', 'identifier' => 'hdfc0000000', 'number' => '9988 7766-5544', 'holder' => 'Zubeda Inventedname', 'method' => 'penny_drop'];
$see = fn(string $ref) => AccountCheck::find($tid, $ref); $state = fn(string $ref) => $see($ref)['level_no'] . ' ' . $see($ref)['status'];
$yes = ['Check of the account for a loan', 'I agree that my account is checked.', 'FORM-1', 30]; $names = ['returned' => 'ZUBEDA INVENTEDNAME', 'given_normal' => 'zubeda inventedname', 'returned_normal' => 'zubeda inventedname', 'method' => 'test'];
$mkc = function (array $more = []) use ($w, $in, $yes) { $r = AccountCheck::create($w, $more + $in); AccountCheck::grantConsent($w, $r, ...$yes); AccountCheck::record($w, $r, ['format' => 'passed', 'bank' => 'passed'], ['bank_name' => 'Invented Bank']); return $r; };

$bad = ['customer reference' => ['customer_ref' => ''], 'PAN as reference' => ['customer_ref' => 'ABCPE1234F'], 'country' => ['country' => 'QQ'], 'country switched off' => ['country' => 'ZZ'], 'number' => ['number' => ''], 'number with signs' => ['number' => '12<34>56'], 'long number' => ['number' => str_repeat('1', 35)], 'name' => ['holder' => ' '], 'method' => ['method' => 'magic'], 'statement' => ['case' => 'FT-IN-NONE']];
ok('missing or wrong account details are refused, and nothing is saved', array_filter($bad, fn($m) => !throws(fn() => AccountCheck::create($w, $m + $in), '')) === [] && Db::one('SELECT COUNT(*) c FROM account_checks')['c'] == 0);

$ref = AccountCheck::create($w, $in); $c = $see($ref);
ok('number and name are encrypted, and only the last 4 digits are readable', AccountCheck::number($c) === '998877665544' && AccountCheck::holder($c) === 'Zubeda Inventedname' && $c['number_last4'] === '5544' && !preg_match('/99887766|Zubeda/i', implode('|', $c)));
ok('a short number shows no digit', $see(AccountCheck::create($w, ['number' => '12345'] + $in))['number_last4'] === '****');
$other = $see(AccountCheck::create($w, ['number' => '111122223333'] + $in)); $x = false; try { AccountCheck::number(['number_enc' => $other['number_enc']] + $c); } catch (RuntimeException) { $x = true; } ok('an encrypted number cannot be moved to another check', $x);
$no = !AccountCheck::start($w, $ref) && $state($ref) === '0 CONSENT_REQUIRED'; $early = throws(fn() => AccountCheck::record($w, $ref, ['account' => 'exists']), 'does not take this result');
ok('without consent nothing goes to a provider, and no answer is taken', $no && $early);
ok('consent needs purpose, wording, record and an end', throws(fn() => AccountCheck::grantConsent($w, $ref, '', 'x', 'x', 30), 'purpose') && throws(fn() => AccountCheck::grantConsent($w, $ref, 'x', ' ', 'x', 30), 'wording') && throws(fn() => AccountCheck::grantConsent($w, $ref, 'x', 'x', '', 30), 'record') && throws(fn() => AccountCheck::grantConsent($w, $ref, 'x', 'x', 'x', 0), '365'));
AccountCheck::grantConsent($w, $ref, ...$yes); AccountCheck::record($w, $ref, ['format' => 'passed', 'bank' => 'passed'], ['bank_name' => 'Invented Bank']); $wait = $state($ref);
ok('level 2 is reached while the provider is still waited for, and a check starts only once', $wait === '2 CONSENT_GRANTED' && AccountCheck::start($w, $ref) && !AccountCheck::start($w, $ref) && $state($ref) === '2 PROCESSING');
AccountCheck::record($w, $ref, ['account' => 'exists', 'name' => 'exact'], ['account_status' => 'VALID', 'provider_ref' => 'INV-1', 'provider_id' => $prov], $names);
ok('a full answer gives level 5, and a second answer changes nothing', $state($ref) === '5 NAME_MATCHED' && throws(fn() => AccountCheck::record($w, $ref, ['account' => 'not_found']), 'does not take this result') && $state($ref) === '5 NAME_MATCHED');
$rep = AccountCheck::report($see($ref)); $d = $rep['data']; $raw = Db::one('SELECT snapshot_enc FROM account_reports WHERE check_id=? ORDER BY id DESC', [$c['id']])['snapshot_enc'];
ok('the report keeps the five questions apart, masks the number and says what it does not show', $d['level_name'] === 'NAME_MATCHED' && $d['steps'] === ['identifier_validation' => 'passed', 'bank_identification' => 'passed', 'account_existence' => 'passed', 'account_ownership' => 'passed', 'name_matching' => 'exact'] && $d['account'] === 'XXXX5544' && $d['provider'] === 'Invented Provider' && $d['provider_ref'] === 'INV-1' && str_contains($d['limits'], 'nothing about whether a bank statement') && !str_contains(json_encode($d), '99887766') && !str_contains(base64_decode($raw), 'Zubeda'));

$r = $mkc(); AccountCheck::withdrawConsent($w, $r); ok('withdrawn consent stops the check, also for a late answer', $state($r) === '2 REVOKED' && !AccountCheck::start($w, $r) && throws(fn() => AccountCheck::withdrawConsent($w, $r), 'no consent'));
$r = $mkc(); AccountCheck::start($w, $r); AccountCheck::withdrawConsent($w, $r); ok('an answer that comes after the withdrawal is not used', throws(fn() => AccountCheck::record($w, $r, ['account' => 'exists']), 'does not take this result') && $state($r) === '2 REVOKED');
AccountCheck::withdrawConsent($w, $ref); ok('withdrawal after the answer keeps the result, and the report shows it', $state($ref) === '5 NAME_MATCHED' && AccountCheck::report($see($ref))['data']['consent']['withdrawn_at'] !== null);
$r = $mkc(); Db::q('UPDATE account_consents SET expires_at=? WHERE check_id=?', ['2020-01-01 00:00:00', $see($r)['id']]); $x = !AccountCheck::start($w, $r) && $state($r) === '2 EXPIRED'; AccountCheck::grantConsent($w, $r, ...$yes); ok('expired consent stops the check until it is given again', $x && AccountCheck::start($w, $r));
AccountCheck::record($w, $r, ['account' => 'unavailable']); ok('a provider that cannot be reached leaves level 2, and existence not checked', $state($r) === '2 PROVIDER_UNAVAILABLE' && AccountCheck::report($see($r))['data']['steps']['account_existence'] === 'not_checked');
$r = AccountCheck::create($w, ['method' => ''] + $in); AccountCheck::record($w, $r, ['format' => 'passed']); $x = $state($r); AccountCheck::record($w, $r, ['format' => 'failed']); ok('without a method the level is the format check only', $x === '1 FORMAT_VALIDATED' && $state($r) === '0 FAILED');
$x = 0; foreach ([[['account' => 'yes']], [['magic' => 'passed']], [['account' => 'exists', 'name' => 'exact']], [['name' => 'exact'], [], $names]] as $a) try { AccountCheck::record($w, $ref, ...$a); } catch (InvalidArgumentException) { $x++; } ok('an unknown result, or a name result without names or account, is refused', $x === 4);

$r = $mkc(); AccountCheck::start($w, $r); AccountCheck::record($w, $r, ['account' => 'exists', 'name' => 'partial'], [], $names); $n = AccountCheck::report($see($r))['version'];
$own = throws(fn() => AccountCheck::decide($o, $r, 'accepted', 'Looks fine'), 'cannot take this step'); $foreign = throws(fn() => AccountCheck::decide($A['reviewer'], $r, 'accepted', 'Looks fine'), 'No account check');
$aud = throws(fn() => AccountCheck::decide(['role' => 'auditor'] + $rv, $r, 'accepted', 'Looks fine'), 'cannot take this step'); $short = throws(fn() => AccountCheck::decide($rv, $r, 'accepted', 'ok'), 'short reason');
AccountCheck::decide($rv, $r, 'accepted', 'Same person, initials differ'); $z = AccountCheck::report($see($r));
ok('the maker, another organisation and an auditor cannot decide', $own && $foreign && $aud && $short);
ok('a reviewer’s decision is shown apart and never raises the level', $state($r) === '3 PARTIAL_MATCH' && $z['version'] === $n + 1 && $z['data']['review']['decision'] === 'accepted' && $z['data']['level'] === 3 && throws(fn() => AccountCheck::decide($rv, $r, 'rejected', 'Changed my mind'), 'already decided') && throws(fn() => AccountCheck::decide($rv, $ref, 'accepted', 'Looks fine'), 'cannot take this step'));
$adm = $mkc() and $r2 = AccountCheck::create($who($B['admin']), $in); AccountCheck::grantConsent($w, $r2, ...$yes); AccountCheck::record($w, $r2, ['format' => 'passed', 'bank' => 'passed']); AccountCheck::start($w, $r2); AccountCheck::record($w, $r2, ['account' => 'exists', 'holder' => false]);
ok('an administrator cannot decide their own check either', $state($r2) === '3 MISMATCH' && throws(fn() => AccountCheck::decide($B['admin'], $r2, 'accepted', 'Looks fine'), 'cannot take this step'));

ok('another organisation cannot see or change a check', AccountCheck::find((int)$A['officer']['tenant_id'], $ref) === null && throws(fn() => AccountCheck::withdrawConsent($who($A['officer']), $r), 'No account check') && throws(fn() => AccountCheck::create($who($A['officer']), ['case' => Db::one('SELECT reference FROM verifications WHERE tenant_id=? LIMIT 1', [$tid])['reference']] + $in), 'No statement'));
$x = 0; foreach ([['account_consents', ['purpose' => 'x', 'wording' => 'x', 'record_ref' => 'x', 'recorded_by' => 'x', 'given_at' => now(), 'expires_at' => now()]], ['account_reports', ['version_no' => 99, 'snapshot_enc' => 'x', 'seal' => 'x', 'created_at' => now()]]] as [$t, $row]) try { Db::insert($t, ['tenant_id' => $A['officer']['tenant_id'], 'check_id' => $c['id']] + $row); } catch (PDOException) { $x++; }
ok('the database itself refuses a row that points at another organisation’s check', $x === 2);
$x = false; try { AccountCheck::create($w, $in, 'same-key-1'); AccountCheck::create($w, $in, 'same-key-1'); } catch (PDOException) { $x = true; } ok('the same request number cannot make two checks', $x && !Db::pdo()->inTransaction() && Db::one("SELECT COUNT(*) c FROM account_checks WHERE idempotency_key='same-key-1'")['c'] == 1);
$log = implode("\n", array_map(fn($r) => "{$r['action']} {$r['detail']}", Db::all("SELECT action,detail FROM audit_events WHERE tenant_id=? AND target LIKE 'FT-AC-%'", [$tid])));
ok('every step is in the audit log, without number or name', !array_filter(['account_check_created', 'account_consent_given', 'account_consent_withdrawn', 'account_consent_expired', 'account_check_started', 'account_check_result', 'account_review_accepted'], fn($a) => !str_contains($log, $a)) && !preg_match('/99887766|zubeda/i', $log) && audit_broken_at($tid) === null);
ok('no table holds a readable account number or name', !preg_match('/998877665544|zubeda/i', $everything()));

require __DIR__ . '/banks.php';
require __DIR__ . '/providers.php';

// YEEDI's own administrators
$mayOperate = function (array $u): bool { Auth::start($u); return Auth::can('operate'); };
$add = function (array $lines, string ...$more) use ($dir): array { file_put_contents("$dir/in.txt", implode("\n", $lines) . "\n"); $p = proc_open([PHP_BINARY, __DIR__ . '/../bin/add-organisation.php', ...$more], [['file', "$dir/in.txt", 'r'], ['file', "$dir/out.txt", 'w'], ['file', "$dir/out.txt", 'a']], $io, null, null, ['bypass_shell' => true]); return [proc_close($p), file_get_contents("$dir/out.txt")]; };
$was2 = $_SESSION ?? []; session_start(); $customer = $mayOperate($B['admin']); $made = $add(['Invented Operator', 'Op', 'op@example.test', 'invented-password-1'], '--operator'); $op = Db::one("SELECT * FROM users WHERE email='op@example.test'");
$twice = $add(['Second', 'Op', 'op2@example.test', 'invented-password-1'], '--operator'); $plainOrg = $add(['Customer C', 'C', 'c@example.test', 'invented-password-1']); $cu = Db::one("SELECT * FROM users WHERE email='c@example.test'");
ok('only an administrator of YEEDI’s own organisation may operate, and there is one such organisation', !$customer && $made[0] === 0 && $op && $mayOperate($op) && !$mayOperate(['role' => 'officer'] + $B['officer']) && $twice[0] === 1 && $plainOrg[0] === 0 && !$mayOperate($cu));
ok('that administrator sees no customer’s check', AccountCheck::find((int)$op['tenant_id'], $ref) === null);
Db::q("UPDATE users SET role='reviewer' WHERE id=?", [$op['id']]); ok('another role in that organisation may not operate', !$mayOperate($op)); Auth::logout(); session_write_close(); $_SESSION = $was2;

// Data check, retention and erasure
$cd = fn() => $cmd('check-data')[1]; $x = $cd(); $keep = Db::one('SELECT * FROM account_reports WHERE check_id=? ORDER BY id DESC LIMIT 1', [$c['id']]);
Db::q('UPDATE account_reports SET seal=? WHERE id=?', [str_repeat('0', 64), $keep['id']]); Db::q("UPDATE account_checks SET holder_enc='AAAA' WHERE id=?", [$other['id']]); $y = $cd();
Db::q('UPDATE account_reports SET seal=? WHERE id=?', [$keep['seal'], $keep['id']]); Db::q('UPDATE account_checks SET holder_enc=? WHERE id=?', [$other['holder_enc'], $other['id']]);
ok('the data check finds a changed account report and a damaged name', !str_contains($x, 'FT-AC-') && str_contains($y, "$ref: report {$keep['version_no']} was changed") && str_contains($y, "{$other['reference']}: the account number or name cannot be opened"));
Db::q('UPDATE account_checks SET created_at=? WHERE id=?', [gmdate('Y-m-d H:i:s', time() - 100 * 86400), $c['id']]); $late = str_contains($cd(), '1 account check(s) are past'); $x = $cmd('purge')[1]; $p = $see($ref);
$left = Db::one('SELECT returned_enc, given_normal_enc, returned_normal_enc, result FROM account_names WHERE check_id=?', [$c['id']]);
ok('after the retention period number and names are removed, while level and sealed report stay', $late && str_contains($x, 'names of 1 account check(s)') && AccountCheck::number($p) === null && AccountCheck::holder($p) === null && $left === ['returned_enc' => null, 'given_normal_enc' => null, 'returned_normal_enc' => null, 'result' => 'exact'] && $state($ref) === '5 NAME_MATCHED' && AccountCheck::report($p)['data']['account'] === 'XXXX5544' && !str_contains($cd(), 'FT-AC-') && throws(fn() => AccountCheck::withdrawConsent($w, $ref), 'can no longer change'));
$erase = function (string $r) use ($dir): string { file_put_contents("$dir/in.txt", "$r\n"); $p = proc_open([PHP_BINARY, __DIR__ . '/../bin/erase-case.php', $r], [['file', "$dir/in.txt", 'r'], ['file', "$dir/out.txt", 'w'], ['file', "$dir/out.txt", 'a']], $io, null, null, ['bypass_shell' => true]); proc_close($p); return file_get_contents("$dir/out.txt"); };
file_put_contents("$dir/er.csv", file_get_contents("$S/clean.csv") . "\n\n"); $case = Verification::create($w, ['name' => 'er.csv', 'tmp_name' => "$dir/er.csv", 'size' => filesize("$dir/er.csv"), 'error' => 0], ['customer_ref' => 'LOAN-ER'] + $meta, '');
$l1 = $mkc(['case' => $case]); $alone = $mkc(); $e1 = $erase($alone); $still = $see($l1) !== null; $e2 = $erase($case);
ok('erasing works for one account check, and erasing a statement takes its account checks along', str_contains($e1, 'Erased') && $see($alone) === null && $still && str_contains($e2, 'Erased') && $see($l1) === null && Verification::find($tid, $case) === null && $see($r) !== null && audit_broken_at($tid) === null);

if (Db::isMysql()) { // Without account checks, the changes give exactly the tables of schema.sql, and each can be undone
    $shape = function (): array { $r = []; foreach (Db::all('SELECT table_name AS n FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name') as ['n' => $t]) if ($t !== 'schema_migrations') $r[$t] = preg_replace('/ AUTO_INCREMENT=\d+/', '', array_values(Db::one("SHOW CREATE TABLE $t"))[1]); return $r; };
    $india = fn() => [Db::all('SELECT * FROM countries'), array_map(fn($r) => array_diff_key($r, ['id' => 1]), Db::all('SELECT * FROM country_rules ORDER BY country_code, kind'))]; $new = $shape(); $cmd('migrate', 'mark');
    Db::q("DELETE FROM countries WHERE code='ZZ'"); $full = $india(); $cmd('migrate', 'down'); $cmd('migrate', 'down'); $rows = $india(); $no = $cmd('migrate', 'down'); ok('the rules for India are not removed while a check uses them', $no[0] === 1 && $india() == $rows);
    Db::pdo()->beginTransaction(); foreach (Db::all('SELECT * FROM account_checks') as $x) { Db::lockTenant((int)$x['tenant_id']); AccountCheck::erase($x); } Db::pdo()->commit(); $down = array_map(fn() => $cmd('migrate', 'down')[1], range(1, 6)); $old = $shape(); $kept = Db::one('SELECT COUNT(*) c FROM verifications')['c'];
    $up = $cmd('migrate', 'up'); $again = $shape();
    ok('all eight account changes go down and up again, and the other tables keep their rows', str_contains($down[5], 'Undone: 002_operator') && count($new) - count($old) === 12 && !str_contains($old['tenants'], 'is_operator') && $up[0] === 0 && $again === $new && $india() == $full && count($rows[1]) === 2 && count($full[1]) === 70 && $kept > 0 && Db::one('SELECT COUNT(*) c FROM verifications')['c'] === $kept);
    Db::pdo()->exec('DROP TABLE schema_migrations');
} else foreach (['provider_webhooks', 'provider_calls', 'account_reports', 'account_names', 'account_consents', 'account_checks', 'provider_credentials', 'provider_methods', 'providers', 'bank_directory', 'country_rules', 'countries'] as $t) Db::q("DELETE FROM $t");
