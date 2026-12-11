<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Services\Update\ReleaseChecker;
use App\Services\Update\UpdateFailed;
use App\Services\Update\Updater;

/** Settings → System → Updates: check GitHub for a new release and apply it in one click. */
final class UpdatesController
{
    private const BACK = '/admin/settings?tab=system';

    public function check(Request $request): Response
    {
        $result = (new ReleaseChecker(STORAGE_PATH))->check(true);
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
        $latest = (new ReleaseChecker(STORAGE_PATH))->cached()['latest'] ?? null;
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
}
