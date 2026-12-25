<h1>New account check</h1><p class="sub">Finds out how much can be shown about a bank account. It says nothing about whether a statement is genuine.</p>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<?php require __DIR__ . '/_scope.php'; if ($c): ?><form method="post" action="/app/accounts/new" class="form" data-busy="Saving…"><?= csrf_field() ?>
<?php if ($case): ?><input type="hidden" name="case" value="<?= e($case['reference']) ?>"><p>Compared with statement <a href="/app/verifications/<?= e($case['reference']) ?>"><?= e($case['reference']) ?></a>, account <?= e($case['account_mask'] ?? 'not found') ?>.</p><?php endif ?>
<label>Customer or loan reference<input name="customer_ref" required maxlength="80" value="<?= e(input('customer_ref') ?: $case['customer_ref'] ?? '') ?>"><span class="hint">Use your own ID, not a name, PAN or Aadhaar number.</span></label>
<label><?= e($c['rule']['label'] ?? 'Bank code') ?><input name="identifier" maxlength="40" autocomplete="off"<?= $c['rule']['is_required'] ?? 1 ? ' required' : '' ?> value="<?= e(input('identifier')) ?>"></label>
<label><?= e($c['number']) ?><input name="number" required maxlength="50" autocomplete="off" inputmode="text" value="<?= e(input('number')) ?>"><span class="hint">Saved encrypted. Pages and reports show the last 4 digits only.</span></label>
<label>Account holder’s name<input name="holder" required maxlength="160" autocomplete="off" value="<?= e(input('holder')) ?>"></label>
<?php require __DIR__ . '/_method.php'; if ($c['offer']) require __DIR__ . '/_consent.php' ?>
<button class="btn">Check account</button></form><?php endif ?>
