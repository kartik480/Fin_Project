<?php
declare(strict_types=1);

/**
 * Cashfree Bank Account Verification v2, from its public documents, read on 25 December 2026. Tried on 28 December 2026 on its test system with two of its published test accounts, never in production.
 * It uses the delayed call ("async"), because only that one takes a request number of ours. With it a repeat is refused, and a lost answer can be asked for.
 * The holder's name is not sent: we compare it ourselves.
 */
final class Cashfree implements ProviderAdapter
{
    public static function countries(): array { return ['IN']; }
    public static function domains(): array { return ['cashfree.com']; }
    public static function keyNames(): array { return ['client_id', 'client_secret']; }
    public static function methods(): array { return ['penny_drop']; }

    private static function headers(array $k): array { return ["x-client-id: {$k['client_id']}", "x-client-secret: {$k['client_secret']}", 'Content-Type: application/json', 'Accept: application/json']; }

    public static function send(array $keys, string $requestNo, string $number, string $code): array
    {
        return ['POST', '/bank-account/async', self::headers($keys), json_encode(['bank_account' => $number, 'ifsc' => $code, 'user_id' => $requestNo])];
    }

    public static function ask(array $keys, string $requestNo): array { return ['GET', '/bank-account?user_id=' . rawurlencode($requestNo), self::headers($keys), null]; }

    public static function read(int $http, string $body): array
    {
        $d = json_decode($body, true);
        if (!is_array($d)) return ['state' => 'unknown'];
        $error = is_string($d['code'] ?? null) ? strtolower($d['code']) : 'http_' . $http;
        if ($http === 200) {
            $status = $d['account_status'] ?? null; $code = is_string($d['account_status_code'] ?? null) ? $d['account_status_code'] : null;
            if (in_array($status, ['RECEIVED', 'IN_PROCESS', 'PROCESSING', 'APPROVAL_PENDING', 'PARTIALLY_APPROVED'], true)) return ['state' => 'pending'];
            if (!is_string($status) || $code === null) return ['state' => 'unknown'];
            // Only these two say something about the account. A blocked, NRE or NEFT-only account also gives INVALID, and that does not show that it does not exist.
            $account = match ("$status $code") { 'VALID ACCOUNT_IS_VALID' => 'exists', 'INVALID INVALID_ACCOUNT_FAIL' => 'not_found', default => 'unavailable' };
            return ['state' => 'result', 'account' => $account, 'name' => is_string($d['name_at_bank'] ?? null) ? clip($d['name_at_bank'], 200) : null,
                'facts' => ['account_status' => clip($code, 80)] + (is_scalar($d['reference_id'] ?? null) ? ['provider_ref' => clip((string)$d['reference_id'], 100)] : [])];
        }
        return match (true) {
            $http === 400 && $error === 'user_id_already_exists' => ['state' => 'known'],
            $http === 404 && $error === 'user_id_not_found' => ['state' => 'not_found'],
            $http === 429 => ['state' => 'later'],
            in_array($http, [400, 401, 403, 422], true) => ['state' => 'refused', 'error' => $error],
            default => ['state' => 'unknown'],
        };
    }

    /**
     * Two of Cashfree's pages differ about the signature. This is the one with the time stamp in the header, over the unchanged body.
     * If Cashfree uses the other one, webhooks are refused and results still come, because the worker asks for them.
     */
    public static function webhook(array $headers, string $body, array $keys): ?string
    {
        $sign = base64_encode(hash_hmac('sha256', ($headers['x-webhook-timestamp'] ?? '') . $body, $keys['client_secret'], true));
        if (($headers['x-webhook-timestamp'] ?? '') === '' || !hash_equals($sign, (string)($headers['x-webhook-signature'] ?? ''))) return null;
        $no = json_decode($body, true)['data']['user_id'] ?? null;
        return is_string($no) ? $no : null;
    }
}
