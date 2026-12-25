<?php $me = Auth::user(); $waiting = Auth::can('review') ? Db::one("SELECT COUNT(*) c FROM verifications WHERE tenant_id=? AND status IN ('pending_review'" . ($me['role'] === 'admin' ? ",'escalated'" : '') . ')', [$me['tenant_id']])['c'] + Db::one('SELECT COUNT(*) c FROM account_checks WHERE tenant_id=? AND review_decision IS NULL AND status IN (' . REVIEWABLE . ')', [$me['tenant_id']])['c'] : 0; $operate = Auth::can('operate');
$nav = [['/app', 'Dashboard', true], ['/app/new', 'New verification', Auth::can('create')], ['/app/verifications', 'Verifications', true], ['/app/accounts', 'Account checks', true], ['/app/review', 'Review queue', Auth::can('review')], ['/app/number-check', 'Number check', true], ['/app/users', 'Users', Auth::can('manage')], ['/app/api-keys', 'API keys', Auth::can('manage')], ['/app/audit', 'Audit log', Auth::can('audit')], ['/app/operator/providers', 'Providers', $operate], ['/app/operator/countries/IN', 'Domestic', $operate], ['/app/operator/countries', 'International', $operate], ['/app/operator/usage', 'Usage', $operate], ['/app/account', 'Your account', true]]; ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | YEEDI FINTRUST INDIA</title>
<link rel="stylesheet" href="/assets/app.css"><script src="/assets/app.js" defer></script>
</head>
<body class="app">
<a class="skip" href="#main">Skip to content</a>
<aside class="side">
  <a class="brand" href="/app">YEEDI <b>FINTRUST</b><small>India</small></a>
  <button class="menu" type="button" aria-expanded="false" aria-controls="nav">Menu</button>
  <nav id="nav" aria-label="Main">
    <?php foreach ($nav as [$h, $l, $show]) if ($show): ?>
    <a href="<?= $h ?>"<?= $GLOBALS['path'] === $h ? ' aria-current="page"' : '' ?>><?= $l ?><?php if ($h === '/app/review' && $waiting): ?><span class="count"><?= $waiting ?></span><?php endif ?></a>
    <?php endif ?>
    <form method="post" action="/logout"><?= csrf_field() ?><button class="link">Sign out</button></form>
    <p class="who"><?= e($me['name']) ?><br><?= e($me['tenant_name']) ?></p>
  </nav>
</aside>
<main id="main">
<?php if ($f = flash()): ?><p class="note <?= e($f[0]) ?>" role="status"><?= e($f[1]) ?></p><?php endif ?>
<?= $content ?>
</main>
</body></html>
