<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use App\Services\Http\HttpClient;
use App\Services\Update\ReleaseChecker;
use App\Services\Update\UpdateFailed;
use App\Services\Update\Updater;

// ---- helpers

/** A GitHub "list releases" entry with the three assets the checker needs. */
function gh_release(string $tag, array $extra = []): array
{
    $v = ltrim($tag, 'v');
    $base = "https://github.com/chiotis/gnozio-tickets/releases/download/{$tag}/";
    return $extra + [
        'tag_name' => $tag, 'name' => $tag, 'draft' => false, 'prerelease' => false,
        'body' => "### Added\n- Things in {$v}", 'html_url' => "https://github.com/chiotis/gnozio-tickets/releases/tag/{$tag}",
        'published_at' => '2026-12-11T10:00:00Z',
        'assets' => [
            ['name' => "gnozio-tickets-v{$v}.zip", 'browser_download_url' => $base . "gnozio-tickets-v{$v}.zip"],
            ['name' => "gnozio-tickets-v{$v}.zip.sha256", 'browser_download_url' => $base . "gnozio-tickets-v{$v}.zip.sha256"],
            ['name' => 'release.json', 'browser_download_url' => $base . 'release.json'],
        ],
    ];
}

function manifest_for(string $version, array $extra = []): array
{
    return $extra + ['version' => $version, 'min_php' => '8.2', 'min_from' => '0.0.0', 'migrations' => [],
        'breaking' => false, 'zip' => "gnozio-tickets-v{$version}.zip", 'sha256' => str_repeat('a', 64)];
}

/**
 * Fake GitHub: $releases for the API, $manifests by version, $files by URL suffix.
 * Returns a counter of requests by URL.
 */
function fake_github(array $releases, array $manifests = [], array $files = []): ArrayObject
{
    $calls = new ArrayObject();
    HttpClient::fake(function (string $method, string $url) use ($releases, $manifests, $files, $calls) {
        $calls[$url] = ($calls[$url] ?? 0) + 1;
        if (str_starts_with($url, 'https://api.github.com/')) {
            return ['status' => 200, 'headers' => [], 'body' => json_encode($releases)];
        }
        if (preg_match('#/download/v([^/]+)/release\.json$#', $url, $m)) {
            return isset($manifests[$m[1]])
                ? ['status' => 200, 'headers' => [], 'body' => json_encode($manifests[$m[1]])]
                : ['status' => 404, 'headers' => [], 'body' => ''];
        }
        foreach ($files as $suffix => $body) {
            if (str_ends_with($url, $suffix)) {
                return ['status' => 200, 'headers' => [], 'body' => $body];
            }
        }
        return ['status' => 404, 'headers' => [], 'body' => ''];
    });
    return $calls;
}

/** A small installed app in a temp folder: version, program files, a database and user data. */
function fake_install(string $version = '0.1.0'): string
{
    $base = temp_dir('install');
    file_put_contents("$base/VERSION", $version . "\n");
    mkdir("$base/system/Migrations", 0775, true);
    file_put_contents("$base/system/bootstrap.php", "<?php // {$version}\n");
    file_put_contents("$base/system/removed-in-new-version.php", "<?php\n");
    file_put_contents("$base/system/Migrations/0001_init.sql", 'CREATE TABLE things (id INTEGER PRIMARY KEY, name TEXT);');
    mkdir("$base/public/assets", 0775, true);
    file_put_contents("$base/public/index.php", "<?php // {$version}\n");
    file_put_contents("$base/public/google1234.html", 'site verification');
    mkdir("$base/storage/db", 0775, true);
    file_put_contents("$base/storage/config.local.php", "<?php return ['app' => ['key' => 'secret']];\n");
    mkdir("$base/content/events", 0775, true);
    file_put_contents("$base/content/events/fest.md", 'my event');

    $pdo = Database::connect("$base/storage/db/app.sqlite");
    (new Migrator($pdo, "$base/system/Migrations"))->migrate();
    $pdo->exec("INSERT INTO things (name) VALUES ('kept')");
    return $base;
}

/** A release zip like ReleaseBuilder makes. @param array<string,string> $extraFiles relative path => content */
function fake_release_zip(string $version, array $migrations, array $extraFiles = []): string
{
    $file = temp_dir('zip') . "/gnozio-tickets-v{$version}.zip";
    $zip = new ZipArchive();
    $zip->open($file, ZipArchive::CREATE);
    $files = [
        'VERSION' => $version . "\n",
        'system/bootstrap.php' => "<?php // {$version}\n",
        'public/index.php' => "<?php // {$version}\n",
        'public/assets/css/app.css' => 'body{}',
        'storage/.htaccess' => 'Require all denied',
        'content/.htaccess' => 'Require all denied',
    ] + $extraFiles;
    foreach ($migrations as $name => $sql) {
        $files['system/Migrations/' . $name] = $sql;
    }
    foreach ($files as $path => $content) {
        $zip->addFromString('gnozio-tickets/' . $path, $content);
    }
    $zip->close();
    return $file;
}

/** A release array as ReleaseChecker returns it, served by the fake network. */
function serve_release(string $version, string $zipFile, ?string $publishedSha = null): array
{
    $sha = hash_file('sha256', $zipFile);
    $name = "gnozio-tickets-v{$version}.zip";
    fake_github([], [], [
        $name => (string) file_get_contents($zipFile),
        $name . '.sha256' => ($publishedSha ?? $sha) . '  ' . $name . "\n",
    ]);
    return [
        'version' => $version, 'zip_url' => "https://github.com/x/releases/download/v{$version}/{$name}",
        'sha256_url' => "https://github.com/x/releases/download/v{$version}/{$name}.sha256",
        'sha256' => $sha, 'breaking' => false,
    ];
}

function things_tables(string $base): array
{
    $pdo = Database::connect("$base/storage/db/app.sqlite");
    return $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
}

function make_updater(string $base, string $version, ?callable $smoke = null): Updater
{
    return new Updater($base, "$base/storage", "$base/storage/db/app.sqlite", $version, $smoke ?? static function (): void {
    });
}

// ---- release checker

test('release checker picks the newest stable release we can install', function () {
    fake_github([
        gh_release('v0.5.0', ['draft' => true]),
        gh_release('v0.4.0-beta.1', ['prerelease' => true]),
        gh_release('v0.3.0'),
        gh_release('v0.2.1'),
        gh_release('v0.2.0'),
        gh_release('v0.1.0'),
    ], [
        '0.3.0' => manifest_for('0.3.0', ['min_php' => '99.0']),
        '0.2.1' => manifest_for('0.2.1', ['migrations' => ['0003_x.sql']]),
    ]);
    $latest = (new ReleaseChecker(STORAGE_PATH, '0.2.0'))->findLatest();
    assert_same('0.2.1', $latest['version']);
    assert_same(str_repeat('a', 64), $latest['sha256']);
    assert_contains('gnozio-tickets-v0.2.1.zip', $latest['zip_url']);
    assert_same(false, $latest['breaking']);
    assert_same(['0003_x.sql'], $latest['migrations']);
});

test('release checker honours min_from and marks major updates as breaking', function () {
    fake_github([gh_release('v2.0.0'), gh_release('v1.1.0')], [
        '2.0.0' => manifest_for('2.0.0', ['min_from' => '1.5.0']),
        '1.1.0' => manifest_for('1.1.0'),
    ]);
    assert_same('1.1.0', (new ReleaseChecker(STORAGE_PATH, '1.0.0'))->findLatest()['version']);
    assert_same('2.0.0', ($l = (new ReleaseChecker(STORAGE_PATH, '1.6.0'))->findLatest())['version']);
    assert_true($l['breaking']);
});

test('release checker returns null when up to date and skips releases without assets', function () {
    $noAssets = gh_release('v0.9.0');
    $noAssets['assets'] = [];
    fake_github([$noAssets, gh_release('v0.2.0')], ['0.9.0' => manifest_for('0.9.0')]);
    assert_same(null, (new ReleaseChecker(STORAGE_PATH, '0.2.0'))->findLatest());
});

test('release checker caches the answer, including errors', function () {
    $calls = fake_github([gh_release('v0.3.0')], ['0.3.0' => manifest_for('0.3.0')]);
    $checker = new ReleaseChecker(STORAGE_PATH, '0.2.0');
    assert_same(null, $checker->cached());
    assert_same('0.3.0', $checker->check()['latest']['version']);
    $checker->check();
    $api = array_values(array_filter(array_keys($calls->getArrayCopy()), fn ($u) => str_contains($u, 'api.github.com')));
    assert_same(1, $calls[$api[0]], 'second check uses the cache');
    $checker->check(true);
    assert_same(2, $calls[$api[0]], 'forced check asks again');

    // Once installed, the cached release is no longer offered.
    assert_same(null, (new ReleaseChecker(STORAGE_PATH, '0.3.0'))->cached()['latest']);

    HttpClient::fake(static fn () => throw new RuntimeException('offline'));
    $result = $checker->check(true);
    assert_same(null, $result['latest']);
    assert_contains('offline', (string) $result['error']);
});

// ---- updater

test('zip entries outside the top folder or with .. are rejected', function () {
    assert_same('system/a.php', Updater::safeEntry('gnozio-tickets/system/a.php'));
    foreach (['other/system/a.php', 'gnozio-tickets/../evil.php', 'gnozio-tickets/system/../../x', 'gnozio-tickets//etc/passwd', 'gnozio-tickets/a\\b'] as $bad) {
        assert_same(null, Updater::safeEntry($bad), $bad);
    }
    assert_true(Updater::isReplaceable('system/Core/App.php'));
    assert_true(Updater::isReplaceable('public/index.php'));
    assert_false(Updater::isReplaceable('storage/.htaccess'));
    assert_false(Updater::isReplaceable('public/google1234.html'));
    assert_false(Updater::isReplaceable('systemx/a.php'));
});

test('an update replaces program files, migrates and keeps data, config and content', function () {
    $base = fake_install('0.1.0');
    $zip = fake_release_zip('0.2.0', [
        '0001_init.sql' => 'CREATE TABLE things (id INTEGER PRIMARY KEY, name TEXT);',
        '0002_more.sql' => 'CREATE TABLE more_things (id INTEGER PRIMARY KEY);',
    ], ['../evil.php' => 'x']);
    $release = serve_release('0.2.0', $zip);
    $smoked = null;

    $log = make_updater($base, '0.1.0', function (string $v) use (&$smoked, $base) {
        $smoked = $v;
        assert_true(is_file("$base/storage/maintenance.flag"), 'maintenance is on during the smoke test');
    })->run($release);

    assert_same('0.2.0', $smoked);
    assert_same("0.2.0\n", file_get_contents("$base/VERSION"));
    assert_contains('0.2.0', (string) file_get_contents("$base/system/bootstrap.php"));
    assert_true(is_file("$base/public/assets/css/app.css"));
    assert_false(is_file("$base/system/removed-in-new-version.php"), 'old program files are gone');
    assert_true(is_file("$base/public/google1234.html"), 'other files in public/ stay');
    assert_contains("'secret'", (string) file_get_contents("$base/storage/config.local.php"));
    assert_same('my event', file_get_contents("$base/content/events/fest.md"));
    assert_false(is_file(dirname($base) . '/evil.php'));
    assert_false(is_file("$base/storage/maintenance.flag"));
    assert_false(is_dir("$base/storage/cache/update"), 'work folder cleaned up');
    assert_true(in_array('more_things', things_tables($base), true));
    $pdo = Database::connect("$base/storage/db/app.sqlite");
    assert_same('kept', $pdo->query('SELECT name FROM things')->fetchColumn());

    $backups = glob("$base/storage/backups/*-v0.1.0");
    assert_same(1, count($backups));
    assert_same("0.1.0\n", file_get_contents($backups[0] . '/files/VERSION'));
    assert_true(is_file($backups[0] . '/database.sqlite'));

    assert_same('done', end($log)['step']);
    $last = Updater::lastRun("$base/storage");
    assert_true($last['ok']);
    assert_same('0.2.0', $last['to']);
});

test('a checksum mismatch stops the update before anything changes', function () {
    $base = fake_install('0.1.0');
    $zip = fake_release_zip('0.2.0', ['0001_init.sql' => 'SELECT 1;']);
    $release = serve_release('0.2.0', $zip, str_repeat('0', 64));

    $e = assert_throws(UpdateFailed::class, fn () => make_updater($base, '0.1.0')->run($release));
    assert_contains('Checksum', $e->getMessage());
    assert_false($e->rolledBack);
    assert_same("0.1.0\n", file_get_contents("$base/VERSION"));
    assert_false(is_file("$base/storage/maintenance.flag"));
    assert_same([], glob("$base/storage/backups/*") ?: []);
    assert_false(Updater::lastRun("$base/storage")['ok']);
});

test('a failing migration rolls back files and database', function () {
    $base = fake_install('0.1.0');
    $zip = fake_release_zip('0.2.0', [
        '0001_init.sql' => 'CREATE TABLE things (id INTEGER PRIMARY KEY, name TEXT);',
        '0002_good.sql' => 'CREATE TABLE good_table (id INTEGER PRIMARY KEY);',
        '0003_bad.sql' => 'THIS IS NOT SQL;',
    ]);
    $release = serve_release('0.2.0', $zip);

    $e = assert_throws(UpdateFailed::class, fn () => make_updater($base, '0.1.0')->run($release));
    assert_true($e->rolledBack);
    assert_contains('0003_bad.sql', $e->getMessage());
    assert_same("0.1.0\n", file_get_contents("$base/VERSION"));
    assert_true(is_file("$base/system/removed-in-new-version.php"), 'old files are back');
    assert_false(is_file("$base/public/assets/css/app.css"));
    assert_false(in_array('good_table', things_tables($base), true), 'database restored from the backup');
    assert_false(is_file("$base/storage/maintenance.flag"));
});

test('a failing smoke test rolls back', function () {
    $base = fake_install('0.1.0');
    $release = serve_release('0.2.0', fake_release_zip('0.2.0', ['0001_init.sql' => 'CREATE TABLE things (id INTEGER PRIMARY KEY, name TEXT);']));
    $e = assert_throws(UpdateFailed::class, fn () => make_updater($base, '0.1.0', function () {
        throw new RuntimeException('Health check failed (HTTP 500)');
    })->run($release));
    assert_true($e->rolledBack);
    assert_same("0.1.0\n", file_get_contents("$base/VERSION"));
    assert_contains('0.1.0', (string) file_get_contents("$base/public/index.php"));
});

test('a zip of another version is refused and rolled back', function () {
    $base = fake_install('0.1.0');
    $release = serve_release('0.2.0', fake_release_zip('0.9.9', []));
    $release['version'] = '0.2.0';
    $e = assert_throws(UpdateFailed::class, fn () => make_updater($base, '0.1.0')->run($release));
    assert_contains('does not contain', $e->getMessage());
    assert_same("0.1.0\n", file_get_contents("$base/VERSION"));
});

test('pre-flight refuses a release that is not newer', function () {
    $base = fake_install('0.2.0');
    assert_contains('not newer', implode(' ', make_updater($base, '0.2.0')->preflight(['version' => '0.2.0'])));
    assert_same([], make_updater($base, '0.2.0')->preflight(['version' => '0.3.0']));
});

test('old backups are pruned to the last five', function () {
    $base = fake_install('0.1.0');
    for ($i = 1; $i <= 6; $i++) {
        mkdir("$base/storage/backups/20260101-00000{$i}-v0.0.{$i}", 0775, true);
    }
    make_updater($base, '0.1.0')->run(serve_release('0.2.0', fake_release_zip('0.2.0', ['0001_init.sql' => 'CREATE TABLE things (id INTEGER PRIMARY KEY, name TEXT);'])));
    $left = array_map('basename', glob("$base/storage/backups/*") ?: []);
    assert_same(5, count($left));
    assert_false(in_array('20260101-000001-v0.0.1', $left, true));
    assert_false(in_array('20260101-000002-v0.0.2', $left, true));
});

// ---- admin pages

test('settings system tab shows the update panel and the dashboard banner', function () {
    installed_app();
    sign_in_admin();
    fake_github([gh_release('v9.0.0')], ['9.0.0' => manifest_for('9.0.0')]);
    $html = http('GET', '/admin/settings', [], ['tab' => 'system'])->body;
    assert_contains(t('updates.title'), $html);
    assert_contains('/admin/settings/updates/apply', $html);
    assert_contains('name="confirm_breaking"', $html, 'major update asks for confirmation');
    assert_contains(t('updates.banner_link'), http('GET', '/admin')->body);
});

test('apply refuses a version that was not offered', function () {
    installed_app();
    sign_in_admin();
    $response = post('/admin/settings/updates/apply', ['version' => '9.9.9']);
    assert_same(302, $response->status);
    assert_contains(t('updates.not_available'), json_encode(pull_flash(), JSON_UNESCAPED_UNICODE));
});

test('a stale maintenance flag is removed', function () {
    installed_app();
    $flag = STORAGE_PATH . '/maintenance.flag';
    file_put_contents($flag, 'x');
    assert_same(503, http('GET', '/')->status);
    touch($flag, time() - 3600);
    assert_same(200, http('GET', '/')->status);
    assert_false(is_file($flag));
});

// ---- M5: ETag, beta channel, daily check

test('release checker sends the ETag and reuses the cached list on 304 Not Modified', function () {
    $seen = [];
    $list = [gh_release('v0.3.0')];
    HttpClient::fake(function (string $method, string $url, array $fields, array $headers) use (&$seen, $list) {
        if (str_starts_with($url, 'https://api.github.com/')) {
            $seen[] = $headers;
            return in_array('If-None-Match: "abc"', $headers, true)
                ? ['status' => 304, 'headers' => ['etag' => '"abc"'], 'body' => '']
                : ['status' => 200, 'headers' => ['etag' => '"abc"'], 'body' => json_encode($list)];
        }
        return ['status' => 200, 'headers' => [], 'body' => json_encode(manifest_for('0.3.0'))];
    });
    $checker = new ReleaseChecker(STORAGE_PATH, '0.2.0');
    assert_same('0.3.0', $checker->check(true)['latest']['version']);
    assert_same('0.3.0', $checker->check(true)['latest']['version'], 'the 304 answer uses the cached list');
    assert_false(in_array('If-None-Match: "abc"', $seen[0], true));
    assert_true(in_array('If-None-Match: "abc"', $seen[1], true));
});

test('the beta channel also offers pre-releases; stable never does', function () {
    fake_github([gh_release('v1.1.0-beta.2', ['prerelease' => true]), gh_release('v1.0.1')], [
        '1.1.0-beta.2' => manifest_for('1.1.0-beta.2'),
        '1.0.1' => manifest_for('1.0.1'),
    ]);
    assert_same('1.0.1', (new ReleaseChecker(STORAGE_PATH, '1.0.0'))->findLatest()['version']);
    $beta = (new ReleaseChecker(STORAGE_PATH, '1.0.0', PHP_VERSION, 'beta'))->findLatest();
    assert_same('1.1.0-beta.2', $beta['version']);
    assert_true($beta['prerelease']);
    assert_same(null, (new ReleaseChecker(STORAGE_PATH, '1.1.0-beta.2', PHP_VERSION, 'beta'))->findLatest(), 'nothing newer than the beta itself');
    assert_same('1.1.0-beta.2', (new ReleaseChecker(STORAGE_PATH, '1.1.0-beta.1', PHP_VERSION, 'beta'))->findLatest()['version']);

    // A cached answer belongs to its channel.
    (new ReleaseChecker(STORAGE_PATH, '1.0.0'))->check(true);
    assert_same(null, (new ReleaseChecker(STORAGE_PATH, '1.0.0', PHP_VERSION, 'beta'))->cached());
});

test('the daily check asks GitHub at most once a day', function () {
    $calls = fake_github([gh_release('v0.3.0')], ['0.3.0' => manifest_for('0.3.0')]);
    $checker = new ReleaseChecker(STORAGE_PATH, '0.2.0');
    assert_true($checker->dailyCheck());
    assert_false($checker->dailyCheck());
    $file = STORAGE_PATH . '/cache/update-check.json';
    $data = json_decode((string) file_get_contents($file), true);
    $data['checked_at'] = time() - 90000;
    file_put_contents($file, json_encode($data));
    assert_true($checker->dailyCheck());
});

test('the cron runs the daily update check and the retention once a day', function () {
    installed_app();
    fake_github([gh_release('v99.0.0')], ['99.0.0' => manifest_for('99.0.0')]);
    $out = App\Services\Cron::run('cli');
    assert_same(1, $out['update_check']);
    assert_same(0, $out['anonymised']);
    $out = App\Services\Cron::run('cli');
    assert_same(0, $out['update_check']);
    assert_false(isset($out['anonymised']), 'retention ran today already');
    assert_same('99.0.0', ReleaseChecker::forInstall()->cached()['latest']['version']);
});

test('superadmins switch the update channel', function () {
    installed_app();
    sign_in_admin();
    fake_github([gh_release('v99.0.0-beta.1', ['prerelease' => true])], ['99.0.0-beta.1' => manifest_for('99.0.0-beta.1')]);
    assert_contains('name="channel"', http('GET', '/admin/settings', [], ['tab' => 'system'])->body);
    post('/admin/settings/updates/channel', ['channel' => 'beta']);
    assert_same('beta', App\Models\Setting::get('updates.channel'));
    assert_same('99.0.0-beta.1', ReleaseChecker::forInstall()->cached()['latest']['version']);
    post('/admin/settings/updates/channel', ['channel' => 'nightly']);
    assert_same('beta', App\Models\Setting::get('updates.channel'), 'unknown channels are ignored');
});

// ---- M5: rollback to a chosen backup

/** Update a fake install from 0.1.0 to 0.2.0 (adding a reversible migration), then add data. */
function updated_install(string $migration002 = "CREATE TABLE more_things (id INTEGER PRIMARY KEY);\n-- down\nDROP TABLE more_things;"): string
{
    $base = fake_install('0.1.0');
    make_updater($base, '0.1.0')->run(serve_release('0.2.0', fake_release_zip('0.2.0', [
        '0001_init.sql' => 'CREATE TABLE things (id INTEGER PRIMARY KEY, name TEXT);',
        '0002_more.sql' => $migration002,
    ])));
    $pdo = Database::connect("$base/storage/db/app.sqlite");
    $pdo->exec("INSERT INTO things (name) VALUES ('made after the update')");
    return $base;
}

test('backups are listed newest first with their version', function () {
    $base = updated_install();
    $backups = Updater::backups("$base/storage");
    assert_same(1, count($backups));
    assert_same('0.1.0', $backups[0]['version']);
    assert_true($backups[0]['has_db']);
    $plan = make_updater($base, '0.2.0')->restorePlan($backups[0]['name']);
    assert_same(['0002_more.sql'], $plan['migrations']);
    assert_true($plan['reversible']);
    assert_same(null, make_updater($base, '0.2.0')->restorePlan('../../etc'));
});

test('restoring the program only undoes newer migrations and keeps every row', function () {
    $base = updated_install();
    $name = Updater::backups("$base/storage")[0]['name'];
    $smoked = null;
    $log = make_updater($base, '0.2.0', function (string $v) use (&$smoked) {
        $smoked = $v;
    })->restore($name, false);
    assert_same('0.1.0', $smoked);
    assert_same("0.1.0\n", file_get_contents("$base/VERSION"));
    assert_true(is_file("$base/system/removed-in-new-version.php"), 'the old program files are back');
    assert_false(in_array('more_things', things_tables($base), true), 'migration 0002 undone');
    $pdo = Database::connect("$base/storage/db/app.sqlite");
    assert_same(['kept', 'made after the update'], $pdo->query('SELECT name FROM things ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    assert_same(['0001_init.sql'], $pdo->query('SELECT filename FROM migrations')->fetchAll(PDO::FETCH_COLUMN));
    $pdo = null;
    assert_false(is_file("$base/storage/maintenance.flag"));
    assert_same('done', end($log)['step']);
    $last = Updater::lastRun("$base/storage");
    assert_same('restore', $last['action']);

    // A safety backup of 0.2.0 was made, so the restore can be undone the same way.
    $versions = array_column(Updater::backups("$base/storage"), 'version');
    assert_same(['0.2.0', '0.1.0'], $versions);
    $safety = Updater::backups("$base/storage")[0]['name'];
    make_updater($base, '0.1.0')->restore($safety, true);
    assert_same("0.2.0\n", file_get_contents("$base/VERSION"));
    assert_true(in_array('more_things', things_tables($base), true));
});

test('restoring with the database brings back the old data; an irreversible migration requires it', function () {
    $base = updated_install("CREATE TABLE more_things (id INTEGER PRIMARY KEY);");
    $name = Updater::backups("$base/storage")[0]['name'];
    $plan = make_updater($base, '0.2.0')->restorePlan($name);
    assert_false($plan['reversible']);
    $e = assert_throws(UpdateFailed::class, fn () => make_updater($base, '0.2.0')->restore($name, false));
    assert_false($e->rolledBack);
    assert_same("0.2.0\n", file_get_contents("$base/VERSION"), 'nothing changed');

    make_updater($base, '0.2.0')->restore($name, true);
    assert_same("0.1.0\n", file_get_contents("$base/VERSION"));
    $pdo = Database::connect("$base/storage/db/app.sqlite");
    assert_same(['kept'], $pdo->query('SELECT name FROM things')->fetchAll(PDO::FETCH_COLUMN), 'data since the backup is gone');
    assert_false(in_array('more_things', things_tables($base), true));
});

test('a restore whose smoke test fails puts the current version back', function () {
    $base = updated_install();
    $name = Updater::backups("$base/storage")[0]['name'];
    $e = assert_throws(UpdateFailed::class, fn () => make_updater($base, '0.2.0', function () {
        throw new RuntimeException('Health check failed (HTTP 500)');
    })->restore($name, false));
    assert_true($e->rolledBack);
    assert_same("0.2.0\n", file_get_contents("$base/VERSION"));
    assert_true(in_array('more_things', things_tables($base), true), 'database put back too');
    $pdo = Database::connect("$base/storage/db/app.sqlite");
    assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM things')->fetchColumn());
});

test('settings list the backups; restore needs a superadmin and a tick', function () {
    installed_app();
    sign_in_admin();
    mkdir(STORAGE_PATH . '/backups/20261201-100000-v0.5.0/files', 0775, true);
    file_put_contents(STORAGE_PATH . '/backups/20261201-100000-v0.5.0/files/VERSION', "0.5.0\n");
    $html = http('GET', '/admin/settings', [], ['tab' => 'system'])->body;
    assert_contains(t('backups.version', ['version' => '0.5.0']), $html);
    assert_contains('/admin/settings/updates/restore', $html);
    post('/admin/settings/updates/restore', ['backup' => '20261201-100000-v0.5.0']);
    assert_contains(t('backups.confirm_required'), json_encode(pull_flash(), JSON_UNESCAPED_UNICODE));
    assert_same(APP_VERSION . "\n", file_get_contents(BASE_PATH . '/VERSION'), 'the real installation is untouched');
});

test('a release passed over for PHP or min_from is reported instead of "up to date"', function () {
    fake_github([gh_release('v0.3.0')], ['0.3.0' => manifest_for('0.3.0', ['min_php' => '8.2'])]);
    $check = (new ReleaseChecker(STORAGE_PATH, '0.2.0', '8.1.27'))->check(true);
    assert_same(null, $check['latest']);
    assert_same(['version' => '0.3.0', 'reason' => 'php', 'need' => '8.2'], $check['blocked']);

    fake_github([gh_release('v0.3.0')], ['0.3.0' => manifest_for('0.3.0', ['min_from' => '0.2.5'])]);
    assert_same('min_from', (new ReleaseChecker(STORAGE_PATH, '0.2.0'))->check(true)['blocked']['reason']);

    fake_github([gh_release('v0.3.0')], ['0.3.0' => manifest_for('0.3.0')]);
    $ok = (new ReleaseChecker(STORAGE_PATH, '0.2.0'))->check(true);
    assert_same('0.3.0', $ok['latest']['version']);
    assert_same(null, $ok['blocked']);
});

test('System and the dashboard warn when app.url points to another domain (site moved)', function () {
    installed_app();
    sign_in_admin();
    $app = (array) Config::get('app', []);
    Config::set(['app' => ['url' => 'https://tickets.test'] + $app]);
    assert_false(str_contains(http('GET', '/admin/settings', [], ['tab' => 'system'])->body, 'storage/config.local.php'));
    Config::set(['app' => ['url' => 'https://old.example.org'] + $app]);
    foreach (['/admin/settings' => ['tab' => 'system'], '/admin' => []] as $path => $query) {
        $res = http('GET', $path, [], $query);
        assert_same(200, $res->status);
        assert_contains('https://old.example.org', $res->body);
        assert_contains('storage/config.local.php', $res->body);
    }
});
