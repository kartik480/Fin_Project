<?php
// php -d extension=zip tests/load.php [minutes] [people,people,...]      Defaults: 5 minutes for each of 1,5,10,20
// Measures how many uploads this machine handles, with INVENTED statements. FINTRUST_TEST_DSN / _USER / _PASS must point at an EMPTY MySQL database.
// It starts its own website: 8 PHP processes, like deploy/php-pool.conf. Each "person" signs in, uploads, and uploads again as soon as the answer comes.
// shortcut: without Nginx, HTTPS and ClamAV, add them when a trial server exists
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$stop = function (string $why): never { fwrite(STDERR, "$why\n"); exit(1); };
$root = dirname(__DIR__); $minutes = (float)($argv[1] ?? 5); $levels = array_map('intval', explode(',', $argv[2] ?? '1,5,10,20'));
$dsn = (string)getenv('FINTRUST_TEST_DSN');
if (!preg_match('/^mysql:.*dbname=([^;]+)/', $dsn, $m)) $stop('Set FINTRUST_TEST_DSN to an empty MySQL database, such as mysql:host=127.0.0.1;port=3306;dbname=fintrust_load;charset=utf8mb4');
// The name alone decides, so another address for the same server does not get past this.
foreach (array_filter(["$root/config.php", '/etc/fintrust/config.php', (string)getenv('FINTRUST_CONFIG')], 'is_file') as $f)
    if (preg_match('/dbname=([^;]+)/', (require $f)['db']['dsn'] ?? '', $x) && strcasecmp(trim($x[1]), trim($m[1])) === 0) $stop("Refused: $m[1] is the database in config.php. Nothing was changed.");
if ($minutes <= 0 || min($levels) < 1 || max($levels) > 100) $stop('Use more than 0 minutes, and 1 to 100 people.');
foreach (['curl', 'zip'] as $x) if (!extension_loaded($x)) $stop("The PHP extension $x is needed. Run: php -d extension=$x tests/load.php");

const WORKERS = 8;
$win = PHP_OS_FAMILY === 'Windows'; $W = sys_get_temp_dir() . '/ft-load-' . bin2hex(random_bytes(4));
foreach (['', '/files', '/store', '/sessions', '/tmp'] as $d) mkdir($W . $d, 0700);
file_put_contents("$W/config.php", '<?php return ' . var_export(['db' => ['dsn' => $dsn, 'user' => getenv('FINTRUST_TEST_USER') ?: '', 'pass' => getenv('FINTRUST_TEST_PASS') ?: ''], 'app_key' => base64_encode(random_bytes(32)), 'storage_dir' => "$W/store", 'max_upload_mb' => 15,
    'retention_days' => 90, 'description_days' => 90, 'review_all' => true, 'poppler_dir' => getenv('POPPLER_DIR') ?: ($win ? glob("$root/tools/poppler/*/Library/bin")[0] ?? '' : ''),
    'tesseract_dir' => getenv('TESSERACT_DIR') ?: ($win ? 'C:/Program Files/Tesseract-OCR' : '')], true) . ';');
putenv("FINTRUST_CONFIG=$W/config.php"); putenv('OMP_THREAD_LIMIT=1');
require "$root/src/bootstrap.php"; require __DIR__ . '/statements.php';
$tables = fn() => array_column(Db::all('SELECT table_name AS n FROM information_schema.tables WHERE table_schema=DATABASE()'), 'n');
$clean = function (string $dir) use (&$clean) { foreach (array_diff(scandir($dir), ['.', '..']) as $x) is_dir("$dir/$x") ? $clean("$dir/$x") . rmdir("$dir/$x") : unlink("$dir/$x"); };
$procs = []; $kill = function () use (&$procs) { foreach ($procs as $p) if (is_resource($p)) { proc_terminate($p, 9); proc_close($p); } $procs = []; };
register_shutdown_function(function () use ($kill, $clean, $W) { $kill(); $clean($W); rmdir($W); });
if ($tables()) $stop("Refused: the database $m[1] is not empty. Nothing was changed.");

// ---- Files: three sizes and three bank styles, each with its own figures ----
$pool = []; $codes = array_keys($BANKS); $make = function (string $kind, string $name, int $n, callable $write) use (&$pool, $W) { $write("$W/files/$name"); $pool[$kind][] = ["$W/files/$name", $n]; };
for ($i = 0; $i < 36; $i++) { $c = $codes[$i % 3]; $n = [60, 150, 300][intdiv($i, 3) % 3]; $r = rows($BANKS[$c], 1000 + $i, $n); $make('pdf', "p$i.pdf", $n, fn($f) => pdf($f, draw($c, $r)[0])); }
for ($i = 0; $i < 9; $i++) { $c = $codes[$i % 3]; $n = [60, 150, 300][intdiv($i, 3)]; $r = rows($BANKS[$c], 2000 + $i, $n); $make('sheet', "s$i.csv", $n, fn($f) => csv_file($f, cells($c, $r))); $r = rows($BANKS[$c], 3000 + $i, $n); $make('sheet', "x$i.xlsx", $n, fn($f) => xlsx_file($f, cells($c, $r))); }
for ($i = 0; $i < 6; $i++) { $c = $codes[$i % 3]; $r = rows($BANKS[$c], 4000 + $i, 60); $make('scan', "o$i.pdf", 60, function ($f) use ($c, $r) { pdf($f, draw($c, $r)[0]); pdf($f, [], pictures($f, 'jpeg')); }); }
$mix = ['pdf', 'pdf', 'sheet', 'pdf', 'pdf', 'scan', 'pdf', 'sheet', 'pdf', 'pdf']; // 70% PDF, 20% Excel or CSV, 10% scans
$pct = function (array $x, float $p): float { sort($x); return $x ? round($x[max(0, (int)ceil($p * count($x)) - 1)], 2) : 0.0; };

$out = ['started' => now() . ' UTC', 'php' => PHP_VERSION, 'os' => php_uname('s') . ' ' . php_uname('r') . ' ' . php_uname('v'), 'database' => Db::one('SELECT VERSION() v')['v'], 'minutes' => $minutes, 'php_processes' => WORKERS, 'files' => array_map('count', $pool), 'runs' => []];
foreach ($levels as $people) {
    Db::createSchema(); $tenant = Db::insert('tenants', ['name' => 'Load', 'created_at' => now()]); $hash = password_hash('invented-load-1', PASSWORD_DEFAULT);
    $ports = [];
    for ($i = 0; $i < WORKERS; $i++) { $s = stream_socket_server('tcp://127.0.0.1:0'); $ports[$i] = stream_socket_get_name($s, false); fclose($s); }
    $env = ['TMP' => "$W/tmp", 'TEMP' => "$W/tmp", 'TMPDIR' => "$W/tmp"] + getenv();
    foreach ($ports as $i => $host) $procs[$i] = proc_open([PHP_BINARY, '-d', 'session.save_path=' . "$W/sessions", '-d', 'memory_limit=512M', '-d', 'upload_max_filesize=15M', '-d', 'post_max_size=16M', '-S', $host, '-t', "$root/public", "$root/public/index.php"], [['pipe', 'r'], ['file', "$W/w$i.log", 'w'], ['file', "$W/w$i.log", 'a']], $pp[$i], null, $env, ['bypass_shell' => true]);
    foreach ($ports as $host) for ($t = 0; $t < 100 && !($x = @stream_socket_client("tcp://$host")); $t++) usleep(100000);

    // One request. Returns a curl handle; the answer's headers are kept in full.
    $ask = function (int $w, string $path, string $cookie, ?array $post) use (&$ports) { $c = curl_init("http://{$ports[$w]}$path"); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 330, CURLOPT_HTTPHEADER => ["Cookie: $cookie", 'Expect:']] + ($post === null ? [] : [CURLOPT_POSTFIELDS => $post])); return $c; };
    $who = [];
    for ($i = 0; $i < $people; $i++) {
        $u = Db::insert('users', ['tenant_id' => $tenant, 'name' => "Person $i", 'email' => "p$i@load.test", 'password_hash' => $hash, 'role' => 'officer', 'created_at' => now()]); $secret = random_bytes(20);
        $code = Auth::enableTwoStep(Db::one('SELECT * FROM users WHERE id=?', [$u]), $secret, Totp::code($secret, intdiv(time(), 30)))[0]; $cookie = ''; $csrf = '';
        $go = function (string $path, ?array $post = null) use ($ask, &$cookie, &$csrf) { $a = (string)curl_exec($ask(0, $path, $cookie, $post === null ? null : $post + ['_csrf' => $csrf])); if (preg_match_all('/^Set-Cookie: (fintrust=[^;]+)/mi', $a, $m)) $cookie = end($m[1]); if (preg_match('/name="_csrf" value="(\w+)"/', $a, $m)) $csrf = $m[1]; return $a; };
        $go('/login'); $go('/login', ['email' => "p$i@load.test", 'password' => 'invented-load-1']); $go('/login/code'); $go('/login/code', ['code' => $code]);
        if (!str_contains($go('/app/new'), 'name="statement"')) $stop("Person $i could not sign in.");
        $who[$i] = [$cookie, $csrf];
    }

    // CPU and free memory of the whole machine, every 5 seconds
    $meter = "$W/meter.csv"; $cpu = $mem = [];
    if ($win) $procs['meter'] = proc_open(['typeperf', '-si', '5', '\Processor(_Total)\% Processor Time', '\Memory\Available MBytes'], [['pipe', 'r'], ['file', $meter, 'w'], ['file', "$W/meter.log", 'w']], $pm, null, null, ['bypass_shell' => true]);
    $stat = function (): array { $x = array_map('intval', array_slice(preg_split('/\s+/', strtok(file_get_contents('/proc/stat'), "\n")), 1, 8)); return [array_sum($x), $x[3] + $x[4]]; };
    $sample = function () use (&$cpu, &$mem, &$last, $stat) { $x = $stat(); if ($last && $x[0] > $last[0]) $cpu[] = 100 * (1 - ($x[1] - $last[1]) / ($x[0] - $last[0])); $last = $x; preg_match('/MemAvailable:\s+(\d+)/', file_get_contents('/proc/meminfo'), $m); $mem[] = $m[1] / 1024; };
    $last = null; $tick = 0;

    // Requests wait in one queue for a free PHP process, as they do in front of PHP-FPM.
    $multi = curl_multi_init(); $free = range(0, WORKERS - 1); $queue = []; $busy = []; $sent = 0; $turn = []; $done = []; $errors = []; $began = microtime(true); $end = $began + $minutes * 60;
    for ($i = 0; $i < $people; $i++) $queue[] = [$i, $began];
    while ($busy || microtime(true) < $end) {
        while ($free && $queue && microtime(true) < $end) {
            [$i, $asked] = array_shift($queue); $w = array_shift($free); $kind = $mix[$sent % 10]; [$file, $rows] = $pool[$kind][($turn[$kind] = ($turn[$kind] ?? -1) + 1) % count($pool[$kind])];
            $c = $ask($w, '/app/new', $who[$i][0], ['_csrf' => $who[$i][1], 'customer_ref' => "LOAD-$sent", 'legal_basis' => 'consent', 'consent_note' => 'Invented', 'pdf_password' => '', 'statement' => new CURLFile($file)]);
            curl_multi_add_handle($multi, $c); $busy[spl_object_id($c)] = [$c, $i, $w, $kind, $rows, $asked, microtime(true), "LOAD-$sent"]; $sent++;
        }
        curl_multi_exec($multi, $x); if ($busy) curl_multi_select($multi, 0.05); else usleep(1000);
        while ($r = curl_multi_info_read($multi)) {
            [$c, $i, $w, $kind, $rows, $asked, $start, $ref] = $busy[spl_object_id($r['handle'])]; unset($busy[spl_object_id($c)]); $t = microtime(true); $a = (string)curl_multi_getcontent($c); $http = curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_multi_remove_handle($multi, $c);
            if ($http === 303 && preg_match('/^Location: \/app\/verifications\/(FT-IN-[\w-]+)/mi', $a, $m)) $done[$ref] = [$m[1], $kind, $rows, $t - $asked, $start - $asked, $t <= $end];
            else { $why = $http ? "HTTP $http" . (preg_match('/class="[^"]*\bbad\b[^"]*"[^>]*>([^<]{5,160})/', $a, $m) ? ": $m[1]" : '') : 'no answer: ' . curl_error($c); $errors["$kind $why"] = ($errors["$kind $why"] ?? 0) + 1; }
            $free[] = $w; $queue[] = [$i, $t];
        }
        if (!$win && microtime(true) > $tick) { $sample(); $tick = microtime(true) + 5; }
    }
    unset($c, $r, $multi); // curl keeps the last files open, and Windows then cannot delete them
    if ($win) { proc_terminate($procs['meter'], 9); proc_close($procs['meter']); unset($procs['meter']); foreach (file($meter) as $l) if (preg_match('/^"[\d\/]+ [\d:.]+","([\d.]+)","([\d.]+)"/', $l, $m)) { $cpu[] = (float)$m[1]; $mem[] = (float)$m[2]; } }

    // Nothing lost, nothing doubled, nothing left behind
    $bad = []; $saved = Db::all('SELECT id, reference, customer_ref FROM verifications WHERE tenant_id=?', [$tenant]); $by = array_column($saved, null, 'customer_ref');
    foreach ($done as $ref => [$case, $kind, $rows]) if (($by[$ref]['reference'] ?? '') !== $case) $bad[] = "$ref: lost"; elseif (($n = (int)Db::one('SELECT COUNT(*) c FROM statement_transactions WHERE tenant_id=? AND verification_id=?', [$tenant, $by[$ref]['id']])['c']) !== $rows && ($kind !== 'scan' || $n * 10 < $rows * 9)) $bad[] = "$ref: $n of $rows transactions";
    if (count($by) !== count($saved)) $bad[] = count($saved) - count($by) . ' double case(s)';
    if (count($saved) !== count($done)) $bad[] = count($saved) . ' cases saved, but ' . count($done) . ' uploads were answered with a case';
    if (Db::one('SELECT COUNT(*) c FROM reports')['c'] != count($saved)) $bad[] = 'not one report for each case';
    if (audit_broken_at($tenant)) $bad[] = 'audit chain broken';
    if (Db::one("SELECT COUNT(*) c FROM audit_events WHERE action='verification_created'")['c'] != count($saved)) $bad[] = 'not one audit entry for each case';
    if (count(glob("$W/store/*")) !== count($saved)) $bad[] = 'stored files do not match the cases';
    if ($x = array_diff(scandir("$W/tmp"), ['.', '..'])) $bad[] = count($x) . ' temporary file(s) left: ' . implode(' ', array_slice($x, 0, 5));
    [$code, $said] = Statement::run([PHP_BINARY, "$root/bin/check-data.php"], 300); if ($code) $bad[] = 'check-data: ' . clip(trim($said), 300);
    $log = ''; foreach (array_keys($ports) as $i) $log .= file_get_contents("$W/w$i.log"); preg_match_all('/PHP (?:Fatal|Warning|Deprecated)[^\n]*|Uncaught[^\n]*/', $log, $m); foreach (array_slice(array_unique($m[0]), 0, 5) as $l) $bad[] = 'server log: ' . clip($l, 300);

    $in = array_filter($done, fn($d) => $d[5]); $time = array_column($done, 3); $kinds = []; foreach (['pdf', 'sheet', 'scan'] as $k) { $x = array_column(array_filter($done, fn($d) => $d[1] === $k), null); $kinds[$k] = ['cases' => count($x), 'typical_s' => $pct(array_map(fn($d) => $d[3] - $d[4], $x), 0.5), 'slowest_5pc_s' => $pct(array_map(fn($d) => $d[3] - $d[4], $x), 0.95)]; }
    $out['runs'][] = $run = ['people' => $people, 'uploads' => $sent, 'cases' => count($done), 'cases_per_minute' => round(count($in) / $minutes, 1), 'typical_s' => $pct($time, 0.5), 'slowest_5pc_s' => $pct($time, 0.95), 'longest_s' => $pct($time, 1), 'typical_wait_s' => $pct(array_column($done, 4), 0.5), 'work_by_kind' => $kinds, 'errors' => $errors,
        'cpu_average_pc' => $cpu ? round(array_sum($cpu) / count($cpu)) : null, 'cpu_peak_pc' => $cpu ? round(max($cpu)) : null, 'free_mb_start' => $mem ? round($mem[0]) : null, 'free_mb_lowest' => $mem ? round(min($mem)) : null, 'checks' => $bad ?: 'all passed'];
    echo json_encode($run, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    file_put_contents(__DIR__ . '/load-results.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    $kill(); foreach (['store', 'sessions', 'tmp'] as $d) $clean("$W/$d");
    Db::pdo()->exec('SET FOREIGN_KEY_CHECKS=0'); foreach ($tables() as $t) Db::pdo()->exec("DROP TABLE `$t`"); Db::pdo()->exec('SET FOREIGN_KEY_CHECKS=1');
}
exit(array_filter($out['runs'], fn($r) => $r['checks'] !== 'all passed' || $r['errors']) ? 1 : 0);
