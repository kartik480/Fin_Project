<section class="wrap narrow block"><h1>Enter your code</h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="form"><?= csrf_field() ?>
<label>Code<input name="code" required maxlength="20" autocomplete="one-time-code" autofocus><span class="hint">The 6 digits in your authenticator app, or one of your recovery codes.</span></label>
<button class="btn">Continue</button></form>
<p class="hint">Lost your phone and your recovery codes? Ask your administrator to reset two-step sign-in. <a href="/login">Start again</a></p></section>
