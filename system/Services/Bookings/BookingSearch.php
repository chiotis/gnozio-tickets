<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Core\Database;
use PDO;

/**
 * The search text of a booking (bookings.search_text): ref, buyer, attendees, codes and payment
 * references in one lower-case, accent-free string, so "papadopoulou", "ΠΑΠΑΔΟΠΟΥΛΟΥ" and
 * "Παπαδοπούλου" all find the same booking with a plain LIKE. Refreshed whenever one of those
 * changes. (FTS5 is not available on every shared host, and LIKE over 5,000 rows is fast.)
 */
final class BookingSearch
{
    public static function refresh(int $bookingId, ?PDO $pdo = null): void
    {
        $pdo ??= Database::pdo();
        $one = static function (string $sql) use ($pdo, $bookingId): array {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$bookingId]);
            return $stmt->fetchAll(PDO::FETCH_NUM);
        };
        $parts = [];
        foreach ([
            'SELECT b.ref, u.name, u.email, u.phone FROM bookings b LEFT JOIN users u ON u.id = b.user_id WHERE b.id = ?',
            'SELECT name, email, phone FROM attendees WHERE booking_id = ?',
            'SELECT code, booker FROM booking_codes WHERE booking_id = ?',
            'SELECT viva_order_code, viva_transaction_id, reference FROM payments WHERE booking_id = ?',
        ] as $sql) {
            foreach ($one($sql) as $row) {
                foreach ($row as $value) {
                    if ($value !== null && $value !== '') {
                        $parts[] = (string) $value;
                    }
                }
            }
        }
        $stmt = $pdo->prepare('UPDATE bookings SET search_text = ? WHERE id = ?');
        $stmt->execute([self::normalise(implode(' ', $parts)), $bookingId]);
    }

    /** Lower case, no accents, final sigma as sigma, phone spacing kept as typed. */
    public static function normalise(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, [
            'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω', 'ς' => 'σ',
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss',
        ]);
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** A LIKE pattern for the search box, with % and _ taken literally (ESCAPE '\'). */
    public static function pattern(string $query): string
    {
        return '%' . addcslashes(self::normalise($query), '%_\\') . '%';
    }
}
