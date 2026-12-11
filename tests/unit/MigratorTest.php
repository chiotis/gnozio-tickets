<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Migrator;

test('applies the real migrations to an empty database', function () {
    $pdo = Database::connect(':memory:');
    $m = new Migrator($pdo, SYSTEM_PATH . '/Migrations');
    $applied = $m->migrate();
    assert_true(in_array('0001_init.sql', $applied, true));
    assert_same([], $m->pending());
    assert_same([], $m->migrate(), 'second run is a no-op');
    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['users', 'settings', 'login_attempts', 'audit_log', 'migrations'] as $table) {
        assert_true(in_array($table, $tables, true), "missing table {$table}");
    }
});

test('runs only the part above -- down', function () {
    $dir = temp_dir('migrations');
    file_put_contents("$dir/0001_a.sql", "CREATE TABLE a (id INTEGER);\n-- down\nDROP TABLE a;\n");
    $pdo = Database::connect(':memory:');
    (new Migrator($pdo, $dir))->migrate();
    assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'a'")->fetchColumn());
});

test('applies new migrations on an existing database in order', function () {
    $dir = temp_dir('migrations');
    file_put_contents("$dir/0001_a.sql", 'CREATE TABLE a (id INTEGER);');
    $pdo = Database::connect(':memory:');
    $m = new Migrator($pdo, $dir);
    $m->migrate();
    $pdo->exec('INSERT INTO a VALUES (7)');
    file_put_contents("$dir/0003_c.sql", 'ALTER TABLE a ADD COLUMN c TEXT;');
    file_put_contents("$dir/0002_b.php", '<?php return function (PDO $pdo): void { $pdo->exec("UPDATE a SET id = id * 2"); };');
    assert_same(['0002_b.php', '0003_c.sql'], $m->migrate());
    assert_same(14, (int) $pdo->query('SELECT id FROM a')->fetchColumn());
});

test('a failing migration is rolled back and not recorded', function () {
    $dir = temp_dir('migrations');
    file_put_contents("$dir/0001_bad.sql", 'CREATE TABLE ok (id INTEGER); INSERT INTO missing VALUES (1);');
    $pdo = Database::connect(':memory:');
    $m = new Migrator($pdo, $dir);
    assert_throws(RuntimeException::class, fn () => $m->migrate());
    assert_same(['0001_bad.sql'], $m->pending());
    assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'ok'")->fetchColumn());
});

test('duplicate migration numbers are rejected', function () {
    $dir = temp_dir('migrations');
    file_put_contents("$dir/0001_a.sql", 'SELECT 1;');
    file_put_contents("$dir/0001_b.sql", 'SELECT 1;');
    assert_throws(RuntimeException::class, fn () => (new Migrator(Database::connect(':memory:'), $dir))->available());
});

test('0002 upgrades a v0.1.0 database with existing users', function () {
    $dir = temp_dir('mig');
    copy(SYSTEM_PATH . '/Migrations/0001_init.sql', $dir . '/0001_init.sql');
    $pdo = App\Core\Database::connect(':memory:');
    (new App\Core\Migrator($pdo, $dir))->migrate();
    $pdo->exec("INSERT INTO users (email, name, role, created_at) VALUES ('old@example.com', 'Old', 'superadmin', '2026-12-01T00:00:00Z')");
    copy(SYSTEM_PATH . '/Migrations/0002_accounts_and_events.sql', $dir . '/0002_accounts_and_events.sql');
    assert_same(['0002_accounts_and_events.sql'], (new App\Core\Migrator($pdo, $dir))->migrate());
    $row = $pdo->query("SELECT email, terms_accepted_at FROM users")->fetch();
    assert_same(['email' => 'old@example.com', 'terms_accepted_at' => null], $row);
    foreach (['user_tokens', 'events_index', 'email_log'] as $table) {
        assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn(), $table);
    }
});

test('the M5 migrations can be undone, so v1.0 can roll back to v0.6 without losing data', function () {
    $pdo = fresh_db();
    $migrator = new App\Core\Migrator($pdo, SYSTEM_PATH . '/Migrations');
    $before = static fn (): array => $pdo->query("SELECT name, sql FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
    $migrator->migrate();
    $m5 = ['0007_privacy.sql', '0008_seal_sensitive_answers.php'];
    $migrator->revert($migrator->downScripts($m5));
    $old = $before();
    assert_false(in_array('anonymised_at', array_column($pdo->query('PRAGMA table_info(bookings)')->fetchAll(), 'name'), true));
    assert_same([], array_values(array_intersect($m5, $migrator->applied())));
    assert_same($m5, $migrator->migrate(), 'and they apply again');
    $migrator->revert($migrator->downScripts($m5));
    assert_same($old, $before());
    assert_throws(RuntimeException::class, fn () => $migrator->downScripts(['0006_booking_search_backfill.php']), 'a data migration without down cannot be undone');
});

test('every PHP migration returns a callable, as older updaters expect', function () {
    foreach (glob(SYSTEM_PATH . '/Migrations/*.php') ?: [] as $file) {
        assert_true(is_callable(require $file), basename($file));
    }
});
