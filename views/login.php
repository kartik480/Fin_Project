<section class="wrap narrow block"><h1>Sign in</h1>
<?php if ($error): ?><p class="note bad" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="form"><?= csrf_field() ?>
<label>Email<input type="email" name="email" required autocomplete="username" value="<?= e(input('email')) ?>"></label>
<label>Password<input type="password" name="password" required autocomplete="current-password"></label>
<button class="btn">Sign in</button></form>
<p class="hint">Forgot your password? Ask your administrator to set up access again.</p></section>
