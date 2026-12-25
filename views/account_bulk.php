<h1>Bulk account checks</h1><p class="sub">One CSV file, at most <?= AccountCheck::BULK_MAX ?> lines. If any line is wrong, nothing is saved.</p>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<?php require __DIR__ . '/_scope.php'; if ($c): ?><form method="post" action="/app/accounts/bulk" enctype="multipart/form-data" class="form" data-busy="Checking the file…"><?= csrf_field() ?>
<label>CSV file<input type="file" name="file" accept=".csv" required><span class="hint">In Excel, format the account number column as text and save as “CSV UTF-8”. Otherwise Excel changes long numbers.</span></label>
<?php $perLine = true; require __DIR__ . '/_method.php'; if ($c['offer']) require __DIR__ . '/_consent.php' ?>
<button class="btn">Upload and check</button></form>
<h2>The file</h2><p>The first line names the columns. Each line has the consent record of its own person.</p>
<pre>customer_ref,<?= e($c['rule']['kind'] ?? 'ifsc') ?>,account_number,holder,consent_record
LOAN-10422,<?= $c['code'] === BankId::HOME ? 'ABCD0123456,000012345678' : '…,…' ?>,Invented Person,Form 7 of 12 Dec 2026</pre><?php if (!$c['rule']['is_required']): ?><p>The column <code><?= e($c['rule']['kind']) ?></code> may stay empty. The full <?= e($c['number']) ?> goes in <code>account_number</code>.</p><?php endif; endif ?>
