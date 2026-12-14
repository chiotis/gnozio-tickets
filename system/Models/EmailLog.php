<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class EmailLog
{
    public static function recent(int $limit = 20): array
    {
        return Database::all('SELECT id, booking_id, "to", subject, template, status, error, created_at, html IS NOT NULL AS has_html
            FROM email_log ORDER BY id DESC LIMIT ' . max(1, $limit));
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM email_log WHERE id = ?', [$id]);
    }
}
