<?php
declare(strict_types=1);

/** Authenticator app codes (RFC 6238): SHA-1, 6 digits, 30 seconds. */
final class Totp
{
    public static function code(string $secret, int $step): string
    {
        $h = hash_hmac('sha1', pack('J', $step), $secret, true);
        $n = unpack('N', $h, ord($h[19]) & 15)[1] & 0x7fffffff;
        return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Returns the time step the code belongs to, or null. One step either side allows for clock drift. */
    public static function match(string $secret, string $code, ?int $now = null): ?int
    {
        $step = intdiv($now ?? time(), 30);
        foreach ([$step, $step - 1, $step + 1] as $s) if (hash_equals(self::code($secret, $s), $code)) return $s;
        return null;
    }

    /** The secret as people type it into an app. */
    public static function base32(string $raw): string
    {
        $bits = '';
        foreach (str_split($raw) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        return implode('', array_map(fn($b) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[bindec(str_pad($b, 5, '0'))], str_split($bits, 5)));
    }
}
