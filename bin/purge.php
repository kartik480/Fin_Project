<?php
// Deletes stored documents and removes transaction descriptions past their retention periods. Run daily: php bin/purge.php
// Results, reports and the audit log stay. Backups are yours to manage.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
$days = (int)config('retention_days');
if ($days < 1) exit("retention_days must be 1 or more. Nothing deleted.\n");
$n = 0;
foreach (Db::all('SELECT id,tenant_id,reference,storage_name FROM verifications WHERE storage_name IS NOT NULL AND created_at<?', [gmdate('Y-m-d H:i:s', time() - $days * 86400)]) as $v) {
    Vault::delete($v['storage_name']);
    Db::q('UPDATE verifications SET storage_name=NULL, document_deleted_at=? WHERE id=?', [now(), $v['id']]);
    audit((int)$v['tenant_id'], 'retention', 'document_deleted', $v['reference'], "older than $days days");
    $n++;
}
$keep = (int)config('description_days'); $gone = 0;
if ($keep < 1) echo "description_days is not set to 1 or more in config.php, so no description was removed.\n";
else foreach (Db::all('SELECT id,tenant_id,reference FROM verifications v WHERE created_at<? AND EXISTS (SELECT 1 FROM statement_transactions t WHERE t.tenant_id=v.tenant_id AND t.verification_id=v.id AND (t.narration IS NOT NULL OR t.narration_enc IS NOT NULL))', [gmdate('Y-m-d H:i:s', time() - $keep * 86400)]) as $v) {
    $db = Db::pdo(); $db->beginTransaction();
    try {
        Db::lockTenant((int)$v['tenant_id']);
        Db::q('UPDATE statement_transactions SET narration=NULL, narration_enc=NULL WHERE tenant_id=? AND verification_id=?', [$v['tenant_id'], $v['id']]);
        foreach (Db::all("SELECT id,reason_code,evidence FROM findings WHERE tenant_id=? AND verification_id=? AND reason_code IN ('TEXT_OVERLAP','SCAN_AMOUNT_UNSURE')", [$v['tenant_id'], $v['id']]) as $f)
            Db::q('UPDATE findings SET evidence=? WHERE tenant_id=? AND id=?', [Verification::withoutQuotes($f['reason_code'], $f['evidence']), $v['tenant_id'], $f['id']]);
        audit((int)$v['tenant_id'], 'retention', 'descriptions_removed', $v['reference'], "older than $keep days");
        $db->commit();
    } catch (Throwable $t) { $db->rollBack(); throw $t; }
    $gone++;
}
Db::q('DELETE FROM api_requests WHERE created_at<?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
Db::q('DELETE FROM login_attempts WHERE created_at<?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
echo "Deleted $n document(s). Removed the descriptions of $gone case(s).\n";
echo 'Removed the number and names of ', AccountCheck::purge($days), " account check(s).\n";
