<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Migrator;
use App\Services\Http\HttpClient;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Applies a release found by ReleaseChecker (docs/RELEASES_AND_UPDATES.md §4):
 * pre-flight, download + SHA-256, backup, maintenance mode, extract, swap, migrate,
 * smoke test, and automatic rollback when extract/swap/migrate/smoke fail.
 *
 * Only the paths the release zip ships (ReleaseBuilder::INCLUDE) are replaced.
 * storage/ (config, database, uploads) and content/ are never touched.
 */
final class Updater
{
    public const KEEP_BACKUPS = 5;
    public const ZIP_ROOT = 'gnozio-tickets/';

    /** @var list<array{time:string, step:string, message:string}> */
    private array $log = [];
    /** @var list<string> paths moved out of the installation into work/old */
    private array $movedOut = [];
    /** @var list<string> paths moved from the release into the installation */
    private array $movedIn = [];
    /** @var callable(string $version): void */
    private $smokeTest;

    /**
     * @param string $dbPath the SQLite file ('' when there is no database, as in some tests)
     * @param (callable(string $expectedVersion): void)|null $smokeTest throws when the new version is broken
     */
    public function __construct(
        private string $basePath,
        private string $storagePath,
        private string $dbPath,
        private string $currentVersion,
        ?callable $smokeTest = null,
    ) {
        $this->smokeTest = $smokeTest ?? [self::class, 'httpSmokeTest'];
        // Load what the rest of the run needs now, before the files under system/ are swapped.
        foreach ([Database::class, Logger::class, Migrator::class, HttpClient::class, Version::class, UpdateFailed::class, ReleaseBuilder::class] as $class) {
            class_exists($class);
        }
    }

    /** Problems that stop an update before anything changes; empty means go. @return list<string> */
    public function preflight(array $release): array
    {
        $problems = [];
        if (version_compare(PHP_VERSION, MIN_PHP, '<')) {
            $problems[] = 'PHP ' . MIN_PHP . ' or newer is required';
        }
        foreach (['zip', 'curl', 'pdo_sqlite'] as $ext) {
            if (!extension_loaded($ext)) {
                $problems[] = "The PHP extension {$ext} is missing";
            }
        }
        if (!Version::isValid((string) ($release['version'] ?? '')) || Version::compare($release['version'], $this->currentVersion) <= 0) {
            $problems[] = 'That release is not newer than ' . $this->currentVersion;
        }
        // Directories are swapped with rename(), which needs write access to their parent folders.
        foreach (['', '/public', '/storage'] as $dir) {
            $path = $dir === '/storage' ? $this->storagePath : $this->basePath . $dir;
            if (!is_dir($path) || !is_writable($path)) {
                $problems[] = 'Cannot write to ' . ($dir === '' ? 'the installation folder' : ltrim($dir, '/') . '/');
            }
        }
        foreach (ReleaseBuilder::INCLUDE as $path) {
            $full = $this->basePath . '/' . $path;
            if (file_exists($full) && !is_writable($full)) {
                $problems[] = "Cannot write to {$path}";
            }
        }
        $free = function_exists('disk_free_space') ? @disk_free_space($this->storagePath) : false;
        if ($free !== false && $free < 100 * 1024 * 1024) {
            $problems[] = 'Less than 100 MB of free disk space';
        }
        return $problems;
    }

    /**
     * Run the whole update. Returns the step log; throws UpdateFailed with the log on failure.
     * @param array{version:string, zip_url:string, sha256_url:string, sha256:string} $release from ReleaseChecker
     * @return list<array{time:string, step:string, message:string}>
     */
    public function run(array $release): array
    {
        function_exists('set_time_limit') && @set_time_limit(0);
        function_exists('ignore_user_abort') && ignore_user_abort(true);
        $this->log = [];
        $version = (string) $release['version'];

        $lock = $this->lock();
        try {
            $this->step('preflight', 'Checking PHP, permissions and disk space');
            $problems = $this->preflight($release);
            if ($problems) {
                throw new RuntimeException(implode('; ', $problems));
            }
            $work = $this->freshWorkDir();
            $zipFile = $this->download($release, $work);
            $backup = $this->backup();
        } catch (\Throwable $e) {
            $this->step('failed', $e->getMessage());
            $this->release($lock);
            $this->saveLastRun(false, $version);
            throw new UpdateFailed($e->getMessage(), $this->log, false);
        }

        $this->maintenance(true);
        $dbTouched = false;
        try {
            $staged = $this->extract($zipFile, $work, $version);
            $this->swap($staged, $work);
            $dbTouched = true;
            $this->migrate();
            $this->step('smoke', 'Checking that the new version answers');
            ($this->smokeTest)($version);
        } catch (\Throwable $e) {
            $this->step('failed', $e->getMessage());
            $this->rollback($backup, $dbTouched);
            $this->maintenance(false);
            $this->release($lock);
            $this->saveLastRun(false, $version);
            throw new UpdateFailed($e->getMessage(), $this->log, true);
        }

        $this->maintenance(false);
        $this->removeDir($work);
        $this->pruneBackups();
        $this->step('done', "Updated from {$this->currentVersion} to {$version}");
        $this->release($lock);
        $this->saveLastRun(true, $version);
        return $this->log;
    }

    // ---- backups and rollback to a chosen backup

    /**
     * The backups in storage/backups, newest first.
     * @return list<array{name:string, version:string, created_at:string, has_db:bool}>
     */
    public static function backups(string $storagePath): array
    {
        $out = [];
        foreach (glob($storagePath . '/backups/*-v*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            if (!preg_match('/^(\d{4})(\d{2})(\d{2})-(\d{2})(\d{2})(\d{2})-v(.+)$/', $name, $m) || !is_file($dir . '/files/VERSION')) {
                continue;
            }
            $out[] = [
                'name' => $name,
                'version' => trim((string) file_get_contents($dir . '/files/VERSION')),
                'created_at' => "{$m[1]}-{$m[2]}-{$m[3]}T{$m[4]}:{$m[5]}:{$m[6]}Z",
                'has_db' => is_file($dir . '/database.sqlite'),
            ];
        }
        usort($out, static fn ($a, $b) => strcmp($b['name'], $a['name']));
        return $out;
    }

    /**
     * What restoring a backup involves: the migrations its program does not know (undone when only
     * the program is restored), whether they can be undone, and what restoring the database loses.
     * @return array{backup:array, migrations:list<string>, reversible:bool, bookings_since:int, payments_since:int}|null
     */
    public function restorePlan(string $name): ?array
    {
        $backup = null;
        foreach (self::backups($this->storagePath) as $b) {
            if ($b['name'] === $name) {
                $backup = $b;
            }
        }
        if ($backup === null) {
            return null;
        }
        $plan = ['backup' => $backup, 'migrations' => [], 'reversible' => true, 'bookings_since' => 0, 'payments_since' => 0];
        if ($this->dbPath === '' || !is_file($this->dbPath)) {
            return $plan;
        }
        $known = array_map('basename', glob($this->storagePath . '/backups/' . $name . '/files/system/Migrations/*.{sql,php}', GLOB_BRACE) ?: []);
        $pdo = Database::connect($this->dbPath);
        $migrator = new Migrator($pdo, $this->basePath . '/system/Migrations');
        $plan['migrations'] = array_values(array_diff($migrator->applied(), $known));
        try {
            $migrator->downScripts($plan['migrations']);
        } catch (\Throwable) {
            $plan['reversible'] = false;
        }
        foreach (['bookings_since' => 'bookings', 'payments_since' => 'payments'] as $key => $table) {
            try {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE created_at > ?");
                $stmt->execute([$backup['created_at']]);
                $plan[$key] = (int) $stmt->fetchColumn();
            } catch (\Throwable) {
                // Table missing in a very old database.
            }
        }
        return $plan;
    }

    /**
     * Go back to a backup made before an earlier update. A fresh backup of the current state is
     * made first, so the restore itself can be undone the same way.
     *
     * $withDatabase false: only the program files come back; migrations the old program does not
     * know are undone with their "-- down" SQL, so every booking made since stays.
     * $withDatabase true: the database is replaced by the backup's copy (changes since are lost).
     * @return list<array{time:string, step:string, message:string}>
     */
    public function restore(string $name, bool $withDatabase): array
    {
        function_exists('set_time_limit') && @set_time_limit(0);
        function_exists('ignore_user_abort') && ignore_user_abort(true);
        $this->log = [];
        $lock = $this->lock();
        $plan = $this->restorePlan($name);
        $version = $plan['backup']['version'] ?? '?';
        try {
            if ($plan === null) {
                throw new RuntimeException('No such backup: ' . $name);
            }
            $this->step('preflight', "Restoring backup {$name} (version {$version})");
            if ($withDatabase && !$plan['backup']['has_db']) {
                throw new RuntimeException('This backup has no database copy');
            }
            if (!$withDatabase && !$plan['reversible']) {
                throw new RuntimeException('The database changes since this backup cannot be undone; restore the database too');
            }
            $down = !$withDatabase && $this->dbPath !== '' && is_file($this->dbPath)
                ? (new Migrator(Database::connect($this->dbPath), $this->basePath . '/system/Migrations'))->downScripts($plan['migrations'])
                : [];
            $work = $this->freshWorkDir();
            $this->step('stage', 'Copying the program files of version ' . $version);
            $this->copy($this->storagePath . '/backups/' . $name . '/files', $work . '/new');
            $safety = $this->backup();
        } catch (\Throwable $e) {
            $this->step('failed', $e->getMessage());
            $this->release($lock);
            $this->saveLastRun(false, $version, 'restore');
            throw new UpdateFailed($e->getMessage(), $this->log, false);
        }

        $this->maintenance(true);
        $dbTouched = false;
        try {
            $this->swap($work . '/new', $work);
            $dbTouched = true;
            if ($withDatabase) {
                $this->step('database', 'Restoring the database of ' . $name);
                $this->replaceDatabase($this->storagePath . '/backups/' . $name . '/database.sqlite');
            } elseif ($down !== []) {
                Database::set(null);
                (new Migrator(Database::connect($this->dbPath), $this->basePath . '/system/Migrations'))->revert($down);
                $this->step('migrate', 'Undid migrations: ' . implode(', ', array_keys($down)));
            }
            $this->step('smoke', 'Checking that version ' . $version . ' answers');
            ($this->smokeTest)($version);
        } catch (\Throwable $e) {
            $this->step('failed', $e->getMessage());
            $this->rollback($safety, $dbTouched);
            $this->maintenance(false);
            $this->release($lock);
            $this->saveLastRun(false, $version, 'restore');
            throw new UpdateFailed($e->getMessage(), $this->log, true);
        }
        $this->maintenance(false);
        $this->removeDir($work);
        $this->step('done', "Restored version {$version} from {$name}" . ($withDatabase ? ' with its database' : ''));
        $this->release($lock);
        $this->saveLastRun(true, $version, 'restore');
        return $this->log;
    }

    /** @return list<array{time:string, step:string, message:string}> */
    public function log(): array
    {
        return $this->log;
    }

    /** The outcome of the last update, for the admin page. */
    public static function lastRun(string $storagePath): ?array
    {
        $file = $storagePath . '/cache/update-last.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        return is_array($data) ? $data : null;
    }

    /** Calls {app.url}/health and expects the new version with status ok. */
    public static function httpSmokeTest(string $version): void
    {
        $base = rtrim((string) \App\Core\Config::get('app.url', ''), '/');
        if ($base === '') {
            Logger::info('Update smoke test skipped: app.url is not set');
            return;
        }
        try {
            $response = HttpClient::get($base . '/health', ['Accept: application/json'], false, 20);
        } catch (\Throwable $e) {
            // Some hosts cannot call themselves; that says nothing about the new version.
            Logger::info('Update smoke test skipped: ' . $e->getMessage());
            return;
        }
        $data = json_decode($response['body'], true);
        if ($response['status'] !== 200 || ($data['status'] ?? null) !== 'ok' || ($data['version'] ?? null) !== $version) {
            throw new RuntimeException('Health check failed (HTTP ' . $response['status'] . ', version '
                . (string) ($data['version'] ?? '?') . ', status ' . (string) ($data['status'] ?? '?') . ')');
        }
    }

    // ---- steps

    private function download(array $release, string $work): string
    {
        $this->step('download', 'Downloading ' . basename((string) $release['zip_url']));
        $zip = HttpClient::get((string) $release['zip_url'], [], true, 300);
        if ($zip['status'] !== 200 || $zip['body'] === '') {
            throw new RuntimeException('Download failed (HTTP ' . $zip['status'] . ')');
        }
        $file = $work . '/release.zip';
        if (file_put_contents($file, $zip['body']) === false) {
            throw new RuntimeException('Cannot save the download');
        }
        $sums = HttpClient::get((string) $release['sha256_url'], [], true, 30);
        $published = strtolower((string) preg_replace('/\s.*$/s', '', trim($sums['body'])));
        $actual = hash_file('sha256', $file);
        if ($sums['status'] !== 200 || !hash_equals($published, $actual) || !hash_equals(strtolower((string) $release['sha256']), $actual)) {
            throw new RuntimeException('Checksum mismatch: the download is not the published release');
        }
        $this->step('verify', 'SHA-256 verified: ' . $actual);
        return $file;
    }

    private function backup(): string
    {
        $time = time();
        do {
            $dir = $this->storagePath . '/backups/' . gmdate('Ymd-His', $time++) . '-v' . $this->currentVersion;
        } while (is_dir($dir));
        $this->step('backup', 'Backing up files and database to storage/backups/' . basename($dir));
        $this->mkdir($dir . '/files');
        foreach (ReleaseBuilder::INCLUDE as $path) {
            $from = $this->basePath . '/' . $path;
            if (file_exists($from)) {
                $this->copy($from, $dir . '/files/' . $path);
            }
        }
        if ($this->dbPath !== '' && is_file($this->dbPath)) {
            $target = $dir . '/database.sqlite';
            $pdo = Database::connect($this->dbPath);
            try {
                $pdo->exec('VACUUM INTO ' . $pdo->quote($target));
            } catch (\Throwable) {
                // SQLite older than 3.27: flush the WAL and copy the file.
                $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
                if (!copy($this->dbPath, $target)) {
                    throw new RuntimeException('Cannot back up the database');
                }
            }
            $pdo = null;
        }
        return $dir;
    }

    /** Extract the replaceable paths into work/new and check it is a real release. */
    private function extract(string $zipFile, string $work, string $version): string
    {
        $this->step('extract', 'Unpacking the release');
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new RuntimeException('The download is not a valid zip file');
        }
        $staged = $work . '/new';
        $this->mkdir($staged);
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $relative = self::safeEntry($name);
                if ($relative === null || str_ends_with($name, '/') || !self::isReplaceable($relative)) {
                    continue;
                }
                $target = $staged . '/' . $relative;
                $this->mkdir(dirname($target));
                $data = $zip->getFromIndex($i);
                if ($data === false || file_put_contents($target, $data) === false) {
                    throw new RuntimeException("Cannot unpack {$relative}");
                }
            }
        } finally {
            $zip->close();
        }
        if (!is_file($staged . '/VERSION') || trim((string) file_get_contents($staged . '/VERSION')) !== $version
            || !is_file($staged . '/system/bootstrap.php') || !is_file($staged . '/public/index.php')) {
            throw new RuntimeException('The zip does not contain GnozioTickets ' . $version);
        }
        return $staged;
    }

    /**
     * The path inside the top folder, or null for anything outside it or unsafe (zip slip).
     */
    public static function safeEntry(string $name): ?string
    {
        if (!str_starts_with($name, self::ZIP_ROOT) || str_contains($name, '\\') || str_contains($name, "\0")) {
            return null;
        }
        $relative = substr($name, strlen(self::ZIP_ROOT));
        if ($relative === '' || $relative[0] === '/') {
            return null;
        }
        foreach (explode('/', rtrim($relative, '/')) as $part) {
            if ($part === '..' || $part === '.' || $part === '') {
                return null;
            }
        }
        return $relative;
    }

    public static function isReplaceable(string $relative): bool
    {
        foreach (ReleaseBuilder::INCLUDE as $path) {
            if ($relative === $path || str_starts_with($relative, $path . '/')) {
                return true;
            }
        }
        return false;
    }

    /** Move each current path aside and the new one in, with renames (atomic per path). */
    private function swap(string $staged, string $work): void
    {
        $this->step('swap', 'Replacing the program files');
        $old = $work . '/old';
        foreach (ReleaseBuilder::INCLUDE as $path) {
            $current = $this->basePath . '/' . $path;
            $new = $staged . '/' . $path;
            if (file_exists($current)) {
                $this->mkdir(dirname($old . '/' . $path));
                $this->rename($current, $old . '/' . $path);
                $this->movedOut[] = $path;
            }
            if (file_exists($new)) {
                $this->mkdir(dirname($current));
                $this->rename($new, $current);
                $this->movedIn[] = $path;
            }
        }
        self::clearCaches();
    }

    private function migrate(): void
    {
        if ($this->dbPath === '') {
            return;
        }
        Database::set(null);
        $pdo = Database::connect($this->dbPath);
        try {
            $applied = (new Migrator($pdo, $this->basePath . '/system/Migrations'))->migrate();
        } finally {
            $pdo = null;
        }
        $this->step('migrate', $applied ? 'Applied migrations: ' . implode(', ', $applied) : 'No migrations to apply');
    }

    private function rollback(string $backup, bool $restoreDb): void
    {
        $this->step('rollback', 'Restoring the previous version');
        $work = $this->storagePath . '/cache/update';
        foreach (array_reverse($this->movedIn) as $path) {
            $this->mkdir(dirname($work . '/failed/' . $path));
            @rename($this->basePath . '/' . $path, $work . '/failed/' . $path);
        }
        foreach (array_reverse($this->movedOut) as $path) {
            if (!@rename($work . '/old/' . $path, $this->basePath . '/' . $path)) {
                // Fall back to the backup copy.
                $this->copy($backup . '/files/' . $path, $this->basePath . '/' . $path);
            }
        }
        $this->movedIn = $this->movedOut = [];
        self::clearCaches();

        if ($restoreDb && $this->dbPath !== '' && is_file($backup . '/database.sqlite')) {
            try {
                $this->replaceDatabase($backup . '/database.sqlite');
            } catch (\Throwable) {
                $this->step('rollback', 'Could not restore the database; restore it by hand from ' . $backup);
                return;
            }
        }
        $this->step('rollback', 'Previous version restored');
    }

    /** Put a database copy in place of the live one (closing our connection and its WAL first). */
    private function replaceDatabase(string $copy): void
    {
        if ($this->dbPath === '') {
            return;
        }
        Database::set(null);
        gc_collect_cycles();
        foreach (['-wal', '-shm'] as $suffix) {
            if (is_file($this->dbPath . $suffix)) {
                unlink($this->dbPath . $suffix);
            }
        }
        if (!is_file($copy) || !copy($copy, $this->dbPath)) {
            throw new RuntimeException('Cannot restore the database from ' . basename(dirname($copy)));
        }
    }

    // ---- helpers

    private function step(string $step, string $message): void
    {
        $this->log[] = ['time' => gmdate('Y-m-d\TH:i:s\Z'), 'step' => $step, 'message' => $message];
        Logger::info("Update {$step}: {$message}");
    }

    private function maintenance(bool $on): void
    {
        $flag = $this->storagePath . '/maintenance.flag';
        if ($on) {
            file_put_contents($flag, gmdate('c') . " update\n");
            $this->step('maintenance', 'Maintenance mode on');
        } elseif (is_file($flag)) {
            unlink($flag);
            $this->step('maintenance', 'Maintenance mode off');
        }
    }

    /** @return resource */
    private function lock()
    {
        $this->mkdir($this->storagePath . '/cache');
        $handle = fopen($this->storagePath . '/cache/update.lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
            throw new UpdateFailed('Another update is already running', [], false);
        }
        return $handle;
    }

    /** @param resource $handle */
    private function release($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    private function freshWorkDir(): string
    {
        $work = $this->storagePath . '/cache/update';
        $this->removeDir($work);
        $this->mkdir($work);
        return $work;
    }

    private function saveLastRun(bool $ok, string $version, string $action = 'update'): void
    {
        $this->mkdir($this->storagePath . '/cache');
        @file_put_contents($this->storagePath . '/cache/update-last.json', json_encode([
            'ok' => $ok,
            'action' => $action,
            'from' => $this->currentVersion,
            'to' => $version,
            'finished_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'log' => $this->log,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function pruneBackups(): void
    {
        $dirs = glob($this->storagePath . '/backups/*-v*', GLOB_ONLYDIR) ?: [];
        sort($dirs);
        foreach (array_slice($dirs, 0, max(0, count($dirs) - self::KEEP_BACKUPS)) as $dir) {
            $this->removeDir($dir);
        }
    }

    private static function clearCaches(): void
    {
        clearstatcache(true);
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function rename(string $from, string $to): void
    {
        if (!@rename($from, $to)) {
            throw new RuntimeException('Cannot move ' . $from);
        }
    }

    private function mkdir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
    }

    private function copy(string $from, string $to): void
    {
        if (is_file($from)) {
            $this->mkdir(dirname($to));
            if (!copy($from, $to)) {
                throw new RuntimeException('Cannot copy ' . $from);
            }
            return;
        }
        $this->mkdir($to);
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($items as $item) {
            $target = $to . '/' . substr($item->getPathname(), strlen($from) + 1);
            if ($item->isDir()) {
                $this->mkdir($target);
            } elseif (!copy($item->getPathname(), $target)) {
                throw new RuntimeException('Cannot copy ' . $item->getPathname());
            }
        }
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
