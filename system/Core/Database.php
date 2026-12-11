<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/** One shared PDO connection to the SQLite database. */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connect(string $path): PDO
    {
        $dir = dirname($path);
        if ($path !== ':memory:' && !is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        if ($path !== ':memory:') {
            $pdo->exec('PRAGMA journal_mode = WAL');
        }
        return $pdo;
    }

    public static function set(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function isConnected(): bool
    {
        return self::$pdo !== null;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect(self::defaultPath());
        }
        return self::$pdo;
    }

    public static function defaultPath(): string
    {
        return STORAGE_PATH . '/' . ltrim((string) Config::get('db.path', 'db/app.sqlite'), '/');
    }

    /** Run a prepared statement and return it. */
    public static function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /**
     * Run $fn inside BEGIN IMMEDIATE, so only one writer decides at a time (quota, payments).
     * Keep network calls outside. Returns what $fn returns; rolls back on any exception.
     */
    public static function immediate(callable $fn): mixed
    {
        $pdo = self::pdo();
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $fn();
            $pdo->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }
}
