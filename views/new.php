<h1>New verification</h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" enctype="multipart/form-data" class="form" data-busy="Checking the statement…"><?= csrf_field() ?>
<label>Bank statement<input type="file" name="statement" accept=".pdf,.csv,.xlsx,.xls,.jpg,.jpeg,.png" required><span class="hint">The original PDF from the bank works best. PDF, CSV, Excel (.xlsx), JPG or PNG, up to <?= e(config('max_upload_mb')) ?> MB. Scans and photos need Tesseract on this server. Scans, photos, CSV and Excel files always go to a reviewer.</span></label>
<label>PDF password, if it has one<input type="password" name="pdf_password" autocomplete="off"><span class="hint">Used once to open the file. Never saved.</span></label>
<label>Customer or loan reference<input name="customer_ref" required maxlength="80" value="<?= e(input('customer_ref')) ?>"><span class="hint">Use your own ID, not a name, PAN or Aadhaar number.</span></label>
<label>Legal basis<select name="legal_basis" required><option value="">Choose one</option><?php foreach (Verification::BASIS as $k => $l): ?><option value="<?= $k ?>"<?= input('legal_basis') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></label>
<label>Consent or contract record<input name="consent_note" required maxlength="255" placeholder="Form 7, signed 12 Dec 2026" value="<?= e(input('consent_note')) ?>"></label>
<button class="btn">Check statement</button></form>
