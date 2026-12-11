<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

/**
 * Applies numbered migrations from system/Migrations in order, each in its own transaction.
 *
 * - NNNN_description.sql: everything above an optional "-- down" line is run.
 * - NNNN_description.php: returns a callable(PDO): void, for data transformations.
 */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $dir)
    {
    }

    /** @return list<string> filenames found on disk, sorted, validated */
    public function available(): array
    {
        $files = [];
        foreach (scandir($this->dir) ?: [] as $file) {
            if (preg_match('/^(\d{4})_[a-z0-9_]+\.(sql|php)$/', $file, $m)) {
                if (isset($files[$m[1]])) {
                    throw new RuntimeException("Duplicate migration number {$m[1]}: {$files[$m[1]]} and {$file}");
                }
                $files[$m[1]] = $file;
            }
        }
        ksort($files, SORT_STRING);
        return array_values($files);
    }

    /** @return list<string> */
    public function applied(): array
    {
        $this->ensureTable();
        return $this->pdo->query('SELECT filename FROM migrations ORDER BY filename')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return list<string> */
    public function pending(): array
    {
        return array_values(array_diff($this->available(), $this->applied()));
    }

    /** Apply all pending migrations. @return list<string> the files applied */
    public function migrate(): array
    {
        $done = [];
        foreach ($this->pending() as $file) {
            $this->pdo->beginTransaction();
            try {
                $this->apply($file);
                $stmt = $this->pdo->prepare('INSERT INTO migrations (filename, applied_at) VALUES (?, ?)');
                $stmt->execute([$file, gmdate('Y-m-d\TH:i:s\Z')]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw new RuntimeException("Migration {$file} failed: " . $e->getMessage(), 0, $e);
            }
            $done[] = $file;
        }
        return $done;
    }

    private function apply(string $file): void
    {
        $path = $this->dir . '/' . $file;
        if (str_ends_with($file, '.php')) {
            $fn = require $path;
            if (!is_callable($fn)) {
                throw new RuntimeException('PHP migration must return a callable');
            }
            $fn($this->pdo);
            return;
        }
        $sql = (string) file_get_contents($path);
        $parts = preg_split('/^--\s*down\b.*$/mi', $sql, 2);
        $this->pdo->exec($parts[0]);
    }

    private function ensureTable(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            filename TEXT NOT NULL UNIQUE,
            applied_at TEXT NOT NULL
        )');
    }
}
