<?php
// Erases one case for good: file, transactions, findings, reviews, reports and the account checks made from it. Run: php bin/erase-case.php FT-IN-...
// One account check alone: php bin/erase-case.php FT-AC-...
// The audit log keeps the reference and the fact of erasure. Backups are not touched.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
$ref = strtoupper($argv[1] ?? ''); $account = str_starts_with($ref, 'FT-AC-');
$v = $account ? Db::one('SELECT id,tenant_id,reference,created_at FROM account_checks WHERE reference=?', [$ref]) : Db::one('SELECT id,tenant_id,reference,storage_name,created_at FROM verifications WHERE reference=?', [$ref]);
if (!$v) exit("No case with that reference.\n");
echo "This erases {$v['reference']}, " . ($account ? 'made ' : 'with its account checks, uploaded ') . ist($v['created_at']) . ". It cannot be undone.\nType the reference again to continue: ";
if (strtoupper(trim((string)fgets(STDIN))) !== $v['reference']) exit("Nothing was erased.\n");
$db = Db::pdo();
$db->beginTransaction();
try {
    Db::lockTenant((int)$v['tenant_id']);
    if ($account) AccountCheck::erase($v);
    else {
        array_map([AccountCheck::class, 'erase'], Db::all('SELECT id,tenant_id,reference FROM account_checks WHERE tenant_id=? AND verification_id=?', [$v['tenant_id'], $v['id']]));
        foreach (['statement_transactions', 'findings', 'reviews', 'reports'] as $t) Db::q("DELETE FROM $t WHERE tenant_id=? AND verification_id=?", [$v['tenant_id'], $v['id']]);
        Db::q('DELETE FROM verifications WHERE tenant_id=? AND id=?', [$v['tenant_id'], $v['id']]);
        audit((int)$v['tenant_id'], 'server command', 'case_erased', $v['reference']);
    }
    $db->commit();
} catch (Throwable $t) { $db->rollBack(); throw $t; }
if ($v['storage_name'] ?? null) Vault::delete($v['storage_name']);
echo "Erased. Printed reports for this case can no longer be checked on the website.\n";
