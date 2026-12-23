<?php
declare(strict_types=1);

/** Encrypted document store (AES-256-GCM). Files live outside the web root. */
final class Vault
{
    public static function key(string $purpose): string
    {
        $k = base64_decode((string)config('app_key'), true);
        if (!$k || strlen($k) !== 32) throw new RuntimeException('app_key in config.php must be 32 random bytes in base64.');
        return hash_hkdf('sha256', $k, 32, $purpose);
    }

    public static function put(string $bytes, string $context): string
    {
        $name = bin2hex(random_bytes(20)) . '.bin';
        if (file_put_contents(self::path($name), self::encrypt($bytes, 'documents', $context)) === false) throw new RuntimeException('Could not store the document. Check that the storage folder is writable.');
        return $name;
    }

    public static function get(string $name, string $context): string
    {
        return self::decrypt(file_get_contents(self::path($name)), 'documents', $context);
    }

    public static function encrypt(string $bytes, string $purpose, string $context): string
    {
        $iv = random_bytes(12);
        $ct = openssl_encrypt($bytes, 'aes-256-gcm', self::key($purpose), OPENSSL_RAW_DATA, $iv, $tag, $context);
        if ($ct === false) throw new RuntimeException('Encryption failed.');
        return $iv . $tag . $ct;
    }

    public static function decrypt(string $raw, string $purpose, string $context): string
    {
        $pt = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key($purpose), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $context);
        if ($pt === false) throw new RuntimeException('Stored data failed its integrity check.');
        return $pt;
    }

    public static function delete(string $name): void { if (is_file(self::path($name))) unlink(self::path($name)); }
    private static function path(string $name): string { return rtrim(config('storage_dir'), '/\\') . '/' . basename($name); }
}
