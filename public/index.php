<?php
declare(strict_types=1);

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
// PHP's built-in server: let it send real files itself.
if (PHP_SAPI === 'cli-server' && $path !== '/' && !str_contains($path, '/.') && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) return false;

ini_set('display_errors', '0');
require __DIR__ . '/../src/bootstrap.php';

header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');

$path = $path === '/' ? '/' : rtrim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];
$isApi = str_starts_with($path, '/api/');

set_exception_handler(function (Throwable $t) use ($isApi) {
    error_log('[fintrust] ' . get_class($t) . ': ' . $t->getMessage() . ' at ' . basename($t->getFile()) . ':' . $t->getLine());
    if ($isApi) json_out(500, ['error' => 'server_error', 'message' => 'The request could not be completed. Nothing was saved.']);
    http_response_code(500);
    exit('Something went wrong on the server and nothing was saved. The server log has the details.');
});

require __DIR__ . '/../src/routes.php';

if (!$isApi) {
    $https = ($_SERVER['HTTPS'] ?? 'off') !== 'off' && !empty($_SERVER['HTTPS']);
    if ($https) header('Strict-Transport-Security: max-age=31536000');
    session_name('fintrust');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https, 'path' => '/']);
    ini_set('session.use_strict_mode', '1');
    session_start();
    if ($method === 'POST') check_csrf();
    if (Auth::user()) header('Cache-Control: no-store');
}

foreach (routes() as [$m, $re, $fn]) {
    if ($m === $method && preg_match("#^$re$#", $path, $args)) { $fn(...array_slice($args, 1)); exit; }
}
if ($isApi) json_out(404, ['error' => 'not_found', 'message' => 'No such address.']);
fail(404, 'Page not found', 'The address may be mistyped or the page may have moved.');
