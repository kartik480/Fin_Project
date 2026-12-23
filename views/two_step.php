<h1>Two-step sign-in</h1>
<?php if ($codes): ?><div class="note ok" role="status"><b>Save these recovery codes now. They are shown once.</b> Each one works once if you lose your phone.<code class="key"><?= implode('<br>', array_map('e', $codes)) ?></code></div><?php endif ?>
<?php if ($u['totp_secret'] !== null): ?>
<p class="sub">On. <?= e($left) ?> recovery code(s) left.</p>
<h2>Set it up again</h2>
<p>Use this for a new phone or new recovery codes. The old ones stop working and you set it up again straight away.</p>
<form method="post" action="/app/two-step/off" class="form"><?= csrf_field() ?>
<label>Current password<input type="password" name="password" required autocomplete="current-password"></label>
<label>Code<input name="code" required maxlength="20" autocomplete="one-time-code"><span class="hint">From your app, or a recovery code.</span></label>
<button class="btn danger">Set up again</button></form>
<?php else: ?>
<p class="sub">Everyone must set this up before they can continue. Sign-in then needs a code from your phone as well as your password.</p>
<p>In an authenticator app, add an account by typing a setup key. Name it YEEDI FINTRUST, choose time-based, and enter this key:</p>
<code class="key"><?= e(implode(' ', str_split($key, 4))) ?></code>
<form method="post" class="form"><?= csrf_field() ?>
<label>Current password<input type="password" name="password" required autocomplete="current-password"></label>
<label>Code from the app<input name="code" required maxlength="20" inputmode="numeric" autocomplete="one-time-code"><span class="hint">6 digits.</span></label>
<button class="btn">Turn on</button></form>
<?php endif ?>
