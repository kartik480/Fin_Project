<?php
// A provider for tests, with the answers from Cashfree's public documents. It only runs on PHP's own test server on this PC:
//   FAKE_DIR=folder php -S 127.0.0.1:PORT tests/fake-provider.php
// The last four digits of the account number choose what happens. Each accepted request is one line in paid.log, as if it cost money.
declare(strict_types=1);
if (PHP_SAPI !== 'cli-server' || $_SERVER['SERVER_NAME'] !== '127.0.0.1' || !$dir = getenv('FAKE_DIR')) { http_response_code(404); exit; }
$say = function (int $http, array $body): never { http_response_code($http); header('Content-Type: application/json'); echo json_encode($body); exit; };
$first = function (string $what) use ($dir): bool { $f = "$dir/once-" . md5($what); return !is_file($f) && file_put_contents($f, 'x'); };
if (($_SERVER['HTTP_X_CLIENT_ID'] ?? '') !== 'invented-client-id' || !in_array($_SERVER['HTTP_X_CLIENT_SECRET'] ?? '', ['invented-secret-0001', 'invented-secret-0002'], true)) $say(401, ['type' => 'authentication_error', 'code' => 'authentication_failed', 'message' => 'Invalid clientId and clientSecret combination']);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $path === '/verification/bank-account/async') {
    $raw = (string)file_get_contents('php://input'); $in = json_decode($raw, true); $id = $in['user_id']; $case = substr($in['bank_account'], -4); file_put_contents("$dir/requests.log", "$raw\n", FILE_APPEND);
    if (!preg_match('/^\w{1,40}$/', $id)) $say(400, ['code' => 'user_id_value_invalid']);
    if (is_file("$dir/$id")) $say(400, ['type' => 'validation_error', 'code' => 'user_id_already_exists', 'message' => 'user_id already exists.']);
    if ($case === '0007' && $first($id) || $case === '0013') $say(502, ['type' => 'internal_error', 'code' => 'verification_failed']);
    if ($case === '0008' && $first($id)) $say(429, ['type' => 'rate_limit_error', 'code' => 'too_many_requests_per_operation']);
    if ($case === '0009') $say(422, ['type' => 'validation_error', 'code' => 'insufficient_balance']);
    if ($case === '0011') { header('Location: http://127.0.0.1:1/other', true, 302); exit; }
    file_put_contents("$dir/$id", $case); file_put_contents("$dir/paid.log", "$id\n", FILE_APPEND);
    if ($case === '0006') sleep(2);
    if ($case === '0010') { echo '<html>not JSON'; exit; }
    $say(200, ['reference_id' => 34, 'user_id' => $id, 'account_status' => 'RECEIVED', 'account_status_code' => 'VALIDATION_IN_PROGRESS']);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $path === '/verification/bank-account') {
    $id = basename((string)($_GET['user_id'] ?? '')); if (!is_file("$dir/$id")) $say(404, ['type' => 'validation_error', 'code' => 'user_id_not_found', 'message' => 'user_id does not exist.']);
    $case = file_get_contents("$dir/$id"); $none = ['reference_id' => 34, 'name_at_bank' => null, 'utr' => null];
    if ($case === '0005' && $first("ask$id")) $say(200, $none + ['account_status' => 'RECEIVED', 'account_status_code' => 'VALIDATION_IN_PROGRESS']);
    $say(200, match ($case) {
        '0003' => $none + ['account_status' => 'INVALID', 'account_status_code' => 'INVALID_ACCOUNT_FAIL'],
        '0004' => $none + ['account_status' => 'FAILED', 'account_status_code' => 'FAILED_AT_BANK'],
        '0012' => $none + ['account_status' => 'INVALID', 'account_status_code' => 'ACCOUNT_BLOCKED'],
        '0002' => ['name_at_bank' => 'RAVI SAMPLE'] + $none + ['account_status' => 'VALID', 'account_status_code' => 'ACCOUNT_IS_VALID'],
        default => ['name_at_bank' => 'ZUBEDA INVENTEDNAME', 'utr' => '000000000000'] + $none + ['account_status' => 'VALID', 'account_status_code' => 'ACCOUNT_IS_VALID'],
    });
}
$say(404, ['code' => 'not_found']);
