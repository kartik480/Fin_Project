<header class="head"><h1>Account checks</h1><?php if (Auth::can('create')): ?><div class="actions"><a class="btn" href="/app/accounts/new">New account check</a><a class="btn quiet" href="/app/accounts/bulk">Bulk upload</a></div><?php endif ?></header>
<form class="filters" method="get">
<label>Search<input type="search" name="q" value="<?= e($q) ?>" placeholder="Reference, customer or bank"></label>
<label>Status<select name="status"><option value="">All</option><?php foreach (AccountCheck::STATUSES as $s): ?><option value="<?= $s ?>"<?= $s === $status ? ' selected' : '' ?>><?= words(strtolower($s)) ?></option><?php endforeach ?></select></label>
<?php if ($batch !== ''): ?><input type="hidden" name="batch" value="<?= e($batch) ?>"><?php endif ?><button class="btn quiet">Apply</button></form>
<?php if ($batch !== ''): ?><p>Only the checks of one uploaded file. <a href="/app/accounts">Show all</a></p><?php endif ?>
<?php if (!$rows): ?><p class="empty"><?= $q !== '' || $status !== '' || $batch !== '' ? 'No matches. <a href="/app/accounts">Clear the filters</a>' : 'Nothing here yet.' ?></p><?php else: require __DIR__ . '/_accounts.php'; endif; $size = 25; require __DIR__ . '/_pages.php' ?>
