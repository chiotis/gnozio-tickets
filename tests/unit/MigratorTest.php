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
