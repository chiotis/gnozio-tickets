<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Core\Clock;
use App\Core\Database;
use App\Models\Booking;
use App\Models\Ticket;
use App\Models\Event;

/**
 * The booker and code report (docs/ADMIN_BOOKINGS.md §6) and the event dashboard (§7).
 * Only bookings whose money is real count: confirmed, deposit paid, paid, conflict.
 */
final class BookingReport
{
    /**
     * One row per code (also unused ones) and one per booker.
     * @return array{codes: list<array>, bookers: list<array>}
     */
    public static function codes(?int $eventId): array
    {
        [$where, $params] = self::sold($eventId);
        $usage = Database::all(
            "SELECT UPPER(c.code) AS code, MAX(c.booker) AS booker, COUNT(DISTINCT b.id) AS bookings, SUM(b.persons) AS persons,
                SUM(b.total_cents) AS total, SUM(b.paid_cents) AS paid, SUM(MAX(b.total_cents - b.paid_cents, 0)) AS balance, SUM(c.amount_cents) AS discount
             FROM booking_codes c JOIN bookings b ON b.id = c.booking_id WHERE {$where} GROUP BY UPPER(c.code)",
            $params
        );
        $codes = [];
        foreach ($usage as $u) {
            $codes[$u['code']] = self::ints($u, ['bookings', 'persons', 'total', 'paid', 'balance', 'discount']);
        }
        $defined = $eventId === null ? Database::all('SELECT code, booker FROM discount_codes')
            : Database::all('SELECT code, booker FROM discount_codes WHERE event_id IS NULL OR event_id = ?', [$eventId]);
        foreach ($defined as $d) {
            $key = mb_strtoupper((string) $d['code']);
            $codes[$key] ??= ['code' => $key, 'booker' => $d['booker'], 'bookings' => 0, 'persons' => 0, 'total' => 0, 'paid' => 0, 'balance' => 0, 'discount' => 0];
            $codes[$key]['booker'] = $d['booker'] ?: $codes[$key]['booker'];
        }
        uasort($codes, static fn ($a, $b) => [$b['bookings'], $a['code']] <=> [$a['bookings'], $b['code']]);

        // A booking counts once per booker, even when it used two codes of the same booker.
        $bookers = Database::all(
            "SELECT x.booker AS booker, GROUP_CONCAT(DISTINCT x.codes) AS codes, COUNT(*) AS bookings, SUM(b.persons) AS persons, SUM(b.total_cents) AS total,
                SUM(b.paid_cents) AS paid, SUM(MAX(b.total_cents - b.paid_cents, 0)) AS balance, SUM(x.discount) AS discount
             FROM (SELECT booking_id, booker, GROUP_CONCAT(UPPER(code)) AS codes, SUM(amount_cents) AS discount FROM booking_codes
                   WHERE booker IS NOT NULL AND booker <> '' GROUP BY booking_id, booker COLLATE NOCASE) x
             JOIN bookings b ON b.id = x.booking_id WHERE {$where} GROUP BY x.booker COLLATE NOCASE ORDER BY bookings DESC, x.booker",
            $params
        );
        return ['codes' => array_values($codes), 'bookers' => array_map(static fn ($r) => self::ints($r, ['bookings', 'persons', 'total', 'paid', 'balance', 'discount']), $bookers)];
    }

    /** Everything the event dashboard shows. */
    public static function event(string $slug): array
    {
        $eventId = Event::id($slug);
        [$where, $params] = self::sold($eventId);
        $totals = self::ints(Database::one("SELECT COUNT(*) AS bookings, COALESCE(SUM(b.persons), 0) AS persons, COALESCE(SUM(b.total_cents), 0) AS total,
            COALESCE(SUM(b.paid_cents), 0) AS paid, COALESCE(SUM(MAX(b.total_cents - b.paid_cents, 0)), 0) AS balance FROM bookings b WHERE {$where}", $params) ?? [],
            ['bookings', 'persons', 'total', 'paid', 'balance']);
        $statuses = [];
        foreach (Database::all('SELECT status, COUNT(*) AS n FROM bookings WHERE event_id = ? GROUP BY status', [$eventId]) as $r) {
            $statuses[$r['status']] = (int) $r['n'];
        }
        $form = BookingFields::current($slug);
        $packages = [];
        foreach (Database::all("SELECT b.package_id, COUNT(*) AS bookings, SUM(b.persons) AS persons, SUM(b.total_cents) AS total, SUM(b.paid_cents) AS paid
            FROM bookings b WHERE {$where} GROUP BY b.package_id ORDER BY persons DESC", $params) as $r) {
            $packages[] = ['id' => $r['package_id'], 'label' => BookingFields::packageLabel(['package_id' => $r['package_id'], 'event_id' => $eventId, 'form_hash' => '']) ?: (string) $r['package_id']]
                + self::ints($r, ['bookings', 'persons', 'total', 'paid']);
        }
        $quotas = [];
        if ($form !== null) {
            $left = Booking::remaining($eventId, $form);
            foreach ($form->quotas() as $key => $limit) {
                if ($limit !== null) {
                    $type = str_starts_with((string) $key, '_ticket_') ? $form->ticketType(substr((string) $key, 8)) : null;
                    $quotas[] = ['key' => $type !== null ? tr($type['label'] ?? $key) : (string) $key, 'limit' => (int) $limit, 'used' => (int) $limit - (int) ($left[(string) $key] ?? 0)];
                }
            }
        }
        $tiers = [];
        if ($form !== null) {
            $at = Clock::now()->setTimezone($form->timezone());
            foreach ($form->availablePackages($at) as $id => $p) {
                $tier = $form->tier((string) $id, $at);
                if ($tier !== null) {
                    $tiers[] = ['label' => tr($p['label'] ?? $id), 'tier' => $tier, 'currency' => $form->currency(),
                        'change' => $tier['next'] !== null && $tier['until'] ? $form->date((string) $tier['until'], true)->modify('+1 second') : null];
                }
            }
        }
        // Ticket sales per type (sold bookings) and tickets issued (M7).
        $tickets = [];
        foreach (Database::all("SELECT i.ref_id, MAX(i.label) AS label, SUM(i.quantity) AS sold, SUM(i.total_cents) AS total FROM booking_items i
            JOIN bookings b ON b.id = i.booking_id WHERE {$where} AND i.kind = 'ticket' GROUP BY i.ref_id ORDER BY sold DESC", $params) as $r) {
            $type = $form?->ticketType((string) $r['ref_id']);
            $tickets[(string) $r['ref_id']] = ['label' => $type !== null ? tr($type['label'] ?? $r['ref_id']) : (string) $r['label'],
                'sold' => (int) $r['sold'], 'total' => (int) $r['total'], 'issued' => 0, 'limit' => isset($type['quantity']) ? (int) $type['quantity'] : null];
        }
        foreach (Ticket::salesByType($eventId) as $typeId => $s) {
            $tickets[$typeId] ??= ['label' => $s['label'], 'sold' => 0, 'total' => 0, 'issued' => 0, 'limit' => null];
            $tickets[$typeId]['issued'] = $s['count'];
        }
        $report = self::codes($eventId);
        return [
            'tickets' => array_values($tickets),
            'totals' => $totals, 'statuses' => $statuses, 'packages' => $packages, 'quotas' => $quotas, 'tiers' => $tiers,
            'days' => self::perDay($eventId, 30),
            'codes' => array_slice(array_values(array_filter($report['codes'], static fn ($c) => $c['bookings'] > 0)), 0, 5),
            'bookers' => array_slice($report['bookers'], 0, 5),
        ];
    }

    /** Sold bookings per local day for the last $days days: ['Y-m-d' => count]. */
    public static function perDay(int $eventId, int $days): array
    {
        $tz = new \DateTimeZone((string) config('app.timezone', 'Europe/Athens'));
        $today = Clock::now()->setTimezone($tz)->setTime(0, 0);
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $out[$today->modify("-{$i} days")->format('Y-m-d')] = 0;
        }
        $since = $today->modify('-' . ($days - 1) . ' days')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        [$where, $params] = self::sold($eventId);
        foreach (Database::all("SELECT b.created_at FROM bookings b WHERE {$where} AND b.created_at >= ?", [...$params, $since]) as $r) {
            $day = (new \DateTimeImmutable((string) $r['created_at']))->setTimezone($tz)->format('Y-m-d');
            if (isset($out[$day])) {
                $out[$day]++;
            }
        }
        return $out;
    }

    /** @return array{0: string, 1: array} */
    private static function sold(?int $eventId): array
    {
        $where = 'b.status IN (' . BookingQuery::marks(BookingQuery::SOLD) . ')';
        $params = BookingQuery::SOLD;
        if ($eventId !== null) {
            $where .= ' AND b.event_id = ?';
            $params[] = $eventId;
        }
        return [$where, $params];
    }

    private static function ints(array $row, array $keys): array
    {
        foreach ($keys as $k) {
            $row[$k] = (int) ($row[$k] ?? 0);
        }
        return $row;
    }
}
