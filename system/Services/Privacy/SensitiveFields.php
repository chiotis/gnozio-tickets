<?php

declare(strict_types=1);

namespace App\Services\Privacy;

use App\Core\Crypto;
use App\Services\Forms\FormDefinition;

/**
 * Answers of fields marked `sensitive: true` (and ID numbers outside the attendee card) are kept
 * encrypted inside answers_json as {"$enc": "v1:…"} (AES-256-GCM, App\Core\Crypto). Lists and
 * default exports show them masked; only admins reveal them, and every look is audited.
 * The attendee's ID number has its own encrypted column (attendees.id_doc_number).
 */
final class SensitiveFields
{
    public const MARK = '$enc';
    public const MASK = '••••';

    public static function isSensitive(array $field): bool
    {
        return ($field['sensitive'] ?? false) === true || ($field['type'] ?? '') === 'id_document';
    }

    /**
     * Ids of the sensitive fields of a scope: 'attendee' (card ids, without "self.") or 'booking'.
     * @return list<string>
     */
    public static function ids(FormDefinition $form, string $scope): array
    {
        $out = [];
        foreach ($form->fields() as $f) {
            if (self::isSensitive($f) && ($scope === 'attendee') === ($f['_scope'] === 'attendee')) {
                $out[] = (string) $f['id'];
            }
        }
        return $out;
    }

    /** Encrypt the given answers (already-sealed values are kept). */
    public static function seal(array $answers, array $ids): array
    {
        foreach ($ids as $id) {
            if (!array_key_exists($id, $answers) || $answers[$id] === null || $answers[$id] === '' || self::isSealed($answers[$id])) {
                continue;
            }
            $answers[$id] = [self::MARK => Crypto::encrypt(json_encode($answers[$id], JSON_UNESCAPED_UNICODE))];
        }
        return $answers;
    }

    /** Decrypt every sealed answer (unreadable ones become null). */
    public static function open(array $answers): array
    {
        foreach ($answers as $id => $value) {
            if (self::isSealed($value)) {
                try {
                    $plain = Crypto::decrypt((string) $value[self::MARK]);
                } catch (\Throwable) {
                    $plain = null;
                }
                $answers[$id] = $plain === null ? null : json_decode($plain, true);
            }
        }
        return $answers;
    }

    public static function isSealed(mixed $value): bool
    {
        return is_array($value) && count($value) === 1 && is_string($value[self::MARK] ?? null);
    }
}
