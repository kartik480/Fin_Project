<header class="head"><h1>Dashboard</h1><?php if (Auth::can('create')): ?><a class="btn" href="/app/new">New verification</a><?php endif ?></header>
<dl class="kpis">
  <div><dt>Checked this month</dt><dd><?= e($month) ?></dd></div>
  <div><dt>Waiting for review</dt><dd><?= e(($by['pending_review'] ?? 0) + ($by['escalated'] ?? 0)) ?></dd></div>
  <div><dt>With balance breaks</dt><dd><?= e($broken) ?></dd></div>
  <div><dt>Rejected</dt><dd><?= e($by['rejected'] ?? 0) ?></dd></div>
</dl>
<?php if ($asked): ?><h2>A reviewer needs information from you</h2>
<?php $rows = $asked; require __DIR__ . '/_list.php'; endif ?>
<h2>Latest verifications</h2>
<?php $rows = $recent; require __DIR__ . '/_list.php' ?>
