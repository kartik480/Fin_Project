<h1>Review queue</h1><p class="sub">Oldest first. You cannot decide a statement you uploaded or an account check you made.</p>
<?php if (!$rows && !$checks): ?><p class="empty">Nothing is waiting for review.</p><?php endif ?>
<?php foreach (['pending_review' => 'Waiting for review', 'escalated' => 'Escalated to an admin', 'info_requested' => 'Waiting for information'] as $s => $h) if ($set = array_filter($rows, fn($r) => $r['status'] === $s)): ?>
<h2><?= $h ?></h2><div class="scroll"><table><thead><tr><th>Reference</th><th>Customer</th><th>Bank</th><th>Uploaded by</th><th>Uploaded</th><th></th></tr></thead><tbody>
<?php foreach ($set as $r): $own = $r['created_by'] == $u['id']; ?><tr><td><a href="/app/verifications/<?= e($r['reference']) ?>"><?= e($r['reference']) ?></a></td><td><?= e($r['customer_ref']) ?></td><td><?= e($r['bank_name'] ?? 'Not recognised') ?></td><td><?= e($r['maker'] ?? 'API') ?></td><td class="nw"><?= ist($r['created_at']) ?></td><td><?= $s === 'info_requested' ? 'Needs a reply' : ($s === 'escalated' && $u['role'] !== 'admin' ? 'Needs an admin' : ($own ? 'Needs another reviewer' : '')) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php endif ?>
<?php if ($checks): ?><h2>Account checks</h2><?php $rows = $checks; require __DIR__ . '/_accounts.php'; endif ?>
