<?php

declare(strict_types=1);

namespace App\Services\Update;

use RuntimeException;
use ZipArchive;

/**
 * Builds the release artefacts in dist/: the zip with only replaceable paths, its .sha256
 * and release.json (docs/RELEASES_AND_UPDATES.md §2). Requires compiled CSS.
 */
final class ReleaseBuilder
{
    /** Paths copied into the zip; content/ and storage/ are never shipped. */
    public const INCLUDE = [
        '.htaccess',
        'public/index.php',
        'public/.htaccess',
        'public/assets',
        'system',
        'bin',
        'content.dist',
        'VERSION',
        'CHANGELOG.md',
        'LICENSE',
        'README.md',
    ];

    public function __construct(private string $basePath, private string $outDir)
    {
    }

    /** @return array the release.json manifest */
    public function build(string $minFrom = '0.0.0', bool $breaking = false): array
    {
        $version = trim((string) file_get_contents($this->basePath . '/VERSION'));
        if (!Version::isValid($version)) {
            throw new RuntimeException('VERSION is not SemVer');
        }
        if (!is_file($this->basePath . '/public/assets/css/app.css')) {
            throw new RuntimeException('public/assets/css/app.css is missing: run npm run build:css first');
        }
        if (!is_dir($this->outDir) && !mkdir($this->outDir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $this->outDir);
        }

        $prefix = 'gnozio-tickets';
        $zipName = "gnozio-tickets-v{$version}.zip";
        $zipPath = $this->outDir . '/' . $zipName;
        if (is_file($zipPath)) {
            unlink($zipPath);
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create ' . $zipPath);
        }
        foreach ($this->files() as $relative) {
            $zip->addFile($this->basePath . '/' . $relative, $prefix . '/' . $relative);
        }
        // Empty runtime folders, protected from the web.
        foreach (['storage', 'content'] as $dir) {
            $zip->addFromString("{$prefix}/{$dir}/.htaccess", "Require all denied\nDeny from all\n");
        }
        $zip->close();

        $sha = hash_file('sha256', $zipPath);
        file_put_contents($zipPath . '.sha256', $sha . '  ' . $zipName . "\n");

        $manifest = [
            'version' => $version,
            'min_php' => '8.2',
            'min_from' => $minFrom,
            'migrations' => $this->migrations(),
            'breaking' => $breaking,
            'zip' => $zipName,
            'sha256' => $sha,
        ];
        file_put_contents(
            $this->outDir . '/release.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        );
        return $manifest;
    }

    /** @return list<string> relative paths, sorted */
    public function files(): array
    {
        $files = [];
        foreach (self::INCLUDE as $path) {
            $full = $this->basePath . '/' . $path;
            if (is_file($full)) {
                $files[] = $path;
                continue;
            }
            if (!is_dir($full)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($full, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && $file->getFilename() !== '.DS_Store') {
                    $files[] = substr($file->getPathname(), strlen($this->basePath) + 1);
                }
            }
        }
        sort($files);
        return $files;
    }

    /** @return list<string> */
    private function migrations(): array
    {
        $list = array_values(array_filter(
            scandir($this->basePath . '/system/Migrations') ?: [],
            fn ($f) => (bool) preg_match('/^\d{4}_.+\.(sql|php)$/', $f)
        ));
        sort($list);
        return $list;
    }
}
