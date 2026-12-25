<?php
// Proves that the saved data is whole: php bin/check-data.php    It prints counts and references, never contents.
// Run it after a restore, and daily with the backup.
// shortcut: opens every file each time, sample them when a run takes over an hour
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
$bad = []; $files = $reports = $late = 0;
$limit = gmdate('Y-m-d H:i:s', time() - ((int)config('retention_days') + 2) * 86400);
foreach (Db::all('SELECT reference,storage_name,sha256,created_at FROM verifications WHERE storage_name IS NOT NULL') as $v) {
    $files++; if ($v['created_at'] < $limit) $late++;
    try { if (hash('sha256', @Vault::get($v['storage_name'], $v['reference'])) !== $v['sha256']) $bad[] = "{$v['reference']}: the document is not the one that was uploaded"; }
    catch (Throwable) { $bad[] = "{$v['reference']}: the document cannot be opened"; }
}
$keep = (int)config('description_days'); $old = 0; $before = gmdate('Y-m-d H:i:s', time() - ($keep + 2) * 86400);
foreach (Db::all('SELECT id,tenant_id,reference,created_at FROM verifications') as $v) {
    try { $has = array_filter(array_column(Verification::transactions($v), 'narration'), fn($x) => $x !== null); if ($has && $keep > 0 && $v['created_at'] < $before) $old++; }
    catch (RuntimeException) { $bad[] = "{$v['reference']}: a transaction description cannot be opened"; }
}
if ($old) $bad[] = "$old case(s) keep descriptions past description_days. Is bin/purge.php running each day?";
if ($k = Db::one('SELECT COUNT(*) c FROM statement_transactions WHERE narration IS NOT NULL')['c']) $bad[] = "$k transaction description(s) are not encrypted. Run bin/encrypt-descriptions.php";
if ($keep < 1) echo "NOTE: description_days is not set, so descriptions are kept forever.\n";
foreach (Db::all('SELECT id FROM reports') as $r) {
    $reports++; $x = Db::one('SELECT version_no,snapshot_json,seal FROM reports WHERE id=?', [$r['id']]);
    if (!hash_equals($x['seal'], Verification::sealOf($x['snapshot_json'], (int)$x['version_no']))) $bad[] = "Report {$r['id']}: changed after it was sealed";
}
$checks = $overdue = 0;
foreach (Db::all('SELECT * FROM account_checks') as $c) {
    $checks++; if ($c['data_deleted_at'] === null && $c['created_at'] < $limit) $overdue++;
    try { AccountCheck::number($c); AccountCheck::holder($c); } catch (RuntimeException) { $bad[] = "{$c['reference']}: the account number or name cannot be opened"; }
    foreach (Db::all('SELECT * FROM account_reports WHERE tenant_id=? AND check_id=?', [$c['tenant_id'], $c['id']]) as $r) { try { AccountCheck::openReport($r, $c['reference']); } catch (RuntimeException) { $bad[] = "{$c['reference']}: report {$r['version_no']} was changed after it was sealed"; } }
}
if ($overdue) $bad[] = "$overdue account check(s) are past the retention period. Is bin/purge.php running each day?";
foreach (Db::all('SELECT id FROM tenants') as $t) if ($e = audit_broken_at((int)$t['id'])) $bad[] = "Organisation {$t['id']}: audit log broken at entry $e";
if ($late) $bad[] = "$late document(s) are past the retention period. Is bin/purge.php running each day?";
echo "Checked $files document(s), $reports report(s), $checks account check(s) and the audit log.\n", $bad ? 'PROBLEM: ' . implode("\nPROBLEM: ", $bad) . "\n" : "All of it is whole.\n";
exit($bad ? 1 : 0);
