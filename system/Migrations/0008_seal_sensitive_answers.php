<?php

declare(strict_types=1);

/**
 * Encrypt the answers of `sensitive: true` fields kept before M5 (ID numbers already had their own
 * encrypted column). Undone by decrypting them again, so an older program can read them.
 *
 * An invokable object, not an ['up', 'down'] array: the updater of an older version (which runs
 * the new migrations with its own Migrator) only knows "a PHP migration returns a callable".
 */
return new class {
    public function __invoke(PDO $pdo): void
    {
        $bookings = $pdo->query('SELECT id, event_id, form_hash, answers_json FROM bookings')->fetchAll(PDO::FETCH_ASSOC);
        $update = $pdo->prepare('UPDATE bookings SET answers_json = ? WHERE id = ?');
        $attendees = $pdo->prepare('SELECT id, answers_json FROM attendees WHERE booking_id = ?');
        $updateAttendee = $pdo->prepare('UPDATE attendees SET answers_json = ? WHERE id = ?');
        $slugs = $pdo->query('SELECT id, slug FROM events_index')->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($bookings as $b) {
            $slug = $slugs[$b['event_id']] ?? null;
            $form = $slug === null ? null
                : (App\Models\EventForm::version((string) $slug, (string) $b['form_hash']) ?? App\Services\Bookings\BookingFields::current((string) $slug));
            if ($form === null) {
                continue;
            }
            $ids = App\Services\Privacy\SensitiveFields::ids($form, 'booking');
            $answers = json_decode((string) $b['answers_json'], true) ?: [];
            $sealed = App\Services\Privacy\SensitiveFields::seal($answers, $ids);
            if ($sealed !== $answers) {
                $update->execute([json_encode($sealed, JSON_UNESCAPED_UNICODE), $b['id']]);
            }
            $ids = App\Services\Privacy\SensitiveFields::ids($form, 'attendee');
            if ($ids === []) {
                continue;
            }
            $attendees->execute([$b['id']]);
            foreach ($attendees->fetchAll(PDO::FETCH_ASSOC) as $a) {
                $answers = json_decode((string) $a['answers_json'], true) ?: [];
                $sealed = App\Services\Privacy\SensitiveFields::seal($answers, $ids);
                if ($sealed !== $answers) {
                    $updateAttendee->execute([json_encode($sealed, JSON_UNESCAPED_UNICODE), $a['id']]);
                }
            }
        }
    }

    public function down(PDO $pdo): void
    {
        $open = static function (string $json): ?string {
            $answers = json_decode($json, true);
            if (!is_array($answers)) {
                return null;
            }
            $changed = false;
            foreach ($answers as $id => $value) {
                if (is_array($value) && count($value) === 1 && is_string($value['$enc'] ?? null)) {
                    $plain = App\Core\Crypto::decrypt($value['$enc']);
                    $answers[$id] = $plain === null ? null : json_decode($plain, true);
                    $changed = true;
                }
            }
            return $changed ? json_encode($answers, JSON_UNESCAPED_UNICODE) : null;
        };
        foreach (['bookings', 'attendees'] as $table) {
            $update = $pdo->prepare("UPDATE {$table} SET answers_json = ? WHERE id = ?");
            foreach ($pdo->query("SELECT id, answers_json FROM {$table} WHERE answers_json LIKE '%\$enc%'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $json = $open((string) $row['answers_json']);
                if ($json !== null) {
                    $update->execute([$json, $row['id']]);
                }
            }
        }
    }
};
