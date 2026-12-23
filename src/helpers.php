<?php
declare(strict_types=1);

function config(string $key): mixed { return $GLOBALS['config'][$key] ?? null; }
function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function now(): string { return gmdate('Y-m-d H:i:s'); }

/** The visitor's address. A forwarded address counts only when our own load balancer passed it on. */
function ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    foreach (array_reverse(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')) as $x) {
        if (!our_proxy($ip) || !filter_var($x = trim($x), FILTER_VALIDATE_IP)) break;
        $ip = $x;
    }
    return $ip;
}

/** True for an address listed in trusted_proxies, such as 10.0.0.0/16. */
function our_proxy(string $ip): bool
{
    $a = @inet_pton($ip);
    foreach (config('trusted_proxies') ?? [] as $range) {
        [$net, $bits] = explode('/', "$range/"); $b = @inet_pton($net);
        if (!$a || !$b || strlen($a) !== strlen($b)) continue;
        $bits = $bits === '' ? 8 * strlen($a) : (int)$bits; $whole = intdiv($bits, 8); $mask = 0xff00 >> $bits % 8 & 0xff;
        if (substr($a, 0, $whole) === substr($b, 0, $whole) && (!$mask || (ord($a[$whole]) & $mask) === (ord($b[$whole]) & $mask))) return true;
    }
    return false;
}

function https(): bool
{
    return !in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['', 'off'], true) || our_proxy($_SERVER['REMOTE_ADDR'] ?? '') && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}
function clip(string $s, int $n): string { return mb_substr($s, 0, $n); }

/** Show a UTC database time in Indian time. */
function ist(?string $utc): string
{
    if (!$utc) return '';
    return (new DateTime($utc, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, H:i') . ' IST';
}

function day(?string $d): string { return $d ? date('d M Y', strtotime($d)) : ''; }
function words(string $s): string { return ucfirst(str_replace('_', ' ', $s)); }

function input(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? clip(trim($v), $max) : '';
}

function query(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? clip(trim($v), 100) : '';
}

function redirect(string $to): never { header("Location: $to", true, 303); exit; }

function flash(?string $msg = null, string $kind = 'ok'): ?array
{
    if ($msg !== null) { $_SESSION['flash'] = [$kind, $msg]; return null; }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf() . '">'; }

function check_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf(), $sent)) {
        fail(419, 'This form expired', 'Go back, reload the page and send it again. If you were uploading a file, it may be larger than the server accepts.');
    }
}

function fail(int $code, string $title, string $message): never
{
    http_response_code($code);
    view('error', ['title' => $title, 'message' => $message], 'public');
    exit;
}

function view(string $name, array $data = [], string $layout = 'app'): void
{
    extract($data);
    ob_start();
    require APP_ROOT . "/views/$name.php";
    $content = ob_get_clean();
    require APP_ROOT . "/views/layout_$layout.php";
}

function json_out(int $code, array $body): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** Append to the tenant's hash-chained audit trail. Never pass document contents or passwords. */
function audit(int $tenant, string $actor, string $action, string $target = '', string $detail = ''): void
{
    $own = !Db::pdo()->inTransaction();
    if ($own) Db::pdo()->beginTransaction();
    try {
        Db::lockTenant($tenant);
        $prev = Db::one('SELECT row_hash FROM audit_events WHERE tenant_id=? ORDER BY id DESC LIMIT 1', [$tenant])['row_hash'] ?? str_repeat('0', 64);
        $row = [$tenant, clip($actor, 190), $action, clip($target, 100), clip($detail, 500), ip(), now()];
        $hash = audit_hash($prev, $row);
        Db::q('INSERT INTO audit_events (tenant_id,actor,action,target,detail,ip,created_at,prev_hash,row_hash) VALUES (?,?,?,?,?,?,?,?,?)', [...$row, $prev, $hash]);
        if ($own) Db::pdo()->commit();
    } catch (Throwable $t) {
        if ($own) Db::pdo()->rollBack();
        throw $t;
    }
}

function audit_hash(string $prev, array $row): string
{
    return hash_hmac('sha256', $prev . json_encode(array_map('strval', $row)), Vault::key('audit'));
}

/** Returns the id of the first altered event, or null when the chain is intact. */
function audit_broken_at(int $tenant): ?int
{
    $prev = str_repeat('0', 64);
    foreach (Db::q('SELECT * FROM audit_events WHERE tenant_id=? ORDER BY id', [$tenant]) as $r) {
        $row = [$r['tenant_id'], $r['actor'], $r['action'], $r['target'], $r['detail'], $r['ip'], $r['created_at']];
        if ($r['prev_hash'] !== $prev || !hash_equals($r['row_hash'], audit_hash($prev, $row))) return (int)$r['id'];
        $prev = $r['row_hash'];
    }
    return null;
}
