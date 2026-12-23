<?php
declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (!self::$pdo) {
            $c = config('db');
            self::$pdo = new PDO($c['dsn'], $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            if (self::isMysql()) self::$pdo->exec("SET time_zone='+00:00', sql_mode='STRICT_ALL_TABLES'");
            else self::$pdo->exec('PRAGMA foreign_keys=ON');
        }
        return self::$pdo;
    }

    public static function isMysql(): bool { return self::$pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; }

    public static function q(string $sql, array $p = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        return $st;
    }

    public static function one(string $sql, array $p = []): ?array { return self::q($sql, $p)->fetchAll()[0] ?? null; }
    public static function all(string $sql, array $p = []): array { return self::q($sql, $p)->fetchAll(); }

    public static function insert(string $table, array $row): int
    {
        $cols = implode(',', array_keys($row));
        $marks = implode(',', array_fill(0, count($row), '?'));
        self::q("INSERT INTO $table ($cols) VALUES ($marks)", array_values($row));
        return (int)self::pdo()->lastInsertId();
    }

    /** Serialises audit writes for one tenant. Call it first in every transaction that ends with an audit entry: later, two of them can block each other or read an old last entry. */
    public static function lockTenant(int $id): void
    {
        self::q('SELECT id FROM tenants WHERE id=?' . (self::isMysql() ? ' FOR UPDATE' : ''), [$id])->fetchAll();
    }

    /** Runs schema.sql. SQLite is used only by the automated tests. */
    public static function createSchema(): void
    {
        $sql = preg_replace('/^--.*$/m', '', file_get_contents(APP_ROOT . '/database/schema.sql'));
        self::pdo();
        if (!self::isMysql()) {
            $sql = str_replace('BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
            $sql = str_replace(' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', '', $sql);
        }
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) self::pdo()->exec($stmt);
    }
}
