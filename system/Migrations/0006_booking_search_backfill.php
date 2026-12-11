<?php

declare(strict_types=1);

/** Fill bookings.search_text for bookings made before M4. */
return static function (PDO $pdo): void {
    $ids = $pdo->query('SELECT id FROM bookings')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        App\Services\Bookings\BookingSearch::refresh((int) $id, $pdo);
    }
};
