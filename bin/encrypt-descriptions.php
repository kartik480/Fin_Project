<?php
// Encrypts descriptions saved before migration 001: php bin/encrypt-descriptions.php
// It can be stopped at any moment and started again. "undo" makes them readable again, only before that migration is undone.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
$undo = ($argv[1] ?? '') === 'undo';
if (isset($argv[1]) && !$undo) { echo "Use no word, or undo.\n"; exit(1); }
$from = $undo ? 'narration_enc' : 'narration'; $n = 0; $per = []; $db = Db::pdo();
while ($rows = Db::all("SELECT id,tenant_id,verification_id,seq,narration,narration_enc FROM statement_transactions WHERE $from IS NOT NULL ORDER BY id LIMIT 200")) {
    // Each group is saved whole or not at all, and each row changes both columns together.
    $db->beginTransaction();
    try {
        foreach ($rows as $r) {
            $to = $undo ? [Verification::openText($r), null] : [null, Verification::lockText((int)$r['verification_id'], (int)$r['seq'], $r['narration'])];
            $n += $k = Db::q("UPDATE statement_transactions SET narration=?, narration_enc=? WHERE tenant_id=? AND id=? AND $from IS NOT NULL", [...$to, $r['tenant_id'], $r['id']])->rowCount();
            $per[$r['tenant_id']] = ($per[$r['tenant_id']] ?? 0) + $k;
        }
        $db->commit();
    } catch (Throwable $t) { $db->rollBack(); throw $t; }
    echo "$n done\n";
}
if ($undo) Db::q('UPDATE statement_transactions SET narration=? WHERE narration IS NULL AND narration_enc IS NULL', [Verification::REMOVED]);
foreach ($per as $tenant => $k) audit($tenant, 'server command', $undo ? 'descriptions_decrypted' : 'descriptions_encrypted', '', "rows=$k");
// Rewrites the table, because MySQL keeps old text in its files until the space is used again.
if (!$undo && $n && Db::isMysql()) $db->query('OPTIMIZE TABLE statement_transactions')->fetchAll();
echo $undo ? "Descriptions are readable again. Stop the website before you undo the database change.\n" : "All descriptions are encrypted. Older backups still hold them readable.\n";
