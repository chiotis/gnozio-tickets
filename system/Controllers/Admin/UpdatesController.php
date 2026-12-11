<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Update\ReleaseChecker;
use App\Services\Update\UpdateFailed;
use App\Services\Update\Updater;

/** Settings → System → Updates: check GitHub for a new release and apply it in one click. */
final class UpdatesController
{
    private const BACK = '/admin/settings?tab=system';

    public function check(Request $request): Response
    {
        $result = ReleaseChecker::forInstall()->check(true);
        if ($result['error'] !== null) {
            flash('error', t('updates.check_failed', ['error' => $result['error']]));
        } elseif ($result['latest'] !== null) {
            flash('success', t('updates.available', ['version' => $result['latest']['version']]));
        } else {
            flash('success', t('updates.up_to_date'));
        }
        return Response::redirect(self::BACK);
    }

    /** Superadmin only (see routes). Runs the whole update in this request, then redirects. */
    public function apply(Request $request): Response
    {
        $latest = ReleaseChecker::forInstall()->cached()['latest'] ?? null;
        if ($latest === null || $request->string('version') !== $latest['version']) {
            flash('error', t('updates.not_available'));
            return Response::redirect(self::BACK);
        }
        if ($latest['breaking'] && $request->string('confirm_breaking') !== '1') {
            flash('error', t('updates.confirm_breaking_required'));
            return Response::redirect(self::BACK);
        }

        $userId = (int) Auth::user()['id'];
        $from = APP_VERSION;
        try {
            (new Updater(BASE_PATH, STORAGE_PATH, Database::defaultPath(), $from))->run($latest);
            AuditLog::record($userId, 'system', $latest['version'], 'update', ['from' => $from, 'to' => $latest['version']], $request->ip());
            flash('success', t('updates.done', ['version' => $latest['version']]));
        } catch (UpdateFailed $e) {
            AuditLog::record($userId, 'system', $latest['version'], 'update_failed', ['from' => $from, 'error' => $e->getMessage()], $request->ip());
            flash('error', t($e->rolledBack ? 'updates.failed_rolled_back' : 'updates.failed', ['error' => $e->getMessage()]));
        }
        return Response::redirect(self::BACK);
    }

    /** Stable or beta channel. Switching asks GitHub again right away. */
    public function channel(Request $request): Response
    {
        $channel = $request->string('channel');
        if (!in_array($channel, ReleaseChecker::CHANNELS, true)) {
            return Response::redirect(self::BACK);
        }
        Setting::set('updates.channel', $channel);
        AuditLog::record((int) Auth::user()['id'], 'settings', 'updates', 'update', ['keys' => ['updates.channel'], 'channel' => $channel], $request->ip());
        ReleaseChecker::forInstall()->check(true);
        flash('success', t('updates.channel_saved', ['channel' => t('updates.channel.' . $channel)]));
        return Response::redirect(self::BACK);
    }

    /** Superadmin only: go back to a backup made before an earlier update. */
    public function restore(Request $request): Response
    {
        $name = $request->string('backup');
        $withDb = $request->string('with_database') === '1';
        if ($request->string('confirm') !== '1') {
            flash('error', t('backups.confirm_required'));
            return Response::redirect(self::BACK);
        }
        $userId = (int) Auth::user()['id'];
        $updater = new Updater(BASE_PATH, STORAGE_PATH, Database::defaultPath(), APP_VERSION);
        $plan = $updater->restorePlan($name);
        if ($plan === null) {
            flash('error', t('backups.not_found'));
            return Response::redirect(self::BACK);
        }
        $details = ['from' => APP_VERSION, 'to' => $plan['backup']['version'], 'backup' => $name, 'with_database' => $withDb];
        try {
            $updater->restore($name, $withDb);
            // The audit log is written after the swap: with the old database restored it must reopen.
            Database::set(null);
            AuditLog::record($userId, 'system', $plan['backup']['version'], 'restore', $details, $request->ip());
            flash('success', t('backups.done', ['version' => $plan['backup']['version']]));
        } catch (UpdateFailed $e) {
            Database::set(null);
            AuditLog::record($userId, 'system', $plan['backup']['version'], 'restore_failed', $details + ['error' => $e->getMessage()], $request->ip());
            flash('error', t($e->rolledBack ? 'backups.failed_rolled_back' : 'backups.failed', ['error' => $e->getMessage()]));
        }
        return Response::redirect(self::BACK);
    }
}
