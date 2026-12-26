<?php
// Part of run.php: the number check page. Every number is invented. The check characters were worked out with a separate program, not with NumberCheck.
$nc = fn(string $type, string $x) => NumberCheck::check($type, NumberCheck::clean($x));
$right = fn(string $type, string $x, string $k, string $v) => ($r = $nc($type, $x))['wrong'] === [] && $r['facts'][$k] === $v;
/** True when exactly these rules failed, each named by its first words. */
$fails = fn(string $type, string $x, string ...$why) => count($w = $nc($type, $x)['wrong']) === count($why) && !array_filter($why, fn($y, $i) => !str_starts_with($w[$i], $y), ARRAY_FILTER_USE_BOTH);

ok('PAN: right format, with its holder type', $right('PAN', 'ZZZPX9999Z', 'Holder type', 'Individual') && $right('PAN', 'ZZZCX0001Z', 'Holder type', 'Company') && str_contains($nc('PAN', 'ZZZPX9999Z')['facts']['Last letter'], 'Not tested'));
ok('PAN: all ten official holder types and no other', implode(array_filter(range('A', 'Z'), fn($c) => !$nc('PAN', "ZZZ{$c}X9999Z")['wrong'])) === 'ABCFGHJLPT');
ok('PAN: each wrong part is named', $fails('PAN', 'Z1ZPX9999Z', 'Characters 1 to 3') && $fails('PAN', 'ZZZXX9999Z', 'Character 4') && $fails('PAN', 'ZZZP19999Z', 'Character 5') && $fails('PAN', 'ZZZPX99A9Z', 'Characters 6 to 9')
    && $fails('PAN', 'ZZZPX0000Z', 'Characters 6 to 9') && $fails('PAN', 'ZZZPX99999', 'Character 10') && $fails('PAN', '1ZZXX999ZZ', 'Characters 1 to 3', 'Character 4', 'Characters 6 to 9'));
ok('GSTIN: right format, with state and holder type', $right('GSTIN', '27ZZZPX9999Z1ZU', 'State', 'Maharashtra') && $right('GSTIN', '29ZZZCQ0001ZAZW', 'Holder type', 'Company') && $right('GSTIN', '38ZZZTX4321Z0ZM', 'State', 'Ladakh'));
ok('GSTIN: every other check character is refused', count(array_filter(str_split('0123456789ABCDEFGHIJKLMNOPQRSTVWXYZ'), fn($c) => $fails('GSTIN', "27ZZZPX9999Z1Z$c", 'Character 15'))) === 35);
ok('GSTIN: each wrong part is named, also inside the PAN', $fails('GSTIN', '25ZZZPX9999Z1ZY', 'Characters 1 and 2') && $fails('GSTIN', '27ZZZPX9999Z1A9', 'Character 14') && $fails('GSTIN', '27ZZZXX9999Z1ZE', 'Character 6') && $fails('GSTIN', '2712ZPX9999Z1ZN', 'Characters 3 to 5')
    && $fails('GSTIN', '27ZZZPX0000Z1ZC', 'Characters 8 to 11') && $fails('GSTIN', '27ZZZPX999991ZB', 'Character 12') && $fails('GSTIN', '27ZZZP99999Z1ZI', 'Character 7') && $fails('GSTIN', '27ZZZPX9999Z-ZU', 'Only the letters'));
ok('IFSC: right format, with the bank when it is in our list', $right('IFSC', 'HDFC0ZZZZZZ', 'Bank', 'HDFC Bank') && $right('IFSC', 'ZZZZ0999999', 'Bank', 'bank code not in our list'));
ok('IFSC: each wrong part is named', $fails('IFSC', 'HD1C0ZZZZZZ', 'Characters 1 to 4') && $fails('IFSC', 'HDFCOZZZZZZ', 'Character 5') && $fails('IFSC', 'HDFC0ZZZ/ZZ', 'Only the letters'));
$good = ['PAN' => 'ZZZPX9999Z', 'GSTIN' => '27ZZZPX9999Z1ZU', 'IFSC' => 'HDFC0ZZZZZZ']; $all = fn(callable $f) => !array_filter(array_keys($good), fn($t) => !$f($t, $good[$t]));
ok('small letters, spaces and hidden characters do not matter', $all(fn($t, $x) => !$nc($t, "  " . strtolower(chunk_split($x, 3, ' ')) . "\t\u{A0}\u{200B}\n")['wrong']));
ok('a wrong length, empty or very long input is wrong, and no part of it is shown', $all(fn($t, $x) => !array_filter([substr($x, 1), "{$x}Z", '', str_repeat($x, 20000)], fn($y) => !$fails($t, $y, 'The length is wrong') || $nc($t, $y)['masked'] !== null)));
ok('letters from other scripts and broken text are never right', $fails('PAN', 'ZZZPX9999Ζ', 'Only the letters') && $nc('PAN', "ZZZPX9999\xFF")['wrong'] !== []);
ok('only the last 4 characters are shown', $all(fn($t, $x) => $nc($t, $x)['masked'] === str_repeat('•', strlen($x) - 4) . substr($x, -4)));
ok('12 digits are noticed with any marks and in any script, but no right number is', !array_filter(['999988887777', '9999 8888 7777', '9999-8888.7777', '९९९९८८८८७७७७', 'No. 999988887777'], fn($x) => !NumberCheck::mayBeAadhaar($x)) && $all(fn($t, $x) => !NumberCheck::mayBeAadhaar($x)));

// The page, for every role
$o = $B['officer']; $tid = (int)$o['tenant_id']; Db::q('UPDATE users SET password_hash=? WHERE id=?', [password_hash('test-password-1', PASSWORD_DEFAULT), $o['id']]);
$cookie = ''; $out = $go('/app/number-check') === '/login'; $go('/login'); ok('signed-out users go to sign-in', $out && $go('/app/number-check', ['type' => 'PAN', 'number' => $good['PAN']]) === '/login');
$code = Auth::enableTwoStep($me($o['id']), $secret, $at(0))[0]; $signin($o['email']); $go('/login/code'); $go('/login/code', ['code' => $code]);
$roles = []; foreach (array_keys(Auth::ROLES) as $r) { Db::q('UPDATE users SET role=? WHERE id=?', [$r, $o['id']]); $roles[$r] = $go('/app/number-check') === '200' && str_contains($body, '<h1>Number check</h1>') && str_contains($body, 'href="/app/number-check" aria-current="page"'); }
Db::q('UPDATE users SET role=? WHERE id=?', [$o['role'], $o['id']]); ok('every role can open the page from the menu', !in_array(false, $roles, true));

$events = fn() => Db::all("SELECT * FROM audit_events WHERE action='number_format_checked' ORDER BY id"); $pages = '';
$try = function (mixed $type, mixed $number) use ($go, &$body, &$pages): string { $go('/app/number-check'); $s = $go('/app/number-check', ['type' => $type, 'number' => $number]); $pages .= $body; return $s; };
$page = function () use (&$body): string { return $body; }; // fn() would keep an old copy of $body
$note = 'This checks the format only. It does not show that the number exists, is active, or belongs to this person or business.';
$shown = fn(string $head) => str_contains($page(), "<b>$head</b>") && str_contains($page(), $note) && str_contains($page(), 'Official source: not checked') && preg_match('/<input name="number"[^>]*>/', $page(), $m) && !str_contains($m[0], 'value=');
$bad3 = ['PAN' => 'ZZZXX8888Z', 'GSTIN' => '27ZZZPX9999Z1ZA', 'IFSC' => 'HDFC1YYYYYY'];
ok('page: right and wrong numbers, both notes, and an empty input box', $all(fn($t, $x) => $try($t, $x) === '200' && $shown('Format is right') && str_contains($page(), '•' . substr($x, -4))) && $all(fn($t) => $try($t, $bad3[$t]) === '200' && $shown('Format is wrong') && str_contains($page(), '<li>Character')));
$e = $events(); ok('the audit entry holds only the type and the result', count($e) === 6 && array_column($e, 'detail') === ['type=PAN result=right', 'type=GSTIN result=right', 'type=IFSC result=right', 'type=PAN result=wrong', 'type=GSTIN result=wrong', 'type=IFSC result=wrong'] && !array_filter(array_column($e, 'target')) && audit_broken_at($tid) === null);
ok('page: empty, array and unknown input give a clear message', $try('PAN', ' ') === '422' && str_contains($body, 'Enter a number.') && $try('PAN', [$good['PAN']]) === '422' && $try(['PAN'], $good['PAN']) === '422' && str_contains($body, 'Choose the type') && $try('Passport', $good['PAN']) === '422');
$long = 'QWERT' . str_repeat('QWERT12345', 30000); ok('page: a very long number is refused and not repeated', $try('GSTIN', $long) === '200' && $shown('Format is wrong') && !str_contains($body, 'QWERT'));
$n = count($events()); $was = Db::one('SELECT COUNT(*) c FROM audit_events')['c']; $refused = fn(string $x) => $try('PAN', $x) === '422' && str_contains($page(), 'This page does not accept Aadhaar numbers. Nothing was saved.') && !preg_match('/9999|8888|7777|Format is/', $page());
ok('page: 12 digits are refused, not repeated and not logged', $refused('999988887777') && $refused('9999 8888 7777') && $refused('9999-8888-7777') && Db::one('SELECT COUNT(*) c FROM audit_events')['c'] == $was);
$body = '<input name="_csrf" value="0000">'; $c = $go('/app/number-check', ['type' => 'PAN', 'number' => $good['PAN']]); ok('page: a wrong CSRF token is refused', $c === '419' && !str_contains($body, 'ZZZPX') && count($events()) === $n);
ok('page: a number in the address is not used', $go('/app/number-check?type=PAN&number=Unused') === '200' && !str_contains($body, 'Unused') && !str_contains($body, 'Format is'));
ok('page: no word that promises more than a format check', !preg_match('/verified|genuine|valid person|KYC passed/i', $pages));

// Nothing may stay behind: whole database, session file, server log, and the pages themselves
$names = array_column(Db::all(Db::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? "SELECT name AS n FROM sqlite_master WHERE type='table'" : 'SELECT table_name AS n FROM information_schema.tables WHERE table_schema=DATABASE()'), 'n'); $dump = '';
foreach ($names as $t) foreach (Db::all("SELECT * FROM $t") as $row) $dump .= implode("\n", $row) . "\n";
$sess = @file_get_contents((ltrim(strrchr(';' . ini_get_all('session')['session.save_path']['global_value'], ';'), ';') ?: sys_get_temp_dir()) . '/sess_' . explode('=', $cookie)[1]); $log = file_get_contents("$dir/srv.log") . (($f = (string)get_cfg_var('error_log')) === '' ? '' : @file_get_contents($f)); // connections and errors. Debian and Ubuntu build the session folder into PHP, so only global_value knows it
ok('the session file and the server log were found', str_contains((string)$sess, 'csrf') && str_contains($log, 'Accepted'));
$left = array_filter(['database' => $dump, 'session' => (string)$sess, 'log' => $log, 'pages' => $pages], fn($hay) => array_filter([...$good, ...$bad3, 'ZZZPX9999', '999988887777', '9999 8888 7777', '9999-8888-7777', 'QWERT12345'], fn($x) => stripos($hay, $x) !== false));
ok('after the checks no number is in the database, session, server log or pages', !$left && str_contains($dump, 'type=GSTIN result=right'));
if ($left) echo '      found in: ', implode(', ', array_keys($left)), "\n"; // names of places, never their contents
Auth::disableTwoStep($me($o['id']), 'test');
