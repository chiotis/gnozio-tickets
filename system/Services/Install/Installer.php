<?php

declare(strict_types=1);

namespace App\Services\Install;

use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use App\Models\Setting;
use App\Models\User;
use RuntimeException;

/**
 * First-run setup: requirement checks, storage folders, database, superadmin, config file.
 * The config file is written last, so a failed run can simply be retried.
 */
final class Installer
{
    public const REQUIRED_EXTENSIONS = ['pdo_sqlite', 'curl', 'openssl', 'mbstring', 'json', 'zip'];
    public const STORAGE_DIRS = ['db', 'uploads', 'backups', 'cache', 'logs', 'sessions'];

    public function __construct(
        private string $storagePath,
        private string $contentPath,
        private string $basePath,
    ) {
    }

    /** @return list<array{label:string, ok:bool, required:bool}> */
    public function requirements(): array
    {
        $checks = [
            ['label' => 'PHP >= ' . MIN_PHP . ' (' . PHP_VERSION . ')', 'ok' => version_compare(PHP_VERSION, MIN_PHP, '>='), 'required' => true],
        ];
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $checks[] = ['label' => 'ext-' . $ext, 'ok' => extension_loaded($ext), 'required' => true];
        }
        $checks[] = ['label' => 'ext-gd / ext-imagick', 'ok' => extension_loaded('gd') || extension_loaded('imagick'), 'required' => true];
        $checks[] = ['label' => 'ext-intl', 'ok' => extension_loaded('intl'), 'required' => false];
        $checks[] = ['label' => 'ext-sodium', 'ok' => extension_loaded('sodium'), 'required' => false];
        $checks[] = ['label' => 'storage/ writable', 'ok' => $this->writable($this->storagePath), 'required' => true];
        $checks[] = ['label' => 'content/ writable', 'ok' => $this->writable($this->contentPath), 'required' => true];
        return $checks;
    }

    public function requirementsMet(): bool
    {
        foreach ($this->requirements() as $check) {
            if ($check['required'] && !$check['ok']) {
                return false;
            }
        }
        return true;
    }

    /** @return array<string,string> field => translation key of the error */
    public function validate(array $in): array
    {
        $errors = [];
        if (trim((string) ($in['site_name'] ?? '')) === '') {
            $errors['site_name'] = 'validation.required';
        }
        $url = trim((string) ($in['app_url'] ?? ''));
        if ($url !== '' && !preg_match('#^https?://[^\s/]+(/[^\s]*)?$#', $url)) {
            $errors['app_url'] = 'validation.url';
        }
        if (!in_array($in['timezone'] ?? '', \DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'validation.timezone';
        }
        if (!in_array($in['locale'] ?? '', ['el', 'en'], true)) {
            $errors['locale'] = 'validation.required';
        }
        if (trim((string) ($in['admin_name'] ?? '')) === '') {
            $errors['admin_name'] = 'validation.required';
        }
        if (!filter_var(trim((string) ($in['admin_email'] ?? '')), FILTER_VALIDATE_EMAIL)) {
            $errors['admin_email'] = 'validation.email';
        }
        $password = (string) ($in['admin_password'] ?? '');
        if (mb_strlen($password) < User::MIN_PASSWORD_LENGTH) {
            $errors['admin_password'] = 'validation.password_length';
        } elseif ($password !== (string) ($in['admin_password_confirm'] ?? '')) {
            $errors['admin_password_confirm'] = 'validation.password_match';
        }
        return $errors;
    }

    /** Run the installation. Throws on failure; validate() first. */
    public function install(array $in): void
    {
        if (is_file($this->configFile())) {
            throw new RuntimeException('Already installed');
        }
        foreach (self::STORAGE_DIRS as $dir) {
            $path = $this->storagePath . '/' . $dir;
            if (!is_dir($path) && !mkdir($path, 0775, true)) {
                throw new RuntimeException('Cannot create ' . $path);
            }
        }
        $this->protect($this->storagePath);
        $this->copyContentDefaults();

        $dbFile = $this->storagePath . '/db/app.sqlite';
        $pdo = Database::connect($dbFile);
        Database::set($pdo);
        (new Migrator($pdo, $this->basePath . '/system/Migrations'))->migrate();
        Setting::flush();

        $locale = (string) $in['locale'];
        if (User::findByEmail((string) $in['admin_email']) === null) {
            User::create((string) $in['admin_name'], (string) $in['admin_email'], (string) $in['admin_password'], 'superadmin', $locale);
        }
        Setting::setMany([
            'site.name' => trim((string) $in['site_name']),
            'site.locale' => $locale,
            'installed.version' => APP_VERSION,
            'installed.at' => now_utc(),
        ]);

        Config::write($this->configFile(), [
            'app' => [
                'url' => rtrim(trim((string) ($in['app_url'] ?? '')), '/'),
                'key' => base64_encode(random_bytes(32)),
                'timezone' => (string) $in['timezone'],
                'locale' => $locale,
                'debug' => false,
            ],
        ]);
    }

    public function configFile(): string
    {
        return $this->storagePath . '/config.local.php';
    }

    private function writable(string $dir): bool
    {
        // A missing folder is fine when the nearest existing parent lets us create it.
        while (!is_dir($dir) && dirname($dir) !== $dir) {
            $dir = dirname($dir);
        }
        return is_writable($dir);
    }

    /** Extra safety when storage/ ends up inside the web root by mistake. */
    private function protect(string $dir): void
    {
        $file = $dir . '/.htaccess';
        if (!is_file($file)) {
            file_put_contents($file, "Require all denied\nDeny from all\n");
        }
    }

    /** Copy content.dist/ into content/ without overwriting anything that exists. */
    private function copyContentDefaults(): void
    {
        $source = $this->basePath . '/content.dist';
        if (!is_dir($this->contentPath)) {
            mkdir($this->contentPath, 0775, true);
        }
        $this->protect($this->contentPath);
        if (!is_dir($source)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($items as $item) {
            $target = $this->contentPath . '/' . substr($item->getPathname(), strlen($source) + 1);
            if ($item->isDir()) {
                is_dir($target) || mkdir($target, 0775, true);
            } elseif (!file_exists($target)) {
                copy($item->getPathname(), $target);
            }
        }
    }
}
