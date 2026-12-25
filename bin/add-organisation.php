<?php
// Adds an organisation and its first administrator: php bin/add-organisation.php
// With --operator it adds YEEDI's own organisation, whose admins manage countries and providers. There can be only one.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../src/bootstrap.php';
if (!function_exists('ask')) { function ask(string $q, string $d = ''): string { echo "$q: "; $a = trim((string)fgets(STDIN)); return $a === '' ? $d : $a; } }

$operator = in_array('--operator', $argv, true);
if ($operator && Db::one('SELECT id FROM tenants WHERE is_operator=1')) { echo "YEEDI's own organisation exists already. Nothing was added.\n"; exit(1); }
$org = ask('Organisation name'); $name = ask('Administrator name'); $email = strtolower(ask('Administrator email'));
$pw = ask('Administrator password, 12 or more characters (visible as you type)');
$err = !$org || !$name || !filter_var($email, FILTER_VALIDATE_EMAIL) ? 'Organisation, name and a valid email are needed.' : Auth::passwordProblem($pw);
if (!$err && Db::one('SELECT id FROM users WHERE email=?', [$email])) $err = 'That email is already used.';
if ($err) { echo "$err Nothing was added. Run this again: php bin/add-organisation.php\n"; exit(1); }
$t = Db::insert('tenants', ['name' => $org, 'created_at' => now()] + ($operator ? ['is_operator' => 1] : []));
Db::insert('users', ['tenant_id' => $t, 'name' => $name, 'email' => $email, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'role' => 'admin', 'created_at' => now()]);
audit($t, 'installer', 'organisation_created', $org, $operator ? 'operator' : '');
echo getenv('FINTRUST_CONFIG') ? "Done. Now sign in on the website.\n" : "Done. Start the site with: php -S localhost:8000 -t public public/index.php\nThen open http://localhost:8000/login\n";
