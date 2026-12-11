<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class AuditLog
{
    public static function record(?int $userId, string $entity, ?string $entityId, string $action, array $diff = [], ?string $ip = null): void
    {
        Database::query(
            'INSERT INTO audit_log (user_id, entity, entity_id, action, diff_json, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$userId, $entity, $entityId, $action, $diff ? json_encode($diff, JSON_UNESCAPED_UNICODE) : null, $ip, now_utc()]
        );
    }
}
