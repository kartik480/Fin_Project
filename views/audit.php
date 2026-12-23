<h1>Audit log</h1>
<p class="note <?= $broken ? 'bad' : 'ok' ?>"><?= $broken ? 'The chain breaks at event ' . e($broken) . '. An entry was changed or removed outside the application.' : 'The chain is intact across ' . e($total) . ' events.' ?></p>
<div class="scroll"><table><thead><tr><th>Time</th><th>Who</th><th>Action</th><th>Target</th><th>Detail</th><th>Address</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td class="nw"><?= ist($r['created_at']) ?></td><td><?= e($r['actor']) ?></td><td><?= e(words($r['action'])) ?></td><td><?= e($r['target']) ?></td><td><?= e($r['detail']) ?></td><td><?= e($r['ip']) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php $size = 50; require __DIR__ . '/_pages.php' ?>
