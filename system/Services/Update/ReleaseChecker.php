<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Services\Http\HttpClient;
use RuntimeException;

/**
 * Finds the newest GitHub release this installation can update to
 * (docs/RELEASES_AND_UPDATES.md §3). The answer is cached in storage/cache/update-check.json
 * for 6 hours so pages never wait for GitHub and we stay far below the API rate limit.
 * The raw release list is kept with its ETag (storage/cache/github-releases.json): GitHub then
 * answers 304 Not Modified, which does not count against the rate limit.
 * Channel 'stable' sees only stable releases; 'beta' also sees pre-releases (v1.1.0-beta.1).
 */
final class ReleaseChecker
{
    public const REPO = 'chiotis/gnozio-tickets';
    public const CACHE_TTL = 6 * 3600;
    public const CHANNELS = ['stable', 'beta'];
    /** How many newer releases to inspect (each costs one manifest download). */
    private const MAX_CANDIDATES = 3;

    /** Why the newest release was passed over, from the last findLatest(): {version, reason: php|min_from, need}. */
    public ?array $blocked = null;

    public function __construct(
        private string $storagePath,
        private string $current = APP_VERSION,
        private string $phpVersion = PHP_VERSION,
        private string $channel = 'stable',
    ) {
        if (!in_array($this->channel, self::CHANNELS, true)) {
            $this->channel = 'stable';
        }
    }

    /** The checker for this installation, on the channel chosen in Settings → System. */
    public static function forInstall(): self
    {
        return new self(STORAGE_PATH, APP_VERSION, PHP_VERSION, (string) \App\Models\Setting::get('updates.channel', 'stable'));
    }

    /**
     * The cached result without touching the network, or null if never checked.
     * @return array{checked_at:int, latest:?array, error:?string}|null
     */
    public function cached(): ?array
    {
        $file = $this->cacheFile();
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($data) || !isset($data['checked_at']) || ($data['channel'] ?? 'stable') !== $this->channel) {
            return null; // never checked, or checked on the other channel
        }
        // A cached release that is no longer newer (we updated meanwhile) is not an update.
        if (is_array($data['latest'] ?? null) && Version::compare($data['latest']['version'], $this->current) <= 0) {
            $data['latest'] = null;
        }
        return $data + ['latest' => null, 'error' => null, 'blocked' => null];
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
            $latest = $this->findLatest();
            $result = ['checked_at' => time(), 'channel' => $this->channel, 'latest' => $latest, 'error' => null,
                       'blocked' => $latest === null ? $this->blocked : null];
        } catch (\Throwable $e) {
            $result = ['checked_at' => time(), 'channel' => $this->channel, 'latest' => null, 'error' => $e->getMessage(), 'blocked' => null];
        }
        $dir = dirname($this->cacheFile());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($this->cacheFile(), json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return $result;
    }

    /**
     * The newest release of our channel that is newer than ours and whose min_php and min_from we meet.
     * @return array{version:string, tag:string, name:string, notes:string, url:string, published_at:string,
     *               zip_url:string, sha256_url:string, sha256:string, breaking:bool, migrations:list<string>}|null
     */
    public function findLatest(): ?array
    {
        $this->blocked = null;
        $releases = $this->releases();
        $beta = $this->channel === 'beta';

        $candidates = [];
        foreach ($releases as $release) {
            $tag = (string) ($release['tag_name'] ?? '');
            if (!empty($release['draft']) || !Version::isValid($tag) || Version::compare($tag, $this->current) <= 0) {
                continue;
            }
            if (!$beta && (!empty($release['prerelease']) || Version::isPrerelease($tag))) {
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
                $this->blocked ??= ['version' => $version, 'reason' => 'php', 'need' => (string) ($manifest['min_php'] ?? '8.2')];
                continue;
            }
            $minFrom = (string) ($manifest['min_from'] ?? '0.0.0');
            if (Version::isValid($minFrom) && Version::compare($this->current, $minFrom) < 0) {
                $this->blocked ??= ['version' => $version, 'reason' => 'min_from', 'need' => $minFrom];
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
                'prerelease' => Version::isPrerelease($version),
                'migrations' => array_values(array_map('strval', (array) ($manifest['migrations'] ?? []))),
            ];
        }
        return null;
    }

    /**
     * GitHub's release list, asked with If-None-Match so an unchanged list costs no rate limit.
     * @return list<array>
     */
    private function releases(): array
    {
        $file = $this->storagePath . '/cache/github-releases.json';
        $cached = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $headers = ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'];
        if (is_array($cached) && ($cached['etag'] ?? '') !== '' && is_array($cached['releases'] ?? null)) {
            $headers[] = 'If-None-Match: ' . $cached['etag'];
        }
        $response = HttpClient::get('https://api.github.com/repos/' . self::REPO . '/releases?per_page=30', $headers);
        if ($response['status'] === 304 && is_array($cached['releases'] ?? null)) {
            return $cached['releases'];
        }
        if ($response['status'] !== 200) {
            throw new RuntimeException('GitHub answered HTTP ' . $response['status']);
        }
        $releases = json_decode($response['body'], true);
        if (!is_array($releases)) {
            throw new RuntimeException('GitHub sent an unreadable answer');
        }
        $etag = (string) ($response['headers']['etag'] ?? '');
        if ($etag !== '') {
            // Keep only what findLatest() reads, so the cache stays small.
            $slim = array_map(static fn (array $r): array => [
                'tag_name' => $r['tag_name'] ?? '', 'name' => $r['name'] ?? '', 'draft' => $r['draft'] ?? false,
                'prerelease' => $r['prerelease'] ?? false, 'body' => $r['body'] ?? '', 'html_url' => $r['html_url'] ?? '',
                'published_at' => $r['published_at'] ?? '',
                'assets' => array_map(static fn (array $a): array => ['name' => $a['name'] ?? '', 'browser_download_url' => $a['browser_download_url'] ?? ''], (array) ($r['assets'] ?? [])),
            ], array_filter($releases, 'is_array'));
            @mkdir(dirname($file), 0775, true);
            @file_put_contents($file, json_encode(['etag' => $etag, 'releases' => array_values($slim)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        return $releases;
    }

    /**
     * Daily check from the cron: asks GitHub when the last answer is over a day old.
     * Returns true when it asked.
     */
    public function dailyCheck(): bool
    {
        $cached = $this->cached();
        if ($cached !== null && $cached['checked_at'] > time() - 86400) {
            return false;
        }
        $this->check(true);
        return true;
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
