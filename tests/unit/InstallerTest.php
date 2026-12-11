<?php

declare(strict_types=1);

use App\Core\Database;
use App\Models\Setting;
use App\Models\User;
use App\Services\Install\Installer;

test('validation reports each bad field', function () {
    $installer = new Installer(STORAGE_PATH, CONTENT_PATH, BASE_PATH);
    assert_same([], $installer->validate(valid_install_input()));
    $errors = $installer->validate([
        'site_name' => '', 'app_url' => 'ftp://x', 'timezone' => 'Mars/Base', 'locale' => 'de',
        'admin_name' => '', 'admin_email' => 'nope', 'admin_password' => 'short', 'admin_password_confirm' => 'short',
    ]);
    assert_same(['site_name', 'app_url', 'timezone', 'locale', 'admin_name', 'admin_email', 'admin_password'], array_keys($errors));
    $mismatch = valid_install_input();
    $mismatch['admin_password_confirm'] = 'something else entirely';
    assert_same(['admin_password_confirm' => 'validation.password_match'], $installer->validate($mismatch));
});

test('requirements pass on the test machine', function () {
    assert_true((new Installer(STORAGE_PATH, CONTENT_PATH, BASE_PATH))->requirementsMet());
});

test('a fresh install creates storage, database, superadmin, settings and config', function () {
    $installer = new Installer(STORAGE_PATH, CONTENT_PATH, BASE_PATH);
    $installer->install(valid_install_input());

    foreach (Installer::STORAGE_DIRS as $dir) {
        assert_true(is_dir(STORAGE_PATH . '/' . $dir), "storage/{$dir}");
    }
    assert_true(is_file(STORAGE_PATH . '/.htaccess'));
    assert_true(is_file(CONTENT_PATH . '/pages/terms.md'), 'content.dist copied');
    assert_true(is_file(STORAGE_PATH . '/db/app.sqlite'));

    $admin = User::findByEmail('admin@example.com');
    assert_same('superadmin', $admin['role']);
    assert_same('Island Dance Festival', Setting::get('site.name'));

    $config = require $installer->configFile();
    assert_same('https://tickets.example.com', $config['app']['url']);
    assert_same('Europe/Athens', $config['app']['timezone']);
    assert_same(32, strlen(base64_decode($config['app']['key'])));
    assert_false(str_contains((string) file_get_contents($installer->configFile()), 'a long enough password'), 'no password in config');
});

test('installing twice is refused', function () {
    $installer = new Installer(STORAGE_PATH, CONTENT_PATH, BASE_PATH);
    $installer->install(valid_install_input());
    assert_throws(RuntimeException::class, fn () => $installer->install(valid_install_input()));
});

test('a retried install after a crash keeps existing content and does not duplicate the admin', function () {
    $installer = new Installer(STORAGE_PATH, CONTENT_PATH, BASE_PATH);
    mkdir(CONTENT_PATH . '/pages', 0775, true);
    file_put_contents(CONTENT_PATH . '/pages/terms.md', 'mine');
    $installer->install(valid_install_input());
    unlink($installer->configFile()); // simulate a crash before the config was written
    Database::set(null);
    $installer->install(valid_install_input());
    assert_same('mine', file_get_contents(CONTENT_PATH . '/pages/terms.md'));
    assert_same(1, (int) Database::one('SELECT COUNT(*) AS n FROM users')['n']);
});
