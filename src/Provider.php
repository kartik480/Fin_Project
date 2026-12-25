<?php
declare(strict_types=1);

/** What each provider's adapter offers. An adapter only builds requests and reads answers; Provider does the calling. */
interface ProviderAdapter
{
    /** The names of its keys. */
    public static function keyNames(): array;
    /** Methods of AccountCheck::METHODS that it can do. */
    public static function methods(): array;
    /** Both return [HTTP method, address after the base, headers, body]. */
    public static function send(array $keys, string $requestNo, string $number, string $code): array;
    public static function ask(array $keys, string $requestNo): array;
    /**
     * ['state' => one of:]
     *   result    with 'account' for AccountCheck::answer, 'name' and 'facts'
     *   pending   accepted, no result yet          known     this request number was sent before
     *   not_found it never got this request        later     too many calls, nothing was done
     *   refused   with 'error', nothing was done   unknown   nobody can say what happened
     */
    public static function read(int $http, string $body): array;
    /** The request number in a webhook with a right signature, or null. */
    public static function webhook(array $headers, string $body, array $keys): ?string;
}

/** Calls to providers. Only bin/account-worker.php calls out; the website puts a check in the queue and has no network. */
final class Provider
{
    public const ADAPTERS = ['cashfree' => Cashfree::class];
    private const GIVE_UP = 86400; // seconds without a result

    /** '' (no calls), 'test' (this PC only), 'sandbox' or 'production', from config.php. */
    public static function mode(): string
    {
        $m = (string)config('provider_mode');
        return in_array($m, ['', 'test', 'sandbox', 'production'], true) ? $m : throw new RuntimeException('provider_mode in config.php must be test, sandbox, production or empty.');
    }
    private static function environment(): string { return self::mode() === 'production' ? 'production' : 'sandbox'; }

    /** Production also needs a recorded contract and the approval of a second person. */
    private static function ready(array $p): bool
    {
        if (!isset(self::ADAPTERS[$p['code']]) || self::mode() === '') return false;
        if (self::mode() !== 'production') return in_array($p['status'], ['sandbox', 'production'], true);
        return $p['status'] === 'production' && trim((string)$p['contract_note']) !== '' && $p['production_asked_by'] !== null && $p['production_approved_by'] !== null && $p['production_asked_by'] != $p['production_approved_by'];
    }

    /** The provider for a method in a country, with its price. There is no automatic second provider. */
    public static function choose(string $country, string $method): array
    {
        foreach (Db::all('SELECT p.*, m.cost, m.currency FROM provider_methods m JOIN providers p ON p.id=m.provider_id WHERE m.country_code=? AND m.method=? AND m.is_active=1 ORDER BY m.id', [$country, $method]) as $p)
            if (self::ready($p) && in_array($method, self::ADAPTERS[$p['code']]::methods(), true)) return $p;
        throw new StatementError('No provider is connected for this method. The check stays as it is.');
    }

    /** Keys are written once and never shown again. A new version replaces the old, whose keys are removed. */
    public static function saveKeys(array $user, string $code, string $environment, array $keys): void
    {
        if ($user['role'] !== 'admin' || !Db::one('SELECT id FROM tenants WHERE id=? AND is_operator=1', [$user['tenant_id']])) throw new StatementError('Only an administrator of YEEDI’s own organisation can do this.');
        $p = Db::one('SELECT id FROM providers WHERE code=?', [$code]);
        if (!$p || !isset(self::ADAPTERS[$code]) || !in_array($environment, ['sandbox', 'production'], true)) throw new StatementError('Choose a provider and an environment.');
        $names = self::ADAPTERS[$code]::keyNames(); $save = [];
        foreach ($names as $n) if (!is_string($keys[$n] ?? null) || !preg_match('/^[\x21-\x7E]{12,500}\z/', $keys[$n])) throw new StatementError('Enter ' . str_replace('_', ' ', $n) . ': 12 to 500 characters without spaces.'); else $save[$n] = $keys[$n];
        $db = Db::pdo(); $db->beginTransaction();
        try {
            Db::lockTenant((int)$user['tenant_id']);
            $v = (int)Db::one('SELECT COALESCE(MAX(version_no),0)+1 n FROM provider_credentials WHERE provider_id=? AND environment=?', [$p['id'], $environment])['n'];
            Db::q("UPDATE provider_credentials SET is_active=0, secrets_enc='' WHERE provider_id=? AND environment=?", [$p['id'], $environment]);
            Db::insert('provider_credentials', ['provider_id' => $p['id'], 'environment' => $environment, 'version_no' => $v, 'secrets_enc' => base64_encode(Vault::encrypt(json_encode($save), 'provider-keys', "{$p['id']}:$environment:$v")), 'last4' => substr($save[end($names)], -4), 'created_by' => $user['id'], 'created_at' => now()]);
            audit((int)$user['tenant_id'], $user['email'], 'provider_keys_saved', "$code $environment", "version=$v");
            $db->commit();
        } catch (Throwable $t) { $db->rollBack(); throw $t; }
    }

    private static function keys(int $provider): ?array
    {
        $k = Db::one('SELECT * FROM provider_credentials WHERE provider_id=? AND environment=? AND is_active=1 ORDER BY version_no DESC LIMIT 1', [$provider, self::environment()]);
        return $k ? json_decode(Vault::decrypt(base64_decode($k['secrets_enc']), 'provider-keys', "$provider:{$k['environment']}:{$k['version_no']}"), true) : null;
    }

    /** Only https and only the address saved for this provider. Test mode reaches this PC and nothing else. */
    private static function base(array $p): string
    {
        $u = rtrim((string)$p[self::environment() . '_url'], '/'); $test = self::mode() === 'test';
        if (!preg_match($test ? '~^http://127\.0\.0\.1:\d+(/[\w./-]*)?\z~' : '~^https://[a-z0-9-]+(\.[a-z0-9-]+)+(/[\w./-]*)?\z~i', $u)) throw new RuntimeException("The address of {$p['code']} is not allowed in this mode.");
        return $u;
    }

    /** The provider call that goes with AccountCheck::start. The number is ours, so a repeat is noticed on both sides. */
    public static function newCall(array $p): array
    {
        return ['provider_id' => $p['id'], 'environment' => self::environment(), 'request_no' => 'ft_' . bin2hex(random_bytes(16)), 'status' => 'waiting', 'cost' => $p['cost'], 'currency' => $p['currency'], 'created_at' => now(), 'next_at' => now()];
    }

    /** Saves a webhook as it came. The website cannot check the signature, because it never holds provider keys; the worker does. Returns an HTTP status. */
    public static function takeWebhook(string $code, array $headers, string $body): int
    {
        $p = isset(self::ADAPTERS[$code]) && self::mode() !== '' ? Db::one("SELECT id FROM providers WHERE code=? AND status IN ('sandbox','production')", [$code]) : null;
        if (!$p) return 404;
        if ($body === '' || strlen($body) > 65536) return 413;
        // shortcut: one limit for each provider, a flood of false ones delays webhooks but not results, because the worker also asks by itself
        if (Db::one('SELECT COUNT(provider_id) c FROM provider_webhooks WHERE provider_id=? AND handled_at IS NULL', [$p['id']])['c'] >= 500) return 503;
        $json = json_encode(['headers' => array_map(fn($h) => substr($h, 0, 500), $headers), 'body' => base64_encode($body)], JSON_INVALID_UTF8_SUBSTITUTE); $hash = hash('sha256', $json);
        try { Db::insert('provider_webhooks', ['provider_id' => $p['id'], 'event_hash' => $hash, 'body_enc' => base64_encode(Vault::encrypt($json, 'provider-webhooks', $hash)), 'received_at' => now()]); }
        catch (PDOException $x) { if (!str_starts_with((string)$x->getCode(), '23')) throw $x; } // the same one again
        return 200;
    }

    /** One round of the worker. Returns counts, never contents. */
    public static function pass(): array
    {
        $n = ['webhooks' => 0, 'refused_webhooks' => 0, 'sent' => 0, 'asked' => 0, 'errors' => 0];
        if (self::mode() === '') return $n;
        foreach (Db::all('SELECT w.*, p.code FROM provider_webhooks w JOIN providers p ON p.id=w.provider_id WHERE w.handled_at IS NULL ORDER BY w.id LIMIT 200') as $w) $n[self::webhook($w) ? 'webhooks' : 'refused_webhooks']++;
        foreach (Db::all("SELECT * FROM provider_calls WHERE status IN ('waiting','sent','unknown') AND environment=? AND next_at<=? ORDER BY next_at, id LIMIT 100", [self::environment(), now()]) as $call) {
            try {
                $p = Db::one('SELECT * FROM providers WHERE id=?', [$call['provider_id']]);
                if ($call['created_at'] < self::in(-self::GIVE_UP)) { self::settle($call, $p, 'unavailable', null, [], 'no_answer'); continue; }
                if (!self::ready($p) || !$keys = self::keys((int)$p['id'])) continue; // paused, or no keys: it waits
                if ($call['status'] === 'waiting') $n['sent'] += (int)self::send($call, $p, $keys); else $n['asked'] += (int)self::ask($call, $p, $keys);
            } catch (Throwable $t) { $n['errors']++; error_log('[fintrust] provider call ' . $call['id'] . ': ' . get_class($t) . ' at ' . basename($t->getFile()) . ':' . $t->getLine()); }
        }
        return $n;
    }

    private static function in(int $seconds): string { return gmdate('Y-m-d H:i:s', time() + $seconds); }

    /** A webhook only means "ask now". Its contents are never used as a result. */
    private static function webhook(array $w): bool
    {
        $call = null;
        try {
            $x = json_decode(Vault::decrypt(base64_decode($w['body_enc']), 'provider-webhooks', $w['event_hash']), true); $keys = self::keys((int)$w['provider_id']);
            $no = $keys ? self::ADAPTERS[$w['code']]::webhook($x['headers'], base64_decode($x['body']), $keys) : null;
            if ($no !== null) $call = Db::one('SELECT id, tenant_id, check_id FROM provider_calls WHERE provider_id=? AND request_no=?', [$w['provider_id'], $no]);
        } catch (RuntimeException) {}
        if ($call) Db::q("UPDATE provider_calls SET next_at=? WHERE id=? AND status IN ('sent','unknown')", [now(), $call['id']]);
        Db::q('UPDATE provider_webhooks SET handled_at=?, body_enc=NULL, tenant_id=?, check_id=? WHERE id=?', [now(), $call['tenant_id'] ?? null, $call['check_id'] ?? null, $w['id']]);
        return $call !== null;
    }

    private static function send(array $call, array $p, array $keys): bool
    {
        if (Db::one('SELECT COUNT(*) c FROM provider_calls WHERE provider_id=? AND sent_at>?', [$p['id'], self::in(-60)])['c'] >= $p['calls_per_minute']) return false;
        $base = self::base($p);
        // Marked as sent before it is sent: after a crash the worker asks and does not send again.
        if (Db::q("UPDATE provider_calls SET status='sent', sent_at=?, next_at=?, tries=tries+1 WHERE id=? AND status='waiting'", [now(), self::in($p['timeout_seconds'] + 60), $call['id']])->rowCount() !== 1) return false;
        $call['tries']++; $c = Db::one('SELECT * FROM account_checks WHERE tenant_id=? AND id=?', [$call['tenant_id'], $call['check_id']]);
        if ($c['status'] !== 'PROCESSING' || $c['number_enc'] === null) { self::close($call, 'failed', null, 'cancelled'); return false; } // consent was withdrawn while it waited
        [$status, $body, $error] = self::http($base, self::ADAPTERS[$p['code']]::send($keys, $call['request_no'], AccountCheck::number($c), (string)$c['identifier']), (int)$p['timeout_seconds']);
        if ($error === 'not_connected') { self::again($call, $p, $error); return true; }
        $r = $error ? ['state' => 'unknown'] : self::ADAPTERS[$p['code']]::read($status, $body);
        match ($r['state']) {
            'result' => self::settle($call, $p, $r['account'], $r['name'], $r['facts'], null, $status, $body),
            'pending', 'known' => Db::q('UPDATE provider_calls SET next_at=?, http_status=? WHERE id=?', [self::in(10), $status, $call['id']]),
            'later' => Db::q("UPDATE provider_calls SET status='waiting', tries=tries-1, next_at=?, http_status=? WHERE id=?", [self::in(60), $status, $call['id']]),
            'refused' => self::settle($call, $p, 'unavailable', null, [], $r['error'], $status),
            default => Db::q("UPDATE provider_calls SET status='unknown', next_at=?, http_status=? WHERE id=?", [self::in(10), $status ?: null, $call['id']]),
        };
        return true;
    }

    private static function ask(array $call, array $p, array $keys): bool
    {
        $base = self::base($p); $age = max(0, time() - strtotime("{$call['sent_at']} UTC")); // asks less and less often
        if (Db::q("UPDATE provider_calls SET next_at=? WHERE id=? AND next_at=? AND status IN ('sent','unknown')", [self::in(max(10, min(3600, intdiv($age, 4)))), $call['id'], $call['next_at']])->rowCount() !== 1) return false;
        [$status, $body, $error] = self::http($base, self::ADAPTERS[$p['code']]::ask($keys, $call['request_no']), (int)$p['timeout_seconds']);
        $r = $error ? ['state' => 'unknown'] : self::ADAPTERS[$p['code']]::read($status, $body);
        if ($r['state'] === 'result') self::settle($call, $p, $r['account'], $r['name'], $r['facts'], null, $status, $body);
        elseif ($r['state'] === 'not_found') self::again($call, $p, 'never_arrived'); // the same request number, so it cannot be paid twice
        return true;
    }

    /** Sends later, as often as this provider allows. Only for a request that surely was not carried out. */
    private static function again(array $call, array $p, string $error): void
    {
        if ($call['tries'] > $p['max_retries']) self::settle($call, $p, 'unavailable', null, [], $error);
        else Db::q("UPDATE provider_calls SET status='waiting', next_at=?, error_code=? WHERE id=?", [self::in(min(3600, 15 * 2 ** (int)$call['tries'])), $error, $call['id']]);
    }

    /** First the check, then the call: after a crash in between the worker asks again, and the check takes only one answer. */
    private static function settle(array $call, array $p, string $account, ?string $name, array $facts, ?string $error, ?int $http = null, ?string $body = null): void
    {
        $ref = Db::one('SELECT reference FROM account_checks WHERE tenant_id=? AND id=?', [$call['tenant_id'], $call['check_id']])['reference'];
        try { AccountCheck::answer(['tenant_id' => $call['tenant_id'], 'actor' => "provider:{$p['code']}"], $ref, $account, $name, null, ['provider_id' => $p['id']] + $facts); }
        catch (StatementError) { $error = 'not_used'; $body = null; } // consent was withdrawn, or it has its answer already
        self::close($call, $error === null ? 'answered' : 'failed', $http, $error, $body);
    }

    private static function close(array $call, string $status, ?int $http, ?string $error, ?string $body = null): void
    {
        Db::q('UPDATE provider_calls SET status=?, http_status=?, error_code=?, answer_enc=?, answered_at=?, next_at=NULL WHERE id=?',
            [$status, $http, $error === null ? null : clip($error, 80), $body === null ? null : base64_encode(Vault::encrypt($body, 'provider-answers', $call['request_no'])), now(), $call['id']]);
    }

    /** Returns [HTTP status, body, error]. "not_connected" means that nothing was sent; "no_answer" means that nobody knows. */
    private static function http(string $base, array $request, int $timeout): array
    {
        [$method, $path, $headers, $body] = $request; $got = ''; $h = curl_init($base . $path);
        curl_setopt_array($h, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => min(10, $timeout), CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '',
            CURLOPT_PROTOCOLS => self::mode() === 'test' ? CURLPROTO_HTTP : CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => 'account-check/1',
            CURLOPT_WRITEFUNCTION => function ($h, string $part) use (&$got): int { $got .= $part; return strlen($got) > 1_000_000 ? 0 : strlen($part); },
        ] + ($body === null ? [] : [CURLOPT_POSTFIELDS => $body]));
        curl_exec($h); $error = curl_errno($h); $sent = curl_getinfo($h, CURLINFO_PRETRANSFER_TIME) > 0; $status = (int)curl_getinfo($h, CURLINFO_RESPONSE_CODE);
        return $error ? [0, '', $sent ? 'no_answer' : 'not_connected'] : [$status, $got, null];
    }
}
