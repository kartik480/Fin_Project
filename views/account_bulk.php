<h1>Bulk account checks</h1><p class="sub">One CSV file, at most <?= AccountCheck::BULK_MAX ?> lines. If any line is wrong, nothing is saved.</p>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" enctype="multipart/form-data" class="form" data-busy="Checking the file…"><?= csrf_field() ?>
<label>CSV file<input type="file" name="file" accept=".csv" required><span class="hint">In Excel, format the account number column as text and save as “CSV UTF-8”. Otherwise Excel changes long numbers.</span></label>
<?php $perLine = true; require __DIR__ . '/_method.php'; require __DIR__ . '/_consent.php' ?>
<button class="btn">Upload and check</button></form>
<h2>The file</h2><p>The first line names the columns. Each line has the consent record of its own person.</p>
<pre>customer_ref,ifsc,account_number,holder,consent_record
LOAN-10422,ABCD0123456,000012345678,Invented Person,Form 7 of 12 Dec 2026</pre>
