<?php
// Turns off two-step sign-in for one user, for when the only administrator is locked out.
// php bin/reset-two-step.php person@example.com
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
$u = Db::one('SELECT * FROM users WHERE email=? AND totp_secret IS NOT NULL', [strtolower($argv[1] ?? '')]);
if (!$u) { echo "No user with that email has two-step sign-in on. Nothing changed.\n"; exit(1); }
Auth::disableTwoStep($u, 'server');
echo "Two-step sign-in is off for {$u['email']}. They can sign in with their password.\n";
