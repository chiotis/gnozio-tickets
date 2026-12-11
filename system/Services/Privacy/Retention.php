<?php

declare(strict_types=1);

namespace App\Services\Privacy;

use App\Core\Database;
use App\Core\Logger;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Setting;

/**
 * The retention rule (docs/PRODUCT_SPEC.md §8): N months after an event ends, the personal data
 * of its bookings is erased (Anonymiser::booking). N comes from the event (Details → Privacy) or
 * else from Settings → Privacy; empty means "keep". Runs once a day from the cron. Also removes
 * abandoned booking drafts and old webhook payloads, which hold personal data too.
 */
final class Retention
{
    public const DRAFT_DAYS = 90;
    public const WEBHOOK_DAYS = 180;

    /** Months to keep personal data after the event, or null to keep it. */
    public static function monthsFor(array $event): ?int
    {
        $months = $event['retention_months'] ?? null;
        if ($months === null || $months === '') {
            $months = Setting::get('privacy.retention_months');
        }
        return $months === null || $months === '' || (int) $months <= 0 ? null : (int) $months;
    }

    /** The moment after which an event's bookings are erased, or null. */
    public static function cutoff(array $event): ?string
    {
        $months = self::monthsFor($event);
        $end = $event['ends_at'] ?? null ?: ($event['starts_at'] ?? null);
        if ($months === null || !$end) {
            return null;
        }
        return gmdate('Y-m-d\TH:i:s\Z', (int) strtotime('+' . $months . ' months', (int) strtotime((string) $end)));
    }

    /** @return int bookings anonymised */
    public static function apply(?string $now = null): int
    {
        $now ??= now_utc();
        $total = 0;
        foreach (Event::all() as $event) {
            $cutoff = self::cutoff($event);
            if ($cutoff === null || $cutoff > $now) {
                continue;
            }
            $count = 0;
            foreach (Database::all('SELECT id FROM bookings WHERE event_id = ? AND anonymised_at IS NULL', [Event::id($event['slug'])]) as $row) {
                $count += Anonymiser::booking((int) $row['id']) ? 1 : 0;
            }
            if ($count > 0) {
                AuditLog::record(null, 'event', $event['slug'], 'retention_anonymised', ['bookings' => $count, 'months' => self::monthsFor($event)]);
                Logger::info('Retention: erased personal data of ' . $count . ' booking(s) of ' . $event['slug']);
            }
            $total += $count;
        }
        $days = static fn (int $n): string => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($now) - $n * 86400);
        Database::query('DELETE FROM booking_drafts WHERE updated_at < ?', [$days(self::DRAFT_DAYS)]);
        Database::query('DELETE FROM webhook_log WHERE created_at < ?', [$days(self::WEBHOOK_DAYS)]);
        Database::query('DELETE FROM login_attempts WHERE created_at < ?', [$days(30)]);
        return $total;
    }
}
