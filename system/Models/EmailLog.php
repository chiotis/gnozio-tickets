<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class EmailLog
{
    public static function recent(int $limit = 20): array
    {
        return Database::all('SELECT * FROM email_log ORDER BY id DESC LIMIT ' . max(1, $limit));
    }
}
