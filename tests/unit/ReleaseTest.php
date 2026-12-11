<?php

declare(strict_types=1);

use App\Services\Update\ReleaseBuilder;
use App\Services\Update\ReleaseCheck;

function fake_repo(string $version, string $changelog): string
{
    $dir = temp_dir('repo');
    file_put_contents("$dir/VERSION", $version . "\n");
    file_put_contents("$dir/CHANGELOG.md", $changelog);
    mkdir("$dir/system/Migrations", 0775, true);
    file_put_contents("$dir/system/Migrations/0001_init.sql", 'SELECT 1;');
    return $dir;
}

test('changelog sections are extracted by version', function () {
    $log = "# Changelog\n\n## [Unreleased]\n\n## [0.2.0] - 2027-01-01\n\n### Added\n- B\n\n## [0.1.0] - 2026-12-11\n\n- A\n";
    assert_same("### Added\n- B", ReleaseCheck::changelogSection($log, '0.2.0'));
    assert_same('- A', ReleaseCheck::changelogSection($log, '0.1.0'));
    assert_same(null, ReleaseCheck::changelogSection($log, '0.3.0'));
});

test('release check passes for a good repo and matching tag', function () {
    $dir = fake_repo('0.1.0', "## [0.1.0] - 2026-12-11\n- x\n");
    assert_same([], (new ReleaseCheck($dir))->run('v0.1.0'));
});

test('release check catches a bad version, tag, changelog and migration gap', function () {
    assert_contains('not SemVer', implode(' ', (new ReleaseCheck(fake_repo('1.0', '')))->run()));

    $dir = fake_repo('0.2.0', "## [0.1.0]\n- x\n");
    file_put_contents("$dir/system/Migrations/0003_gap.sql", 'SELECT 1;');
    $problems = implode("\n", (new ReleaseCheck($dir))->run('v0.3.0'));
    assert_contains('does not match', $problems);
    assert_contains('no \'## [0.2.0]\'', $problems);
    assert_contains('without gaps', $problems);
});

test('the real repository passes the migration checks', function () {
    $problems = (new ReleaseCheck(BASE_PATH))->run();
    foreach ($problems as $p) {
        assert_false(str_contains($p, 'Migration'), $p);
    }
});

test('release zip ships only replaceable paths', function () {
    $files = (new ReleaseBuilder(BASE_PATH, temp_dir('dist')))->files();
    assert_true(in_array('public/index.php', $files, true));
    assert_true(in_array('system/bootstrap.php', $files, true));
    assert_true(in_array('system/Migrations/0001_init.sql', $files, true));
    foreach ($files as $f) {
        foreach (['storage/', 'content/', 'tests/', 'docs/', 'node_modules/', 'resources/', '.git/'] as $banned) {
            assert_false(str_starts_with($f, $banned), $f);
        }
        assert_false(str_ends_with($f, 'config.local.php'), $f);
    }
});

test('release build writes zip, checksum and manifest', function () {
    if (!is_file(BASE_PATH . '/public/assets/css/app.css')) {
        return; // CSS is built in CI before this runs; skip locally without Node.
    }
    $out = temp_dir('dist');
    $manifest = (new ReleaseBuilder(BASE_PATH, $out))->build('0.0.0');
    assert_same(APP_VERSION, $manifest['version']);
    assert_same('8.2', $manifest['min_php']);
    assert_same(hash_file('sha256', $out . '/' . $manifest['zip']), $manifest['sha256']);
    assert_contains($manifest['sha256'], (string) file_get_contents($out . '/' . $manifest['zip'] . '.sha256'));
    assert_same($manifest, json_decode((string) file_get_contents($out . '/release.json'), true));

    $zip = new ZipArchive();
    $zip->open($out . '/' . $manifest['zip']);
    assert_true($zip->locateName('gnozio-tickets/public/index.php') !== false);
    assert_true($zip->locateName('gnozio-tickets/public/assets/css/app.css') !== false);
    assert_true($zip->locateName('gnozio-tickets/storage/.htaccess') !== false);
    $zip->close();
});
