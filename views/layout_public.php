<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | YEEDI FINTRUST AI</title>
<link rel="stylesheet" href="/assets/app.css"><script src="/assets/app.js" defer></script>
</head>
<body class="public">
<a class="skip" href="#main">Skip to content</a>
<header class="top"><div class="wrap">
  <a class="brand" href="/">YEEDI <b>FINTRUST</b> AI</a>
  <button class="menu" type="button" aria-expanded="false" aria-controls="nav">Menu</button>
  <nav id="nav" aria-label="Main">
    <?php foreach (['/services' => 'What it checks', '/india' => 'India', '/global' => 'Global', '/solutions/banking' => 'Solutions', '/pricing' => 'Pricing', '/security' => 'Security', '/developers' => 'Developers', '/contact' => 'Contact'] as $h => $l): ?>
    <a href="<?= $h ?>"<?= $GLOBALS['path'] === $h || $l === 'Solutions' && str_starts_with($GLOBALS['path'], '/solutions/') ? ' aria-current="page"' : '' ?>><?= $l ?></a>
    <?php endforeach ?>
    <a class="btn small" href="/login">Sign in</a>
  </nav>
</div></header>
<main id="main">
<?php if ($f = flash()): ?><div class="wrap"><p class="note <?= e($f[0]) ?>" role="status"><?= e($f[1]) ?></p></div><?php endif ?>
<?= $content ?>
</main>
<footer class="foot"><div class="wrap">
  <p><b>YEEDI PAYMENT SOLUTION LIMITED</b><br>One Platform. Global Financial Trust.</p>
  <nav aria-label="More pages"><?php foreach (['/about' => 'About', '/solutions/banking' => 'Banks and lenders', '/solutions/fintech' => 'FinTech', '/solutions/government' => 'Government', '/solutions/enterprise' => 'Enterprise', '/check-report' => 'Check a report'] as $h => $l): ?><a href="<?= $h ?>"><?= $l ?></a><?php endforeach ?></nav>
  <p>Results are evidence to support a decision. They are not a bank confirmation or a lending decision.</p>
</div></footer>
</body></html>
