<section class="wrap narrow block"><h1>Check a report</h1>
<p class="lead">Confirm that a printed report matches our record. Both values are on the last page of the report.</p>
<?php if ($tried && !$result): ?><p class="note bad" role="alert">No match. Check both values. If they are correct, do not rely on this report.</p><?php endif ?>
<?php if ($result): $d = $result['data']; ?>
<div class="note <?= $result['latest'] ? 'ok' : 'warn' ?>" role="status"><b><?= $result['latest'] ? 'This report matches our record and is current.' : 'This report matches our record, but a newer version exists.' ?></b>
<dl class="pairs"><dt>Reference</dt><dd><?= e($d['reference']) ?></dd><dt>Version</dt><dd><?= e($result['version']) ?></dd><dt>Status</dt><dd><?= e(words($d['status'])) ?></dd><dt>Period</dt><dd><?= day($d['period_from']) ?> to <?= day($d['period_to']) ?></dd><dt>Closing balance</dt><dd><?= Money::rupees($d['closing_balance']) ?></dd></dl>
Compare these with your copy.</div>
<?php endif ?>
<form method="post" class="form"><?= csrf_field() ?>
<label>Report ID or reference<input name="reference" required placeholder="FT-IN-20260101-0A1B2C3D4E-V1" value="<?= e(input('reference')) ?>"></label>
<label>Check code<input name="code" required placeholder="6 characters, 4 groups" value="<?= e(input('code')) ?>"></label>
<button class="btn">Check report</button></form></section>
