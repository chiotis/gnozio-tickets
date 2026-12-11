<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

/**
 * Applies numbered migrations from system/Migrations in order, each in its own transaction.
 *
 * - NNNN_description.sql: everything above an optional "-- down" line is run.
 * - NNNN_description.php: returns a callable(PDO): void, for data transformations. To make it
 *   undoable, return an invokable object with a down(PDO) method (old updaters, which run new
 *   migrations with their own Migrator, only call it). down() runs after an older program has
 *   been restored (Updater::restore), so it may only use classes every version has (PDO,
 *   App\Core\Crypto).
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

    /**
     * The "-- down" SQL of each given migration, newest first, read now (before the files may be
     * swapped away). Throws when one has no down section, e.g. a PHP data migration.
     * @param list<string> $files
     * @return array<string,string|callable> filename => down SQL (or callable of a PHP migration)
     */
    public function downScripts(array $files): array
    {
        rsort($files, SORT_STRING);
        $out = [];
        foreach ($files as $file) {
            $path = $this->dir . '/' . $file;
            if (str_ends_with($file, '.php') && is_file($path)) {
                $fn = require $path;
                if (!is_object($fn) || !method_exists($fn, 'down')) {
                    throw new RuntimeException("Migration {$file} cannot be undone");
                }
                $out[$file] = [$fn, 'down'];
                continue;
            }
            $parts = str_ends_with($file, '.sql') && is_file($path)
                ? preg_split('/^--\s*down\b.*$/mi', (string) file_get_contents($path), 2) : [];
            if (count($parts) < 2 || trim($parts[1]) === '') {
                throw new RuntimeException("Migration {$file} cannot be undone");
            }
            $out[$file] = $parts[1];
        }
        return $out;
    }

    /**
     * Undo migrations with their down SQL (from downScripts()), all in one transaction.
     * @param array<string,string|callable> $scripts
     */
    public function revert(array $scripts): void
    {
        $this->ensureTable();
        $this->pdo->beginTransaction();
        try {
            foreach ($scripts as $file => $sql) {
                is_callable($sql) ? $sql($this->pdo) : $this->pdo->exec($sql);
                $this->pdo->prepare('DELETE FROM migrations WHERE filename = ?')->execute([$file]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw new RuntimeException('Undoing migrations failed: ' . $e->getMessage(), 0, $e);
        }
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
