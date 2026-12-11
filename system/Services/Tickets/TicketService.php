<?php

declare(strict_types=1);

namespace App\Services\Tickets;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Models\Booking;
use App\Models\Ticket;
use App\Services\Bookings\BookingFields;

/**
 * Issues, voids, reissues and renames QR tickets (docs/TICKETS_QR.md §2), and signs and checks
 * the QR payload "GT1:<event_id>:<code>:<signature>" so a scanner can reject forged codes offline.
 */
final class TicketService
{
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const SHORT_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const SIGNATURE_LENGTH = 16; // base32 chars = 80 bits of HMAC-SHA256

    /**
     * Issue the tickets a confirmed booking is owed and does not have yet. Idempotent: a
     * position that already has a ticket (valid or voided by staff) is left alone.
     * $force issues even when the form does not ask for tickets (staff "Issue tickets").
     * Never throws: a ticket problem must not undo a payment; it is logged, and the booking
     * page and the back office try again.
     * @return int tickets created
     */
    public static function issueFor(int $bookingId, bool $force = false): int
    {
        try {
            return self::issue($bookingId, $force);
        } catch (\Throwable $e) {
            Logger::error('Ticket issue failed', ['booking' => $bookingId, 'error' => $e->getMessage()]);
            return 0;
        }
    }

    private static function issue(int $bookingId, bool $force): int
    {
        return Database::immediate(static function () use ($bookingId, $force): int {
            $b = Booking::find($bookingId);
            if ($b === null || !in_array($b['status'], Booking::CONSUMING, true)) {
                return 0;
            }
            $form = BookingFields::form($b);
            if (!$force && ($form === null || !$form->issuesTickets())) {
                return 0;
            }
            $have = array_flip(array_map('intval', array_column(Database::all('SELECT position FROM tickets WHERE booking_id = ?', [$bookingId]), 'position')));
            $created = 0;
            $prefix = null;
            foreach (self::planned($b) as $p) {
                if (isset($have[$p['position']])) {
                    continue;
                }
                $prefix ??= self::prefix((int) $b['event_id']);
                self::insert($b, $p, $prefix, null);
                $created++;
            }
            return $created;
        });
    }

    /**
     * The tickets a booking should have: one per ticket bought (from the price snapshot, in
     * order) or one per attendee; the holder is the attendee in that position, else the buyer.
     * @return list<array{position:int, type_id:string, type_label:string, attendee_id:?int, holder_name:?string}>
     */
    public static function planned(array $b): array
    {
        $attendees = Booking::attendees((int) $b['id']);
        $byPosition = [];
        foreach ($attendees as $a) {
            $byPosition[(int) $a['position']] = $a;
        }
        $buyer = Database::one('SELECT name FROM users WHERE id = ?', [$b['user_id']]);
        $items = Booking::items((int) $b['id']);
        $types = [];
        foreach ($items as $item) {
            if ($item['kind'] === 'ticket') {
                for ($i = 0; $i < (int) $item['quantity']; $i++) {
                    $types[] = [(string) $item['ref_id'], (string) $item['label']];
                }
            }
        }
        if ($types === []) {
            $package = null;
            foreach ($items as $item) {
                if ($item['kind'] === 'package') {
                    $package = [(string) $item['ref_id'], (string) $item['label']];
                    break;
                }
            }
            $package ??= [(string) $b['package_id'], BookingFields::packageLabel($b)];
            $types = array_fill(0, max(1, (int) $b['persons']), $package);
        }
        $out = [];
        foreach ($types as $i => [$typeId, $label]) {
            $a = $byPosition[$i + 1] ?? null;
            $name = trim((string) ($a['name'] ?? ''));
            $out[] = [
                'position' => $i + 1,
                'type_id' => $typeId,
                'type_label' => $label,
                'attendee_id' => $a !== null ? (int) $a['id'] : null,
                'holder_name' => $name !== '' ? $name : (($buyer['name'] ?? '') !== '' ? (string) $buyer['name'] : null),
            ];
        }
        return $out;
    }

    /** Void every valid ticket of a booking (it was cancelled). @return int tickets voided */
    public static function voidForBooking(int $bookingId): int
    {
        return Database::query("UPDATE tickets SET status = 'void', voided_at = ? WHERE booking_id = ? AND status = 'valid'", [now_utc(), $bookingId])->rowCount();
    }

    public static function void(int $ticketId): bool
    {
        return Database::query("UPDATE tickets SET status = 'void', voided_at = ? WHERE id = ? AND status = 'valid'", [now_utc(), $ticketId])->rowCount() === 1;
    }

    /** Void a ticket and issue a new code in its place (lost or shared ticket). Returns the new ticket. */
    public static function reissue(int $ticketId): ?array
    {
        return Database::immediate(static function () use ($ticketId): ?array {
            $t = Ticket::find($ticketId);
            if ($t === null || $t['status'] !== 'valid') {
                return null;
            }
            $b = Booking::find((int) $t['booking_id']);
            if ($b === null || !in_array($b['status'], Booking::CONSUMING, true)) {
                return null;
            }
            self::void($ticketId);
            $id = self::insert($b, [
                'position' => (int) $t['position'], 'type_id' => (string) $t['type_id'], 'type_label' => (string) $t['type_label'],
                'attendee_id' => $t['attendee_id'] !== null ? (int) $t['attendee_id'] : null, 'holder_name' => $t['holder_name'],
            ], self::prefix((int) $b['event_id']), $ticketId);
            return Ticket::find($id);
        });
    }

    /** Put a ticket in another name (transfer). */
    public static function rename(int $ticketId, string $name): bool
    {
        $name = trim(mb_substr($name, 0, 120));
        return $name !== '' && Database::query("UPDATE tickets SET holder_name = ? WHERE id = ? AND status = 'valid'", [$name, $ticketId])->rowCount() === 1;
    }

    // ---------------------------------------------------------------- codes and the QR payload

    /** The text inside the QR code. */
    public static function payload(array $ticket): string
    {
        $body = 'GT1:' . (int) $ticket['event_id'] . ':' . $ticket['code'];
        return $body . ':' . self::signature($body);
    }

    /**
     * Check a scanned payload's format and signature (no database): returns event id and
     * ticket code, or null for anything forged, damaged or not ours.
     * @return array{event_id:int, code:string}|null
     */
    public static function verify(string $payload): ?array
    {
        if (!preg_match('/^GT1:(\d{1,10}):([A-Z2-7]{26}):([A-Z2-7]{' . self::SIGNATURE_LENGTH . '})$/', trim($payload), $m)) {
            return null;
        }
        if (!hash_equals(self::signature('GT1:' . $m[1] . ':' . $m[2]), $m[3])) {
            return null;
        }
        return ['event_id' => (int) $m[1], 'code' => $m[2]];
    }

    /** A random 128-bit code in base32 (26 characters, A–Z and 2–7). */
    public static function newCode(): string
    {
        return self::base32(random_bytes(16));
    }

    /** "IDF27" from "island-dance-festival-2027": word initials (up to 4) and a year's last two digits. */
    public static function prefixFor(string $slug): string
    {
        $out = '';
        $year = '';
        foreach (preg_split('/[^a-z0-9]+/', strtolower($slug)) ?: [] as $word) {
            if (preg_match('/^(19|20)(\d{2})$/', $word, $m)) {
                $year = $m[2];
            } elseif ($word !== '' && ctype_alpha($word[0]) && strlen($out) < 4) {
                $out .= strtoupper($word[0]);
            }
        }
        return ($out !== '' ? $out : 'GT') . $year;
    }

    private static function prefix(int $eventId): string
    {
        $row = Database::one('SELECT slug FROM events_index WHERE id = ?', [$eventId]);
        return self::prefixFor((string) ($row['slug'] ?? ''));
    }

    private static function insert(array $b, array $p, string $prefix, ?int $replaces): int
    {
        do {
            $short = $prefix . '-T-';
            for ($i = 0; $i < 4; $i++) {
                $short .= self::SHORT_ALPHABET[random_int(0, strlen(self::SHORT_ALPHABET) - 1)];
            }
        } while (Database::one('SELECT 1 AS x FROM tickets WHERE short_code = ?', [$short]) !== null);
        Database::query(
            'INSERT INTO tickets (booking_id, event_id, attendee_id, position, type_id, type_label, holder_name, code, short_code, status, replaces_id, issued_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$b['id'], $b['event_id'], $p['attendee_id'], $p['position'], $p['type_id'], $p['type_label'], $p['holder_name'],
                self::newCode(), $short, 'valid', $replaces, now_utc()]
        );
        return (int) Database::pdo()->lastInsertId();
    }

    private static function signature(string $body): string
    {
        $secret = base64_decode((string) Config::get('app.key', ''), true) ?: (string) Config::get('app.key', '');
        if ($secret === '') {
            throw new \RuntimeException('app.key is missing from storage/config.local.php');
        }
        $key = hash_hkdf('sha256', $secret, 32, 'gnozio-tickets qr v1');
        return substr(self::base32(hash_hmac('sha256', $body, $key, true)), 0, self::SIGNATURE_LENGTH);
    }

    private static function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::BASE32[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }
}
