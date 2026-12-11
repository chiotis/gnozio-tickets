<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Services\Http\HttpClient;
use RuntimeException;

/**
 * Finds the newest GitHub release this installation can update to
 * (docs/RELEASES_AND_UPDATES.md §3). The answer is cached in storage/cache/update-check.json
 * for 6 hours so pages never wait for GitHub and we stay far below the API rate limit.
 */
final class ReleaseChecker
{
    public const REPO = 'chiotis/gnozio-tickets';
    public const CACHE_TTL = 6 * 3600;
    /** How many newer releases to inspect (each costs one manifest download). */
    private const MAX_CANDIDATES = 3;

    public function __construct(
        private string $storagePath,
        private string $current = APP_VERSION,
        private string $phpVersion = PHP_VERSION,
    ) {
    }

    /**
     * The cached result without touching the network, or null if never checked.
     * @return array{checked_at:int, latest:?array, error:?string}|null
     */
    public function cached(): ?array
    {
        $file = $this->cacheFile();
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($data) || !isset($data['checked_at'])) {
            return null;
        }
        // A cached release that is no longer newer (we updated meanwhile) is not an update.
        if (is_array($data['latest'] ?? null) && Version::compare($data['latest']['version'], $this->current) <= 0) {
            $data['latest'] = null;
        }
        return $data + ['latest' => null, 'error' => null];
    }

    public function isStale(): bool
    {
        $cached = $this->cached();
        return $cached === null || $cached['checked_at'] < time() - self::CACHE_TTL;
    }

    /**
     * Ask GitHub (unless the cache is fresh and $force is false) and cache the answer.
     * Network problems are cached as 'error' too, so a broken connection does not slow every page.
     * @return array{checked_at:int, latest:?array, error:?string}
     */
    public function check(bool $force = false): array
    {
        if (!$force && !$this->isStale()) {
            return (array) $this->cached();
        }
        try {
            $result = ['checked_at' => time(), 'latest' => $this->findLatest(), 'error' => null];
        } catch (\Throwable $e) {
            $result = ['checked_at' => time(), 'latest' => null, 'error' => $e->getMessage()];
        }
        $dir = dirname($this->cacheFile());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($this->cacheFile(), json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return $result;
    }

    /**
     * The newest stable release that is newer than ours and whose min_php and min_from we meet.
     * @return array{version:string, tag:string, name:string, notes:string, url:string, published_at:string,
     *               zip_url:string, sha256_url:string, sha256:string, breaking:bool, migrations:list<string>}|null
     */
    public function findLatest(): ?array
    {
        $response = HttpClient::get(
            'https://api.github.com/repos/' . self::REPO . '/releases?per_page=30',
            ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'],
        );
        if ($response['status'] !== 200) {
            throw new RuntimeException('GitHub answered HTTP ' . $response['status']);
        }
        $releases = json_decode($response['body'], true);
        if (!is_array($releases)) {
            throw new RuntimeException('GitHub sent an unreadable answer');
        }

        $candidates = [];
        foreach ($releases as $release) {
            $tag = (string) ($release['tag_name'] ?? '');
            if (!empty($release['draft']) || !empty($release['prerelease']) || !Version::isValid($tag)
                || Version::isPrerelease($tag) || Version::compare($tag, $this->current) <= 0) {
                continue;
            }
            $assets = [];
            foreach ($release['assets'] ?? [] as $asset) {
                $assets[(string) ($asset['name'] ?? '')] = (string) ($asset['browser_download_url'] ?? '');
            }
            $version = ltrim($tag, 'v');
            $zip = "gnozio-tickets-v{$version}.zip";
            if (!isset($assets['release.json'], $assets[$zip], $assets[$zip . '.sha256'])) {
                continue;
            }
            $candidates[] = [$version, $release, $assets, $zip];
        }
        usort($candidates, fn ($a, $b) => Version::compare($b[0], $a[0]));

        foreach (array_slice($candidates, 0, self::MAX_CANDIDATES) as [$version, $release, $assets, $zip]) {
            $manifest = $this->manifest($assets['release.json']);
            if (($manifest['version'] ?? null) !== $version || ($manifest['zip'] ?? null) !== $zip
                || !preg_match('/^[0-9a-f]{64}$/', (string) ($manifest['sha256'] ?? ''))) {
                continue;
            }
            if (version_compare($this->phpVersion, (string) ($manifest['min_php'] ?? '8.2'), '<')) {
                continue;
            }
            $minFrom = (string) ($manifest['min_from'] ?? '0.0.0');
            if (Version::isValid($minFrom) && Version::compare($this->current, $minFrom) < 0) {
                continue;
            }
            return [
                'version' => $version,
                'tag' => (string) $release['tag_name'],
                'name' => (string) ($release['name'] ?? $release['tag_name']),
                'notes' => (string) ($release['body'] ?? ''),
                'url' => (string) ($release['html_url'] ?? ''),
                'published_at' => (string) ($release['published_at'] ?? ''),
                'zip_url' => $assets[$zip],
                'sha256_url' => $assets[$zip . '.sha256'],
                'sha256' => (string) $manifest['sha256'],
                'breaking' => !empty($manifest['breaking']) || self::major($version) > self::major($this->current),
                'migrations' => array_values(array_map('strval', (array) ($manifest['migrations'] ?? []))),
            ];
        }
        return null;
    }

    private function manifest(string $url): array
    {
        $response = HttpClient::get($url, [], true, 30);
        if ($response['status'] !== 200) {
            throw new RuntimeException('Could not download release.json (HTTP ' . $response['status'] . ')');
        }
        $data = json_decode($response['body'], true);
        return is_array($data) ? $data : [];
    }

    private static function major(string $version): int
    {
        return (int) explode('.', ltrim($version, 'v'))[0];
    }

    private function cacheFile(): string
    {
        return $this->storagePath . '/cache/update-check.json';
    }
}
