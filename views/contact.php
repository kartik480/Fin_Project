<section class="wrap narrow block"><h1>Contact us</h1>
<p class="lead">Ask for a demonstration, a price or anything else. Please do not send customer data here.</p>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="form"><?= csrf_field() ?>
<label>What is it about?<select name="about"><?php foreach (ENQUIRY as $k => $l): ?><option value="<?= $k ?>"<?= $about === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></label>
<label>Name<input name="name" required maxlength="120" autocomplete="name" value="<?= e(input('name')) ?>"></label>
<label>Organisation<input name="organisation" required maxlength="160" autocomplete="organization" value="<?= e(input('organisation')) ?>"></label>
<label>Work email<input type="email" name="email" required maxlength="190" autocomplete="email" value="<?= e(input('email')) ?>"></label>
<label>What do you need?<textarea name="message" rows="4" maxlength="900"><?= e(input('message', 1000)) ?></textarea></label>
<button class="btn">Send request</button></form></section>
