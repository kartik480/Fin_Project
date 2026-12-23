<header class="head"><div><h1>Income report</h1><p class="sub"><?= e($v['reference']) ?>, customer <?= e($v['customer_ref']) ?></p></div></header>
<p>Compares what the applicant declared with the salary credits in this statement. Nothing you type here is saved, so print the report or save it as a PDF.</p>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="form"><?= csrf_field() ?>
<label>Applicant<input name="applicant" required maxlength="120" value="<?= e(input('applicant')) ?>"></label>
<label>Employer<input name="employer" required maxlength="120" value="<?= e(input('employer')) ?>"><span class="hint">Credits that carry this name are counted as salary too.</span></label>
<label>Monthly salary, in rupees<input name="salary" required maxlength="20" inputmode="decimal" value="<?= e(input('salary')) ?>"></label>
<label>The salary is<select name="basis" required><option value="">Choose one</option><?php foreach (Income::BASIS as $k => $l): ?><option value="<?= $k ?>"<?= input('basis') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select><span class="hint">Banks receive take-home pay, so that compares best.</span></label>
<label>Designation, if known<input name="designation" maxlength="120" value="<?= e(input('designation')) ?>"></label>
<label>Employment start date, if known<input type="date" name="start" value="<?= e(input('start')) ?>"></label>
<label>Residence, if known<input name="residence" maxlength="200" value="<?= e(input('residence')) ?>"></label>
<p class="actions"><button class="btn">Make report</button><a href="/app/verifications/<?= e($v['reference']) ?>">Back to the case</a></p></form>
