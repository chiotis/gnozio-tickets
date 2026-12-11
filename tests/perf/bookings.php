<?php

declare(strict_types=1);

/*
 * Performance check with many bookings (ROADMAP M5: 5,000 bookings).
 *   php tests/perf/bookings.php [count]
 * Seeds an in-temp installation with copies of one real booking (2 people, items, a code,
 * a payment), then times the staff pages and exports. Not part of `php tests/run.php`.
 */

define('BASE_PATH', dirname(__DIR__, 2));
define('TEST_TMP', sys_get_temp_dir() . '/gnozio-perf-' . getmypid());
define('STORAGE_PATH', TEST_TMP . '/storage');
define('CONTENT_PATH', TEST_TMP . '/content');

require BASE_PATH . '/system/bootstrap.php';
require BASE_PATH . '/tests/lib.php';
require BASE_PATH . '/tests/unit/BookingTest.php';
require BASE_PATH . '/tests/unit/PaymentsTest.php';
require BASE_PATH . '/tests/unit/StaffBookingsTest.php';

use App\Core\Database;
use App\Services\Bookings\BookingSearch;

$count = (int) ($argv[1] ?? 5000);
reset_test_state();
$viva = viva_setup();
code_anna();
$template = paid_booking($viva, 'deposit', [], ['code' => 'ANNA']);
$pdo = Database::pdo();

$names = ['Maria', 'Nikos', 'Eleni', 'Giorgos', 'Anna', 'Kostas', 'Sofia', 'Dimitris', 'Katerina', 'Yannis'];
$surnames = ['Papadopoulou', 'Georgiou', 'Nikolaou', 'Ioannou', 'Smith', 'Müller', 'Rossi', 'Dubois', 'Karagianni', 'Vlachou'];
$statuses = ['confirmed', 'paid', 'deposit_paid', 'deposit_paid', 'paid', 'cancelled', 'expired', 'pending_payment'];

$t = microtime(true);
$pdo->beginTransaction();
$cols = static fn (string $table): array => array_values(array_diff(array_column($pdo->query("PRAGMA table_info({$table})")->fetchAll(), 'name'), ['id']));
$copy = static function (string $table, array $row, array $over) use ($pdo, $cols): int {
    $c = $cols($table);
    $values = array_map(static fn ($k) => array_key_exists($k, $over) ? $over[$k] : ($row[$k] ?? null), $c);
    $pdo->prepare("INSERT INTO {$table} (" . implode(', ', array_map(static fn ($k) => '"' . $k . '"', $c)) . ') VALUES (' . implode(', ', array_fill(0, count($c), '?')) . ')')->execute($values);
    return (int) $pdo->lastInsertId();
};
$attendees = Database::all('SELECT * FROM attendees WHERE booking_id = ?', [$template['id']]);
$items = Database::all('SELECT * FROM booking_items WHERE booking_id = ?', [$template['id']]);
$codes = Database::all('SELECT * FROM booking_codes WHERE booking_id = ?', [$template['id']]);
$payments = Database::all('SELECT * FROM payments WHERE booking_id = ?', [$template['id']]);
for ($i = 1; $i <= $count; $i++) {
    $created = gmdate('Y-m-d\TH:i:s\Z', strtotime('2027-01-01') + $i * 1800);
    $id = $copy('bookings', $template, ['ref' => sprintf('P%06d', $i), 'status' => $statuses[$i % count($statuses)], 'created_at' => $created, 'updated_at' => $created]);
    foreach ($attendees as $j => $a) {
        $copy('attendees', $a, ['booking_id' => $id, 'name' => $names[($i + $j) % 10] . ' ' . $surnames[intdiv($i, 10) % 10], 'email' => "p{$i}-{$j}@example.com"]);
    }
    foreach ($items as $it) {
        $copy('booking_items', $it, ['booking_id' => $id]);
    }
    foreach ($codes as $c) {
        $copy('booking_codes', $c, ['booking_id' => $id]);
    }
    foreach ($payments as $p) {
        $copy('payments', $p, ['booking_id' => $id, 'viva_order_code' => (string) (9000000000000000 + $i), 'viva_transaction_id' => null]);
    }
    if ($i % 7 === 0) {
        $pdo->prepare('INSERT INTO booking_tags (booking_id, tag) VALUES (?, ?)')->execute([$id, 'VIP']);
    }
    BookingSearch::refresh($id);
}
$pdo->commit();
printf("Seeded %d bookings in %.1fs\n", $count, microtime(true) - $t);

as_staff('admin');
$cases = [
    'Bookings, first page' => ['/admin/bookings', []],
    'Bookings, search a surname' => ['/admin/bookings', ['q' => 'karagianni']],
    'Bookings, search a ref' => ['/admin/bookings', ['q' => 'P004321']],
    'Bookings, status + tag filter' => ['/admin/bookings', ['status' => 'deposit_paid', 'tag' => 'VIP']],
    'Bookings, code filter, sorted by balance' => ['/admin/bookings', ['code' => 'ANNA', 'sort' => 'balance', 'dir' => 'desc']],
    'Bookings, last page' => ['/admin/bookings', ['page' => '50']],
    'Booking side panel' => ['/admin/bookings/' . $template['id'] . '/panel', []],
    'Event dashboard' => ['/admin/events/island-fest/dashboard', []],
    'Booker and code report' => ['/admin/reports/codes', []],
    'Admin dashboard' => ['/admin', []],
    'Export attendees (xlsx)' => ['/admin/bookings/export', ['type' => 'attendees']],
    'Export bookings (csv)' => ['/admin/bookings/export', ['type' => 'bookings', 'format' => 'csv']],
    'Export rooming list' => ['/admin/bookings/export', ['type' => 'rooming']],
];
$failed = false;
foreach ($cases as $label => [$path, $query]) {
    $start = microtime(true);
    $res = http('GET', $path, [], $query);
    $ms = (microtime(true) - $start) * 1000;
    $limit = str_contains($label, 'Export') ? 15000 : 1000;
    $ok = $res->status === 200 && $ms < $limit;
    $failed = $failed || !$ok;
    printf("%-45s %6.0f ms  %7.0f KB  %s\n", $label, $ms, strlen($res->body) / 1024, $ok ? 'ok' : 'SLOW or HTTP ' . $res->status);
}
$total = (int) Database::one('SELECT COUNT(*) AS n FROM bookings')['n'];
printf("Bookings in the database: %d; the list says %s\n", $total, preg_match('/(\d[\d.,]*)\s*(bookings|κρατήσεις)/u', http('GET', '/admin/bookings')->body, $m) ? $m[0] : '?');
remove_dir(TEST_TMP);
exit($failed ? 1 : 0);
