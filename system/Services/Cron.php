<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Models\Setting;
use App\Services\Payments\PaymentService;
use App\Services\Privacy\Retention;
use App\Services\Update\ReleaseChecker;

/**
 * Everything `bin/console cron` does (docs/ARCHITECTURE.md §5): the payment housekeeping every
 * run, and once a day the update check (real cron only, so no page waits for GitHub) and the
 * retention clean-up of personal data.
 */
final class Cron
{
    /** @return array<string,int> counts of what was done */
    public static function run(string $source = 'cli'): array
    {
        $out = PaymentService::cron($source);
        if ($source === 'cli') {
            try {
                // Asks GitHub only when the cached answer is over a day old.
                $out['update_check'] = ReleaseChecker::forInstall()->dailyCheck() ? 1 : 0;
            } catch (\Throwable $e) {
                Logger::error('Daily update check failed', ['error' => $e->getMessage()]);
            }
        }
        $last = (string) Setting::get('cron.last_retention', '');
        if ($last === '' || strtotime($last) < time() - 86400) {
            Setting::set('cron.last_retention', now_utc());
            try {
                $out['anonymised'] = Retention::apply();
            } catch (\Throwable $e) {
                Logger::error('Retention clean-up failed', ['error' => $e->getMessage()]);
            }
        }
        return $out;
    }
}
