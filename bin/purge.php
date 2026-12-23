<?php
// Deletes stored documents past the retention period. Run daily: php bin/purge.php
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
Db::q('DELETE FROM api_requests WHERE created_at<?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
Db::q('DELETE FROM login_attempts WHERE created_at<?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
echo "Deleted $n document(s).\n";
