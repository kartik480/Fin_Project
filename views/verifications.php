<header class="head"><h1>Verifications</h1><?php if (Auth::can('create')): ?><a class="btn" href="/app/new">New verification</a><?php endif ?></header>
<form class="filters" method="get">
<label>Search<input type="search" name="q" value="<?= e($q) ?>" placeholder="Reference, customer or bank"></label>
<label>Status<select name="status"><option value="">All</option><?php foreach (Verification::STATUSES as $s): ?><option value="<?= $s ?>"<?= $s === $status ? ' selected' : '' ?>><?= words($s) ?></option><?php endforeach ?></select></label>
<button class="btn quiet">Apply</button></form>
<?php if (!$rows && ($q !== '' || $status !== '')): ?><p class="empty">No matches. <a href="/app/verifications">Clear the filters</a></p><?php else: require __DIR__ . '/_list.php'; endif; $size = 25; require __DIR__ . '/_pages.php' ?>
