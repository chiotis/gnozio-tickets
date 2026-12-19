<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Crypto;
use App\Services\Privacy\SensitiveFields;
use App\Core\Database;
use App\Core\Lang;
use App\Services\Bookings\BookingSearch;
use App\Services\Forms\FormDefinition;
use App\Services\Pricing\Quote;

/** Bookings, their attendees, the price snapshot, drafts and quota usage. */
final class Booking
{
    /** Statuses that keep their quota for good. */
    public const CONSUMING = ['confirmed', 'deposit_paid', 'paid'];

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM bookings WHERE id = ?', [$id]);
    }

    public static function findByRef(string $ref): ?array
    {
        return Database::one('SELECT * FROM bookings WHERE ref = ?', [strtoupper($ref)]);
    }

    public static function eventSlug(array $booking): ?string
    {
        $row = Database::one('SELECT slug FROM events_index WHERE id = ?', [$booking['event_id']]);
        return $row !== null ? (string) $row['slug'] : null;
    }

    public static function event(array $booking): ?array
    {
        $slug = self::eventSlug($booking);
        return $slug !== null ? Event::find($slug) : null;
    }

    /**
     * The pass a booking is for, as the form version it was booked with defines it (label,
     * includes, excludes, dates). The pass's dates fall back to the current form, so dates
     * added to a form later also show on earlier bookings.
     */
    public static function package(array $booking): ?array
    {
        $slug = self::eventSlug($booking);
        $id = (string) ($booking['package_id'] ?? '');
        if ($slug === null || $id === '') {
            return null;
        }
        $package = EventForm::version($slug, (string) $booking['form_hash'])?->package($id);
        if ($package === null || empty($package['starts_on'])) {
            $current = EventForm::tryLoad($slug)?->package($id);
            if ($current !== null && !empty($current['starts_on'])) {
                $package = ($package ?? $current) + ['starts_on' => $current['starts_on'], 'ends_on' => $current['ends_on'] ?? null];
            }
        }
        return $package;
    }

    /** The dates a booking covers: its pass's own dates when set, else the event's. */
    public static function dates(?array $package, ?array $event): string
    {
        if (!empty($package['starts_on'])) {
            return format_days((string) $package['starts_on'], isset($package['ends_on']) ? (string) $package['ends_on'] : null);
        }
        return $event !== null ? format_date_range($event['starts_at'] ?? null, $event['ends_at'] ?? null, $event['timezone'] ?? null) : '';
    }

    /** A user's bookings, newest first, with the event title. */
    public static function forUser(int $userId): array
    {
        return Database::all(
            "SELECT b.*, e.slug AS event_slug, e.starts_at AS event_starts_at FROM bookings b LEFT JOIN events_index e ON e.id = b.event_id
             WHERE b.user_id = ? AND b.status <> 'expired' ORDER BY b.created_at DESC, b.id DESC",
            [$userId]
        );
    }

    public static function items(int $bookingId): array
    {
        return Database::all('SELECT * FROM booking_items WHERE booking_id = ? ORDER BY id', [$bookingId]);
    }

    public static function attendees(int $bookingId): array
    {
        return Database::all('SELECT * FROM attendees WHERE booking_id = ? ORDER BY position', [$bookingId]);
    }

    /** Places left per quota key for an event (null = unlimited). */
    public static function remaining(int $eventId, FormDefinition $form, ?string $now = null): array
    {
        $now ??= now_utc();
        $out = [];
        foreach ($form->quotas() as $key => $limit) {
            $used = (int) (Database::one(
                "SELECT COALESCE(SUM(q.quantity), 0) AS used FROM quota_usage q JOIN bookings b ON b.id = q.booking_id
                 WHERE q.event_id = ? AND q.key = ? AND (b.status IN ('confirmed', 'deposit_paid', 'paid')
                     OR (b.status = 'pending_payment' AND b.hold_expires_at > ?))",
                [$eventId, (string) $key, $now]
            )['used'] ?? 0);
            $out[(string) $key] = $limit === null ? null : max(0, (int) $limit - $used);
        }
        return $out;
    }

    /** A short reference without look-alike characters, e.g. "GT-7KQ3XM". */
    public static function newRef(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        do {
            $ref = 'GT-';
            for ($i = 0; $i < 6; $i++) {
                $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (self::findByRef($ref) !== null);
        return $ref;
    }

    /**
     * Store a booking in pending_payment with its attendees, line items, codes and quota hold.
     * The caller runs this inside a transaction after re-checking the quote.
     */
    public static function create(int $eventId, int $userId, FormDefinition $form, array $answers, Quote $quote): array
    {
        $now = now_utc();
        $ref = self::newRef();
        $hold = gmdate('Y-m-d\TH:i:s\Z', time() + 60 * max(5, (int) ($form->setting('hold_minutes') ?? 30)));
        $occupancy = $form->blockOfType('occupancy_select');
        $attendeesBlock = $form->blockOfType('attendees');
        $cards = $attendeesBlock !== null ? (array) ($answers[$attendeesBlock['id']] ?? []) : [];
        $consent = null;
        foreach ($form->fields() as $id => $f) {
            if (($f['type'] ?? '') === 'terms' && ($answers[$id] ?? null) === true) {
                $consent = $now;
            }
        }
        $stored = $answers;
        if ($attendeesBlock !== null) {
            unset($stored[$attendeesBlock['id']]); // attendees live in their own table
        }
        $stored = SensitiveFields::seal($stored, SensitiveFields::ids($form, 'booking'));
        $sensitiveCard = SensitiveFields::ids($form, 'attendee');
        Database::query(
            'INSERT INTO bookings (ref, event_id, user_id, status, package_id, occupancy_id, persons, currency, total_cents, due_now_cents,
                payment_mode, form_hash, answers_json, quote_json, tier_label, locale, consent_at, hold_expires_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ref, $eventId, $userId, 'pending_payment', $quote->packageId, $occupancy !== null ? ($answers[$occupancy['id']] ?? null) : null,
                $quote->persons, $quote->currency, $quote->totalCents, $quote->dueNowCents, $quote->paymentMode, $form->hash,
                json_encode($stored, JSON_UNESCAPED_UNICODE), json_encode(self::quoteSnapshot($quote), JSON_UNESCAPED_UNICODE),
                $quote->tier['label'] ?? null, Lang::locale(), $consent, $hold, $now, $now]
        );
        $bookingId = (int) Database::pdo()->lastInsertId();

        foreach (array_values($cards) as $i => $card) {
            $fields = self::attendeeColumns($form, $card);
            Database::query(
                'INSERT INTO attendees (booking_id, position, name, email, phone, birth_date, id_doc_number, answers_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$bookingId, $i + 1, $fields['name'], $fields['email'], $fields['phone'], $fields['birth_date'],
                    Crypto::encrypt($fields['id_doc']), json_encode(SensitiveFields::seal($fields['rest'], $sensitiveCard), JSON_UNESCAPED_UNICODE)]
            );
        }
        foreach ($quote->lines as $line) {
            Database::query(
                'INSERT INTO booking_items (booking_id, kind, ref_id, label, quantity, unit_cents, total_cents) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$bookingId, $line['kind'], $line['ref'], tr($line['label']), $line['quantity'], $line['unit_cents'], $line['total_cents']]
            );
        }
        foreach ($quote->codes as $c) {
            Database::query('INSERT INTO booking_codes (booking_id, code_id, code, booker, amount_cents) VALUES (?, ?, ?, ?, ?)',
                [$bookingId, $c['id'], $c['code'], $c['booker'], $c['amount_cents']]);
        }
        foreach ($quote->demands as $key => $qty) {
            if (array_key_exists($key, $form->quotas())) {
                Database::query('INSERT INTO quota_usage (booking_id, event_id, key, quantity) VALUES (?, ?, ?, ?)', [$bookingId, $eventId, $key, $qty]);
            }
        }
        BookingSearch::refresh($bookingId);
        return self::find($bookingId) ?? [];
    }

    /** Split an attendee card into the indexed columns and the rest of the answers. */
    private static function attendeeColumns(FormDefinition $form, array $card): array
    {
        $out = ['name' => null, 'email' => null, 'phone' => null, 'birth_date' => null, 'id_doc' => null, 'rest' => []];
        foreach ($card as $id => $value) {
            $type = $form->field('self.' . $id)['type'] ?? ($form->field((string) $id)['type'] ?? null);
            $column = match (true) {
                $type === 'id_document' => 'id_doc',
                $type === 'email' && $out['email'] === null => 'email',
                $type === 'phone' && $out['phone'] === null => 'phone',
                $type === 'date' && $id === 'birth_date' => 'birth_date',
                $type === 'text' && in_array($id, ['full_name', 'name'], true) => 'name',
                default => null,
            };
            if ($column !== null) {
                $out[$column] = (string) $value;
            } else {
                $out['rest'][$id] = $value;
            }
        }
        return $out;
    }

    public static function quoteSnapshot(Quote $q): array
    {
        return [
            'lines' => $q->lines, 'total_cents' => $q->totalCents, 'deposit_cents' => $q->depositCents,
            'due_now_cents' => $q->dueNowCents, 'balance_cents' => $q->balanceCents, 'payment_mode' => $q->paymentMode,
            'tier' => $q->tier, 'persons' => $q->persons, 'codes' => $q->codes, 'demands' => $q->demands,
        ];
    }

    // ---------------------------------------------------------------- who may see a booking

    private const GUEST_REFS_KEPT = 20;

    /** A guest's booking stays visible in the browser session that made it (docs/AUTH.md §3). */
    public static function rememberGuest(string $ref): void
    {
        $refs = array_values(array_diff((array) ($_SESSION['_guest_bookings'] ?? []), [$ref]));
        $refs[] = $ref;
        $_SESSION['_guest_bookings'] = array_slice($refs, -self::GUEST_REFS_KEPT);
    }

    /** Its buyer, staff, or the guest session that made it. */
    public static function canView(array $booking, ?array $user): bool
    {
        if ($user !== null && ((int) $booking['user_id'] === (int) $user['id'] || Auth::isStaff($user))) {
            return true;
        }
        return in_array($booking['ref'], (array) ($_SESSION['_guest_bookings'] ?? []), true);
    }

    // ---------------------------------------------------------------- drafts

    public static function draft(int $userId, int $eventId): ?array
    {
        $row = Database::one('SELECT answers_json, step FROM booking_drafts WHERE user_id = ? AND event_id = ?', [$userId, $eventId]);
        if ($row === null) {
            return null;
        }
        return ['answers' => json_decode((string) $row['answers_json'], true) ?: [], 'step' => $row['step']];
    }

    public static function saveDraft(FormDefinition $form, int $userId, int $eventId, array $answers, ?string $step): void
    {
        Database::query(
            'INSERT INTO booking_drafts (user_id, event_id, answers_json, step, updated_at) VALUES (?, ?, ?, ?, ?)
             ON CONFLICT (user_id, event_id) DO UPDATE SET answers_json = excluded.answers_json, step = excluded.step, updated_at = excluded.updated_at',
            [$userId, $eventId, json_encode(self::draftable($form, $answers), JSON_UNESCAPED_UNICODE), $step, now_utc()]
        );
    }

    /** Never keep ID numbers or other sensitive answers in drafts; the buyer types them again. */
    public static function draftable(FormDefinition $form, array $answers): array
    {
        $attendees = $form->blockOfType('attendees');
        foreach ($form->fields() as $key => $f) {
            if (($f['type'] ?? '') === 'id_document' || ($f['sensitive'] ?? false) === true) {
                if ($f['_scope'] === 'attendee' && $attendees !== null) {
                    foreach ((array) ($answers[$attendees['id']] ?? []) as $i => $card) {
                        unset($answers[$attendees['id']][$i][$f['id']]);
                    }
                } else {
                    unset($answers[$key]);
                }
            }
        }
        return $answers;
    }

    public static function deleteDraft(int $userId, int $eventId): void
    {
        Database::query('DELETE FROM booking_drafts WHERE user_id = ? AND event_id = ?', [$userId, $eventId]);
    }
}
