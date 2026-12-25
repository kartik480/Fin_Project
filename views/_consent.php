<fieldset><legend>Consent, when a provider is used</legend>
<?php if (empty($perLine)): ?><label>Consent record<input name="record" maxlength="255" placeholder="Form 7, signed 12 Dec 2026" value="<?= e(input('record')) ?>"></label><?php endif ?>
<label>Purpose<input name="purpose" maxlength="200" value="<?= e(input('purpose') ?: CONSENT_PURPOSE) ?>"></label>
<label>What the person agreed to<textarea name="wording" rows="3" maxlength="1000"><?= e(input('wording', 1000) ?: CONSENT_WORDING) ?></textarea><span class="hint">Enter the words of your own signed form. The text shown is an example and not legal advice.</span></label>
<label>Consent lasts, in days<input name="days" type="number" min="1" max="365" value="<?= e(input('days') ?: 30) ?>"></label>
</fieldset>
