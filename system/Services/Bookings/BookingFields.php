<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Core\Crypto;
use App\Services\Privacy\SensitiveFields;
use App\Core\Database;
use App\Models\EventForm;
use App\Services\Forms\FormDefinition;

/**
 * Reads a booking's answers through the form it was made with: labels for packages, rooms and
 * options, the answers staff may edit, and add-ons per person. Forms are cached per request.
 */
final class BookingFields
{
    /** Field types that only describe a booking (never price it), so staff may edit them inline. */
    public const EDITABLE = ['text', 'textarea', 'select', 'radio', 'email', 'phone', 'date'];

    /** Attendee answers kept in their own columns. */
    public const ATTENDEE_COLUMNS = ['full_name', 'name', 'email', 'phone', 'birth_date', 'id_document'];

    /** @var array<string, ?FormDefinition> */
    private static array $forms = [];
    /** @var array<int, ?string> */
    private static array $slugs = [];

    public static function reset(): void
    {
        self::$forms = [];
        self::$slugs = [];
    }

    public static function slug(int $eventId): ?string
    {
        if (!array_key_exists($eventId, self::$slugs)) {
            $row = Database::one('SELECT slug FROM events_index WHERE id = ?', [$eventId]);
            self::$slugs[$eventId] = $row !== null ? (string) $row['slug'] : null;
        }
        return self::$slugs[$eventId];
    }

    /** The form a booking was made with, else the event's current form. */
    public static function form(array $booking): ?FormDefinition
    {
        $slug = self::slug((int) $booking['event_id']);
        if ($slug === null) {
            return null;
        }
        $key = $slug . '@' . $booking['form_hash'];
        if (!array_key_exists($key, self::$forms)) {
            self::$forms[$key] = EventForm::version($slug, (string) $booking['form_hash']) ?? self::current($slug);
        }
        return self::$forms[$key];
    }

    /** The event's current form (cached). */
    public static function current(string $slug): ?FormDefinition
    {
        $key = $slug . '@current';
        if (!array_key_exists($key, self::$forms)) {
            self::$forms[$key] = EventForm::tryLoad($slug);
        }
        return self::$forms[$key];
    }

    public static function packageLabel(array $booking): string
    {
        $form = self::form($booking);
        $p = $form?->package((string) $booking['package_id']);
        if ($p === null && ($block = $form?->ticketBlock()) !== null && $block['id'] === $booking['package_id']) {
            return t('tickets.tickets');
        }
        return $p !== null ? tr($p['label'] ?? $booking['package_id']) : (string) $booking['package_id'];
    }

    public static function occupancyLabel(array $booking): string
    {
        if (($booking['occupancy_id'] ?? null) === null || $booking['occupancy_id'] === '') {
            return '';
        }
        $form = self::form($booking);
        $block = $form?->blockOfType('occupancy_select');
        $options = $block !== null ? FormDefinition::options($block) : [];
        return isset($options[(string) $booking['occupancy_id']]) ? tr($options[(string) $booking['occupancy_id']]) : (string) $booking['occupancy_id'];
    }

    /**
     * Booking-level answers worth showing (room-sharing request, bed preference, ...): every
     * visible field that does not price the booking. [id => ['label', 'value', 'raw', 'field']]
     */
    public static function bookingAnswers(array $booking, bool $reveal = false): array
    {
        $form = self::form($booking);
        if ($form === null) {
            return [];
        }
        $answers = SensitiveFields::open(json_decode((string) $booking['answers_json'], true) ?: []);
        $out = [];
        foreach (self::bookingFields($form) as $id => $f) {
            if (!$form->isVisible($id, $answers)) {
                continue;
            }
            $out[$id] = self::answer($f, (string) $id, $answers[$id] ?? null, $reveal);
        }
        return $out;
    }

    /** One labelled answer; a sensitive one is masked unless $reveal. */
    private static function answer(array $f, string $id, mixed $raw, bool $reveal): array
    {
        $sensitive = SensitiveFields::isSensitive($f);
        if ($sensitive && !$reveal) {
            $masked = $raw === null || $raw === '' ? '' : SensitiveFields::MASK;
            return ['label' => tr($f['label'] ?? $id), 'value' => $masked, 'raw' => null, 'field' => $f, 'sensitive' => true];
        }
        return ['label' => tr($f['label'] ?? $id), 'value' => self::display($f, $raw), 'raw' => $raw, 'field' => $f, 'sensitive' => $sensitive];
    }

    /** Booking-level fields that describe (not price) a booking, by id. */
    public static function bookingFields(FormDefinition $form): array
    {
        return array_filter($form->fields(), static fn ($f) => $f['_scope'] !== 'attendee' && in_array($f['type'] ?? '', self::EDITABLE, true));
    }

    /** Attendee-card fields other than the indexed columns (t-shirt size, ...), by id. */
    public static function attendeeFields(FormDefinition $form): array
    {
        $out = [];
        foreach ($form->fields() as $f) {
            if ($f['_scope'] === 'attendee' && !in_array($f['id'], self::ATTENDEE_COLUMNS, true) && ($f['type'] ?? '') !== 'id_document') {
                $out[(string) $f['id']] = $f;
            }
        }
        return $out;
    }

    /** Per-person add-ons of the form, by id. */
    public static function personAddons(FormDefinition $form): array
    {
        $out = [];
        foreach ($form->blocksOfType('addon') as $a) {
            if (($a['per'] ?? 'booking') === 'person') {
                $out[(string) $a['id']] = $a;
            }
        }
        return $out;
    }

    /** Add-ons one attendee took, as "Label" or "Label ×2". @return list<string> */
    public static function attendeeAddons(array $booking, array $attendee): array
    {
        $form = self::form($booking);
        if ($form === null) {
            return [];
        }
        $answers = json_decode((string) $attendee['answers_json'], true) ?: [];
        $out = [];
        foreach (self::personAddons($form) as $id => $a) {
            $v = $answers[$id] ?? null;
            $qty = ($a['input'] ?? 'yes_no') === 'quantity' ? max(0, (int) $v) : ($v === 'yes' ? 1 : 0);
            if ($qty > 0) {
                $out[] = tr($a['label'] ?? $id) . ($qty > 1 ? ' ×' . $qty : '');
            }
        }
        return $out;
    }

    /** Add-ons of the whole booking with quantities, from the price snapshot. @return list<array{id:string,label:string,quantity:int}> */
    public static function addons(int $bookingId): array
    {
        $out = [];
        foreach (Database::all("SELECT ref_id, label, quantity FROM booking_items WHERE booking_id = ? AND kind = 'addon' ORDER BY id", [$bookingId]) as $row) {
            $out[] = ['id' => (string) $row['ref_id'], 'label' => (string) $row['label'], 'quantity' => (int) $row['quantity']];
        }
        return $out;
    }

    /** The other answers of an attendee card, labelled. [id => ['label', 'value', 'raw', 'field']] */
    public static function attendeeAnswers(array $booking, array $attendee, bool $reveal = false): array
    {
        $form = self::form($booking);
        $stored = json_decode((string) $attendee['answers_json'], true) ?: [];
        if ($form === null) {
            // Without the form we cannot tell what is sensitive: sealed answers stay masked.
            return array_map(static fn ($v) => SensitiveFields::isSealed($v)
                ? ['label' => '', 'value' => SensitiveFields::MASK, 'raw' => null, 'field' => [], 'sensitive' => true]
                : ['label' => '', 'value' => is_scalar($v) ? (string) $v : '', 'raw' => $v, 'field' => [], 'sensitive' => false], $stored);
        }
        $answers = SensitiveFields::open($stored);
        $out = [];
        foreach (self::attendeeFields($form) as $id => $f) {
            if (array_key_exists($id, $answers)) {
                $out[$id] = self::answer($f, (string) $id, $answers[$id], $reveal);
            }
        }
        return $out;
    }

    /** An answer as text: option ids become their labels. */
    public static function display(array $field, mixed $raw): string
    {
        if ($raw === null || $raw === '') {
            return '';
        }
        if (is_array($raw)) {
            return implode(', ', array_map(static fn ($v) => self::display($field, $v), $raw));
        }
        if (is_bool($raw)) {
            return $raw ? t('app.yes') : t('app.no');
        }
        $options = FormDefinition::options($field);
        return isset($options[(string) $raw]) ? tr($options[(string) $raw]) : (string) $raw;
    }

    /** The decrypted ID number of an attendee (only for staff who may see it). */
    public static function idNumber(array $attendee): string
    {
        $value = $attendee['id_doc_number'] ?? null;
        if ($value === null || $value === '') {
            return '';
        }
        try {
            return (string) Crypto::decrypt((string) $value);
        } catch (\Throwable) {
            return '';
        }
    }
}
