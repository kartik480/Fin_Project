<?php
// One of several processes that work at the same moment. Started by run.php on MySQL, with invented data.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
[, $maker, $checker] = array_map(fn($id) => (int)$id, $argv); $f = __DIR__ . '/../samples/clean.csv';
$u = Db::one('SELECT * FROM users WHERE id=?', [$maker]); $c = Db::one('SELECT * FROM users WHERE id=?', [$checker]);
for ($i = 0; $i < 5; $i++) {
    $ref = Verification::create(['tenant_id' => $u['tenant_id'], 'created_by' => $u['id'], 'api_key_id' => null, 'actor' => $u['email']], ['tmp_name' => $f, 'name' => 'clean.csv', 'size' => filesize($f), 'error' => 0],
        ['customer_ref' => 'LOAN-P', 'legal_basis' => 'consent', 'consent_note' => 'Invented'], '');
    Verification::decide($c, Verification::find((int)$u['tenant_id'], $ref), 'accepted', 'Checked in parallel');
}
