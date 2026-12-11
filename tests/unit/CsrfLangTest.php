<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Lang;

test('csrf token is stable per session and verified in constant time', function () {
    $token = Csrf::token();
    assert_same(64, strlen($token));
    assert_same($token, Csrf::token());
    assert_true(Csrf::verify($token));
    assert_false(Csrf::verify('nope'));
    assert_false(Csrf::verify(null));
});

test('csrf fails when the session has no token', function () {
    $_SESSION = [];
    assert_false(Csrf::verify(''));
});

test('greek and english files have the same keys', function () {
    $el = array_keys(Lang::lines('el'));
    $en = array_keys(Lang::lines('en'));
    sort($el);
    sort($en);
    assert_same([], array_values(array_diff($en, $el)), 'missing in el.php:');
    assert_same([], array_values(array_diff($el, $en)), 'missing in en.php:');
});

test('t() translates, replaces placeholders and falls back', function () {
    Lang::setLocale('el');
    assert_same('Σύνδεση', t('auth.login'));
    assert_same('Έκδοση 1.2.3', t('app.version', ['version' => '1.2.3']));
    assert_same('some.unknown.key', t('some.unknown.key'));
    Lang::setLocale('fr');
    assert_same('en', Lang::locale(), 'unknown locale falls back to English');
});

test('every t() key used in views and controllers exists', function () {
    $keys = array_keys(Lang::lines('en'));
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(SYSTEM_PATH, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/Lang/')) {
            continue;
        }
        preg_match_all("/\\bt\\('([a-z0-9_.]+)'\\s*[,)]/", (string) file_get_contents($file->getPathname()), $m);
        foreach ($m[1] as $key) {
            assert_true(in_array($key, $keys, true), "unknown key {$key} in " . basename($file->getPathname()));
        }
    }
});
