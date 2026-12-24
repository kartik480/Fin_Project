<header class="head"><div><h1>Number check</h1><p class="sub">Tests the format of a PAN, GSTIN or IFSC. The number is not saved.</p></div></header>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($result): ?>
<div class="note <?= $result['wrong'] ? 'bad' : 'ok' ?>" role="status"><b><?= $result['wrong'] ? 'Format is wrong' : 'Format is right' ?></b>
<dl class="pairs"><dt>Type</dt><dd><?= e($type) ?></dd><?php if ($result['masked']): ?><dt>Number</dt><dd><?= e($result['masked']) ?></dd><?php endif ?>
<?php foreach ($result['facts'] as $k => $x): ?><dt><?= e($k) ?></dt><dd><?= e($x) ?></dd><?php endforeach ?></dl>
<?php if ($result['wrong']): ?><ul><?php foreach ($result['wrong'] as $x): ?><li><?= e($x) ?></li><?php endforeach ?></ul><?php endif ?>
<p>This checks the format only. It does not show that the number exists, is active, or belongs to this person or business.</p>
<p>Official source: not checked</p></div>
<?php endif ?>
<form method="post" action="/app/number-check" class="form" autocomplete="off"><?= csrf_field() ?>
<label>Type<select name="type" required><option value="">Choose one</option><?php foreach (NumberCheck::TYPES as $k => $n): ?><option<?= $type === $k ? ' selected' : '' ?>><?= $k ?></option><?php endforeach ?></select><span class="hint">GSTIN: ordinary business numbers only. Numbers for tax deductors, UN bodies and businesses outside India can follow other patterns and may show as wrong.</span></label>
<label>Number<input name="number" required maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false"></label>
<p class="actions"><button class="btn">Check</button></p></form>
