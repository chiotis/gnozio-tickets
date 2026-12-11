<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Services\Privacy\SensitiveFields;
use App\Core\Database;
use App\Services\Forms\FormDefinition;

/**
 * The exports of docs/ADMIN_BOOKINGS.md §5 as plain tables (header, rows, column types) that
 * XlsxWriter or CsvWriter turn into files. Labels are in the staff member's language.
 *
 * The main export is one row per person, booking ref first (client decision, 2026-12-11).
 * Sensitive fields (ID number, date of birth) only when the caller allows them.
 */
final class BookingExport
{
    public const TYPES = ['attendees', 'bookings', 'rooming', 'addons', 'payments'];

    /** @return array{header: list<string>, rows: list<list<scalar|null>>, types: list<string>} */
    public static function build(string $type, BookingQuery $query, bool $sensitive): array
    {
        if (in_array($type, ['rooming', 'addons'], true) && $query->status === []) {
            $query = clone $query;
            $query->status = BookingQuery::SOLD; // the hotel and operators only get real bookings
        }
        $bookings = $query->rows(5000, 0);
        return match ($type) {
            'bookings' => self::bookings($bookings),
            'rooming' => self::rooming($bookings),
            'addons' => self::addons($bookings, $query->addon),
            'payments' => self::payments($bookings),
            default => self::attendees($bookings, $sensitive),
        };
    }

    /** One row per person: ref first, the person, then the booking's columns. */
    public static function attendees(array $bookings, bool $sensitive): array
    {
        [$attendeeFields, $bookingFields] = self::fieldsOf($bookings, $sensitive);
        $multiEvent = count(array_unique(array_column($bookings, 'event_id'))) > 1;
        $header = [t('bookings.ref'), '#', t('bookings.att.name'), 'Email', t('bookings.att.phone')];
        $types = ['string', 'int', 'string', 'string', 'string'];
        if ($sensitive) {
            array_push($header, t('bookings.att.birth_date'), t('bookings.att.id_number'));
            array_push($types, 'string', 'string');
        }
        foreach ($attendeeFields as $f) {
            $header[] = tr($f['label'] ?? $f['id']);
            $types[] = 'string';
        }
        array_push($header, t('bookings.col.addons'), t('bookings.col.buyer'), t('bookings.buyer_email'), t('bookings.buyer_phone'));
        array_push($types, 'string', 'string', 'string', 'string');
        if ($multiEvent) {
            $header[] = t('bookings.col.event');
            $types[] = 'string';
        }
        array_push($header, t('bookings.col.package'), t('bookings.col.room'));
        array_push($types, 'string', 'string');
        foreach ($bookingFields as $f) {
            $header[] = tr($f['label'] ?? $f['id']);
            $types[] = 'string';
        }
        array_push($header, t('bookings.booking_addons'), t('bookings.col.code'), t('bookings.col.booker'), t('bookings.col.persons'),
            t('bookings.col.total'), t('bookings.col.paid'), t('bookings.col.balance'), t('bookings.col.status'), t('bookings.col.created'), t('bookings.col.tags'));
        array_push($types, 'string', 'string', 'string', 'int', 'money', 'money', 'money', 'string', 'string', 'string');

        $rows = [];
        foreach ($bookings as $b) {
            $attendees = Database::all('SELECT * FROM attendees WHERE booking_id = ? ORDER BY position', [$b['id']]) ?: [null];
            $answers = BookingFields::bookingAnswers($b, $sensitive);
            $bookingAddons = self::bookingLevelAddons($b);
            foreach ($attendees as $a) {
                $row = [$b['ref'], $a !== null ? (int) $a['position'] : null, $a['name'] ?? '', $a['email'] ?? '', $a['phone'] ?? ''];
                if ($sensitive) {
                    array_push($row, $a['birth_date'] ?? '', $a !== null ? BookingFields::idNumber($a) : '');
                }
                $personAnswers = $a !== null ? BookingFields::attendeeAnswers($b, $a, $sensitive) : [];
                foreach (array_keys($attendeeFields) as $id) {
                    $row[] = $personAnswers[$id]['value'] ?? '';
                }
                $row[] = $a !== null ? implode(', ', BookingFields::attendeeAddons($b, $a)) : '';
                array_push($row, $b['buyer_name'] ?? '', $b['buyer_email'] ?? '', $b['buyer_phone'] ?? '');
                if ($multiEvent) {
                    $row[] = $b['event_title'] ?? '';
                }
                array_push($row, BookingFields::packageLabel($b), BookingFields::occupancyLabel($b));
                foreach (array_keys($bookingFields) as $id) {
                    $row[] = $answers[$id]['value'] ?? '';
                }
                array_push($row, $bookingAddons, (string) $b['codes'], (string) $b['bookers'], (int) $b['persons'], (int) $b['total_cents'],
                    (int) $b['paid_cents'], max(0, (int) $b['total_cents'] - (int) $b['paid_cents']), t('bookings.status.' . $b['status']),
                    format_datetime($b['created_at']), (string) $b['tags']);
                $rows[] = $row;
            }
        }
        return ['header' => $header, 'rows' => $rows, 'types' => $types];
    }

    /** One row per booking. */
    public static function bookings(array $bookings): array
    {
        [, $bookingFields] = self::fieldsOf($bookings);
        $header = [t('bookings.ref'), t('bookings.col.created'), t('bookings.col.event'), t('bookings.col.buyer'), t('bookings.buyer_email'), t('bookings.buyer_phone'),
            t('bookings.col.package'), t('bookings.col.room')];
        $types = array_fill(0, count($header), 'string');
        foreach ($bookingFields as $f) {
            $header[] = tr($f['label'] ?? $f['id']);
            $types[] = 'string';
        }
        array_push($header, t('bookings.col.persons'), t('bookings.attendees'), t('bookings.col.addons'), t('bookings.col.code'), t('bookings.col.booker'),
            t('bookings.tier'), t('bookings.payment_mode'), t('bookings.col.total'), t('bookings.col.paid'), t('bookings.col.balance'), t('bookings.col.status'), t('bookings.col.tags'));
        array_push($types, 'int', 'string', 'string', 'string', 'string', 'string', 'string', 'money', 'money', 'money', 'string', 'string');
        $rows = [];
        foreach ($bookings as $b) {
            $answers = BookingFields::bookingAnswers($b);
            $row = [$b['ref'], format_datetime($b['created_at']), $b['event_title'] ?? '', $b['buyer_name'] ?? '', $b['buyer_email'] ?? '', $b['buyer_phone'] ?? '',
                BookingFields::packageLabel($b), BookingFields::occupancyLabel($b)];
            foreach (array_keys($bookingFields) as $id) {
                $row[] = $answers[$id]['value'] ?? '';
            }
            $addons = implode(', ', array_map(static fn ($a) => $a['label'] . ($a['quantity'] > 1 ? ' ×' . $a['quantity'] : ''), BookingFields::addons((int) $b['id'])));
            array_push($row, (int) $b['persons'], (string) $b['attendee_names'], $addons, (string) $b['codes'], (string) $b['bookers'], (string) $b['tier_label'],
                t('bookings.mode.' . $b['payment_mode']), (int) $b['total_cents'], (int) $b['paid_cents'], max(0, (int) $b['total_cents'] - (int) $b['paid_cents']),
                t('bookings.status.' . $b['status']), (string) $b['tags']);
            $rows[] = $row;
        }
        return ['header' => $header, 'rows' => $rows, 'types' => $types];
    }

    /** One row per room: the people together, bed preference and sharing requests. */
    public static function rooming(array $bookings): array
    {
        $bookings = array_values(array_filter($bookings, static fn ($b) => ($b['occupancy_id'] ?? '') !== ''));
        [, $bookingFields] = self::fieldsOf($bookings);
        $maxGuests = max(1, ...array_map(static fn ($b) => (int) $b['persons'], $bookings ?: [['persons' => 1]]));
        $header = [t('bookings.ref'), t('bookings.col.room'), t('bookings.col.persons')];
        $types = ['string', 'string', 'int'];
        for ($i = 1; $i <= $maxGuests; $i++) {
            $header[] = t('bookings.guest_n', ['n' => $i]);
            $types[] = 'string';
        }
        foreach ($bookingFields as $f) {
            $header[] = tr($f['label'] ?? $f['id']);
            $types[] = 'string';
        }
        array_push($header, t('bookings.col.package'), t('bookings.nights'), t('bookings.col.buyer'), t('bookings.buyer_phone'), t('bookings.col.status'));
        array_push($types, 'string', 'int', 'string', 'string', 'string');
        usort($bookings, static fn ($a, $b) => [$a['occupancy_id'], $a['ref']] <=> [$b['occupancy_id'], $b['ref']]);
        $rows = [];
        foreach ($bookings as $b) {
            $names = array_column(Database::all('SELECT name FROM attendees WHERE booking_id = ? ORDER BY position', [$b['id']]), 'name');
            $row = [$b['ref'], BookingFields::occupancyLabel($b), (int) $b['persons']];
            for ($i = 0; $i < $maxGuests; $i++) {
                $row[] = (string) ($names[$i] ?? '');
            }
            $answers = BookingFields::bookingAnswers($b);
            foreach (array_keys($bookingFields) as $id) {
                $row[] = $answers[$id]['value'] ?? '';
            }
            $package = BookingFields::form($b)?->package((string) $b['package_id']);
            array_push($row, BookingFields::packageLabel($b), isset($package['nights']) ? (int) $package['nights'] : null,
                $b['buyer_name'] ?? '', $b['buyer_phone'] ?? '', t('bookings.status.' . $b['status']));
            $rows[] = $row;
        }
        return ['header' => $header, 'rows' => $rows, 'types' => $types];
    }

    /** One row per person (or booking) who took an add-on. */
    public static function addons(array $bookings, string $only = ''): array
    {
        $header = [t('bookings.addon'), t('bookings.ref'), t('bookings.att.name'), 'Email', t('bookings.att.phone'), t('bookings.quantity'), t('bookings.col.package'), t('bookings.col.status')];
        $types = ['string', 'string', 'string', 'string', 'string', 'int', 'string', 'string'];
        $rows = [];
        foreach ($bookings as $b) {
            $form = BookingFields::form($b);
            if ($form === null) {
                continue;
            }
            $attendees = Database::all('SELECT * FROM attendees WHERE booking_id = ? ORDER BY position', [$b['id']]);
            foreach ($form->blocksOfType('addon') as $addon) {
                $id = (string) $addon['id'];
                if ($only !== '' && $only !== $id) {
                    continue;
                }
                $label = tr($addon['label'] ?? $id);
                $quantity = static fn (mixed $v): int => ($addon['input'] ?? 'yes_no') === 'quantity' ? max(0, (int) $v) : ($v === 'yes' ? 1 : 0);
                if (($addon['per'] ?? 'booking') === 'person') {
                    foreach ($attendees as $a) {
                        $qty = $quantity((json_decode((string) $a['answers_json'], true) ?: [])[$id] ?? null);
                        if ($qty > 0) {
                            $rows[] = [$label, $b['ref'], (string) $a['name'], (string) $a['email'], (string) $a['phone'], $qty, BookingFields::packageLabel($b), t('bookings.status.' . $b['status'])];
                        }
                    }
                } else {
                    $qty = $quantity((json_decode((string) $b['answers_json'], true) ?: [])[$id] ?? null);
                    if ($qty > 0) {
                        $rows[] = [$label, $b['ref'], (string) $b['buyer_name'], (string) $b['buyer_email'], (string) $b['buyer_phone'], $qty, BookingFields::packageLabel($b), t('bookings.status.' . $b['status'])];
                    }
                }
            }
        }
        usort($rows, static fn ($x, $y) => [$x[0], $x[1]] <=> [$y[0], $y[1]]);
        return ['header' => $header, 'rows' => $rows, 'types' => $types];
    }

    /** One row per payment, for reconciliation with Viva and the bank. */
    public static function payments(array $bookings): array
    {
        $header = [t('bookings.ref'), t('bookings.pay.date'), t('bookings.pay.kind'), t('bookings.pay.method'), t('bookings.col.status'), t('bookings.pay.amount'),
            t('bookings.pay.currency'), t('bookings.pay.order_code'), t('bookings.pay.transaction'), t('bookings.pay.reference'), t('bookings.pay.recorded_by'), t('bookings.pay.note'), t('bookings.col.buyer')];
        $types = ['string', 'string', 'string', 'string', 'string', 'money', 'string', 'string', 'string', 'string', 'string', 'string', 'string'];
        $ids = array_map('intval', array_column($bookings, 'id'));
        $byId = array_column($bookings, null, 'id');
        $rows = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $payments = Database::all('SELECT p.*, u.name AS recorded_name FROM payments p LEFT JOIN users u ON u.id = p.recorded_by
                WHERE p.booking_id IN (' . BookingQuery::marks($chunk) . ') ORDER BY COALESCE(p.paid_at, p.created_at), p.id', $chunk);
            foreach ($payments as $p) {
                $b = $byId[$p['booking_id']];
                $rows[] = [$b['ref'], format_datetime($p['paid_at'] ?: $p['created_at']), t('bookings.pay.kind.' . $p['kind']), t('bookings.pay.method.' . $p['method']),
                    t('bookings.pay.status.' . $p['status']), (int) $p['amount_cents'], (string) $p['currency'], (string) $p['viva_order_code'],
                    (string) $p['viva_transaction_id'], (string) $p['reference'], (string) $p['recorded_name'], (string) $p['note'], (string) $b['buyer_name']];
            }
        }
        return ['header' => $header, 'rows' => $rows, 'types' => $types];
    }

    /** The descriptive attendee and booking fields of every form involved, by id. @return array{0: array, 1: array} */
    /** Answer columns of the forms these bookings used; sensitive fields only with $sensitive. */
    private static function fieldsOf(array $bookings, bool $sensitive = false): array
    {
        $attendee = [];
        $booking = [];
        $seen = [];
        foreach ($bookings as $b) {
            $key = $b['event_id'] . '@' . $b['form_hash'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $form = BookingFields::form($b);
            if (!$form instanceof FormDefinition) {
                continue;
            }
            $keep = static fn (array $f): bool => $sensitive || !SensitiveFields::isSensitive($f);
            $attendee += array_filter(BookingFields::attendeeFields($form), $keep);
            $booking += array_filter(BookingFields::bookingFields($form), $keep);
        }
        return [$attendee, $booking];
    }

    /** Add-ons the booking took as a whole (per-booking add-ons), as text. */
    private static function bookingLevelAddons(array $b): string
    {
        $form = BookingFields::form($b);
        $perPerson = $form !== null ? BookingFields::personAddons($form) : [];
        $out = [];
        foreach (BookingFields::addons((int) $b['id']) as $a) {
            if (!isset($perPerson[$a['id']])) {
                $out[] = $a['label'] . ($a['quantity'] > 1 ? ' ×' . $a['quantity'] : '');
            }
        }
        return implode(', ', $out);
    }
}
