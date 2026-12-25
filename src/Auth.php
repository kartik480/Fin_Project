<?php
declare(strict_types=1);

final class Auth
{
    public const ROLES = [
        'admin'    => 'Admin: users, API keys, audit log',
        'officer'  => 'Officer: creates verifications',
        'reviewer' => 'Reviewer: decides flagged cases',
        'auditor'  => 'Auditor: reads everything, changes nothing',
    ];
    private const CAN = [
        'create'  => ['admin', 'officer'],
        'review'  => ['admin', 'reviewer'],
        'manage'  => ['admin'],
        'audit'   => ['admin', 'auditor'],
    ];
    private static ?array $user = null;

    public static function user(): ?array
    {
        if (self::$user) return self::$user;
        $id = $_SESSION['uid'] ?? null;
        if (!$id) return null;
        // Signed out after 30 minutes without use, or 10 hours in all.
        if (time() - ($_SESSION['seen'] ?? 0) > 1800 || time() - ($_SESSION['began'] ?? 0) > 36000) { self::logout(); return null; }
        $_SESSION['seen'] = time();
        $u = Db::one('SELECT u.*, t.name AS tenant_name FROM users u JOIN tenants t ON t.id=u.tenant_id WHERE u.id=? AND u.is_active=1 AND t.is_active=1', [$id]);
        // A password or two-step change signs out every other session.
        if (!$u || !hash_equals($_SESSION['pw'] ?? '', self::stamp($u))) { self::logout(); return null; }
        return self::$user = $u;
    }

    private static function stamp(array $u): string { return hash('sha256', $u['password_hash'] . '|' . $u['totp_secret']); }

    /** "operate" is for YEEDI's own administrators: countries, providers and prices, never a customer's records. */
    public static function can(string $what): bool
    {
        if ($what === 'operate') return self::can('manage') && (int)Db::one('SELECT is_operator FROM tenants WHERE id=?', [self::user()['tenant_id']])['is_operator'] === 1;
        return in_array(self::user()['role'] ?? '', self::CAN[$what], true);
    }

    /** $setup is true only on the pages that set up two-step sign-in. */
    public static function need(?string $what = null, bool $setup = false): array
    {
        $u = self::user() ?? redirect('/login');
        if (!$setup && $u['totp_secret'] === null) redirect('/app/two-step');
        if ($what && !self::can($what)) fail(403, 'You do not have access', 'Your role does not allow this. Ask your administrator if you need it.');
        return $u;
    }

    /** Returns an error message, or null on success. With two-step on, success only leads to the code page. */
    public static function login(string $email, string $password): ?string
    {
        $email = strtolower($email);
        $since = gmdate('Y-m-d H:i:s', time() - 900);
        $byUser = Db::one('SELECT COUNT(*) c FROM login_attempts WHERE created_at>? AND ip=? AND email=?', [$since, ip(), $email])['c'];
        $byIp = Db::one('SELECT COUNT(*) c FROM login_attempts WHERE created_at>? AND ip=?', [$since, ip()])['c'];
        $everywhere = Db::one('SELECT COUNT(*) c FROM login_attempts WHERE created_at>? AND email=?', [$since, $email])['c']; // guesses spread over many addresses
        if ($byUser >= 5 || $byIp >= 30 || $everywhere >= 20) return 'Too many failed attempts. Wait 15 minutes and try again.';

        $u = Db::one('SELECT u.* FROM users u JOIN tenants t ON t.id=u.tenant_id WHERE u.email=? AND u.is_active=1 AND t.is_active=1', [$email]);
        // Always run one hash check so timing does not reveal which emails exist.
        $ok = password_verify($password, $u['password_hash'] ?? '$2y$10$kFolEIcZ8jEk0ZwWORQS0.ZlQMpbWqglO7kxGrP19.s3jskmWrTRW');
        if (!$u || !$ok) {
            Db::insert('login_attempts', ['email' => $email, 'ip' => ip(), 'created_at' => now()]);
            if ($u) audit((int)$u['tenant_id'], $email, 'login_failed');
            return 'Email or password is not correct.';
        }
        Db::q('DELETE FROM login_attempts WHERE email=? AND ip=?', [$email, ip()]);
        if ($u['totp_secret'] !== null) {
            session_regenerate_id(true);
            $_SESSION = ['pending' => ['uid' => $u['id'], 'at' => time(), 'pw' => self::stamp($u)]];
            self::$user = null;
            return null;
        }
        self::start($u);
        audit((int)$u['tenant_id'], $email, 'login');
        return null;
    }

    /** The user whose password was right but who still owes a code. */
    public static function pending(): ?array
    {
        $p = $_SESSION['pending'] ?? null;
        if (!$p || time() - $p['at'] > 600) return null;
        $u = Db::one('SELECT u.* FROM users u JOIN tenants t ON t.id=u.tenant_id WHERE u.id=? AND u.is_active=1 AND t.is_active=1', [$p['uid']]);
        return $u && hash_equals($p['pw'], self::stamp($u)) ? $u : null;
    }

    /** Uses up an app code or a recovery code. Returns an error message, or null on success. */
    public static function secondFactor(array $u, string $code): ?string
    {
        $key = "two-step:{$u['id']}"; // counted across all addresses, since the password is already known
        $since = gmdate('Y-m-d H:i:s', time() - 900);
        if (Db::one('SELECT COUNT(*) c FROM login_attempts WHERE created_at>? AND email=?', [$since, $key])['c'] >= 5) return 'Too many wrong codes. Wait 15 minutes and try again.';

        $code = strtolower(preg_replace('/[\s-]/', '', $code)); $ok = false;
        if (preg_match('/^\d{6}$/', $code)) {
            $step = Totp::match(Vault::decrypt(base64_decode($u['totp_secret']), 'totp', "user:{$u['id']}"), $code);
            // The condition makes each code work once, even for two requests at the same moment.
            $ok = $step !== null && Db::q('UPDATE users SET totp_last_step=? WHERE id=? AND totp_last_step<?', [$step, $u['id'], $step])->rowCount() === 1;
        } elseif ($ok = Db::q('DELETE FROM recovery_codes WHERE user_id=? AND code_hash=?', [$u['id'], self::recoveryHash($code)])->rowCount() === 1) {
            audit((int)$u['tenant_id'], $u['email'], 'recovery_code_used');
        }
        if (!$ok) {
            Db::insert('login_attempts', ['email' => $key, 'ip' => ip(), 'created_at' => now()]);
            audit((int)$u['tenant_id'], $u['email'], 'two_step_failed');
            return 'That code is not correct, or it was already used.';
        }
        Db::q('DELETE FROM login_attempts WHERE email=?', [$key]);
        return null;
    }

    private static function recoveryHash(string $code): string { return hash_hmac('sha256', $code, Vault::key('recovery')); }

    /** Turns two-step on. Returns the recovery codes, or null when the app code is wrong. */
    public static function enableTwoStep(array $u, string $secret, string $code): ?array
    {
        $step = Totp::match($secret, preg_replace('/\s/', '', $code));
        if ($step === null) return null;
        $codes = [];
        $db = Db::pdo();
        $db->beginTransaction();
        try {
            Db::lockTenant((int)$u['tenant_id']);
            Db::q('UPDATE users SET totp_secret=?, totp_last_step=? WHERE id=?', [base64_encode(Vault::encrypt($secret, 'totp', "user:{$u['id']}")), $step, $u['id']]);
            Db::q('DELETE FROM recovery_codes WHERE user_id=?', [$u['id']]);
            for ($i = 0; $i < 10; $i++) {
                $c = bin2hex(random_bytes(5));
                Db::insert('recovery_codes', ['user_id' => $u['id'], 'code_hash' => self::recoveryHash($c)]);
                $codes[] = substr($c, 0, 5) . '-' . substr($c, 5);
            }
            audit((int)$u['tenant_id'], $u['email'], 'two_step_on');
            $db->commit();
        } catch (Throwable $t) { $db->rollBack(); throw $t; }
        return $codes;
    }

    public static function disableTwoStep(array $u, string $actor): void
    {
        $db = Db::pdo();
        $db->beginTransaction();
        try {
            Db::lockTenant((int)$u['tenant_id']);
            Db::q('UPDATE users SET totp_secret=NULL, totp_last_step=NULL WHERE id=?', [$u['id']]);
            Db::q('DELETE FROM recovery_codes WHERE user_id=?', [$u['id']]);
            Db::q('DELETE FROM login_attempts WHERE email=?', ["two-step:{$u['id']}"]);
            audit((int)$u['tenant_id'], $actor, 'two_step_off', $u['email']);
            $db->commit();
        } catch (Throwable $t) { $db->rollBack(); throw $t; }
    }

    public static function start(array $u): void
    {
        session_regenerate_id(true);
        $_SESSION = ['uid' => $u['id'], 'began' => time(), 'seen' => time(), 'pw' => self::stamp($u)];
        self::$user = null;
    }

    public static function logout(): void { $_SESSION = []; session_regenerate_id(true); self::$user = null; }

    public static function passwordProblem(string $p): ?string
    {
        if (mb_strlen($p) < 12) return 'Use at least 12 characters for the password.';
        if (strlen($p) > 72) return 'Use 72 characters or fewer for the password.';
        return null;
    }

    /** Authenticates an API call. Returns the api_keys row. */
    public static function apiKey(): array
    {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        $k = preg_match('/^Bearer (ft_[a-f0-9]{48})$/', $h, $m)
            ? Db::one('SELECT k.* FROM api_keys k JOIN tenants t ON t.id=k.tenant_id WHERE k.key_hash=? AND k.is_active=1 AND t.is_active=1', [hash('sha256', $m[1])]) : null;
        if (!$k) json_out(401, ['error' => 'invalid_api_key', 'message' => 'Send a valid key as: Authorization: Bearer ft_...']);
        $n = Db::one('SELECT COUNT(*) c FROM api_requests WHERE api_key_id=? AND created_at>?', [$k['id'], gmdate('Y-m-d H:i:s', time() - 60)])['c'];
        if ($n >= 60) { header('Retry-After: 60'); json_out(429, ['error' => 'rate_limited', 'message' => 'Limit is 60 requests a minute.']); }
        Db::insert('api_requests', ['api_key_id' => $k['id'], 'created_at' => now()]);
        Db::q('UPDATE api_keys SET last_used_at=? WHERE id=?', [now(), $k['id']]);
        return $k;
    }
}
