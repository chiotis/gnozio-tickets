<?php
/**
 * Settings → System → Backups: the copies made before each update, and a one-click way back.
 * @var list<array{backup:array, migrations:list<string>, reversible:bool, bookings_since:int, payments_since:int}> $restorePlans
 */
use App\Core\Auth;
use App\Core\View;

$isSuperadmin = Auth::hasRole('superadmin');
?>
<section class="mb-6 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
    <h2 class="text-base font-semibold text-gray-900"><?= e(t('backups.title')) ?></h2>
    <p class="mt-1 text-sm text-gray-600"><?= e(t('backups.help')) ?></p>
    <?php if ($restorePlans === []): ?>
        <p class="mt-4 text-sm text-gray-500"><?= e(t('backups.none')) ?></p>
    <?php else: ?>
        <ul class="mt-4 divide-y divide-gray-100 text-sm">
            <?php foreach ($restorePlans as $i => $plan): $b = $plan['backup']; ?>
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>
                        <span class="font-medium text-gray-900"><?= e(t('backups.version', ['version' => $b['version']])) ?></span>
                        <span class="text-gray-500">· <?= e(format_datetime($b['created_at'])) ?></span>
                        <?php if (!$b['has_db']): ?><span class="text-gray-500">· <?= e(t('backups.no_db')) ?></span><?php endif; ?>
                    </span>
                    <?php if ($isSuperadmin): ?>
                        <button type="button" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50" data-canvas-open="restore-<?= (int) $i ?>"><?= e(t('backups.restore')) ?></button>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php if ($isSuperadmin):
    foreach ($restorePlans as $i => $plan):
        $b = $plan['backup'];
        $dbForced = !$plan['reversible'];
        ob_start(); ?>
        <form method="post" action="<?= e(url('/admin/settings/updates/restore')) ?>" class="space-y-4 text-sm text-gray-800"
              data-busy="<?= e(t('backups.restoring')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="backup" value="<?= e($b['name']) ?>">
            <p><?= e(t('backups.intro', ['version' => $b['version'], 'time' => format_datetime($b['created_at'])])) ?></p>
            <?php if ($plan['migrations'] !== []): ?>
                <p><?= e($plan['reversible'] ? t('backups.migrations_undone', ['count' => count($plan['migrations'])]) : t('backups.migrations_irreversible')) ?></p>
            <?php endif; ?>
            <?php if ($b['has_db']): ?>
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="with_database" value="1" class="mt-0.5 h-4 w-4 rounded border-gray-300"<?= $dbForced ? ' checked required' : '' ?>>
                    <span>
                        <span class="font-medium"><?= e(t('backups.with_database')) ?></span>
                        <span class="block text-red-700"><?= e(t('backups.with_database_warning', ['bookings' => $plan['bookings_since'], 'payments' => $plan['payments_since']])) ?></span>
                    </span>
                </label>
            <?php elseif ($dbForced): ?>
                <p class="text-red-700"><?= e(t('backups.cannot_restore')) ?></p>
            <?php endif; ?>
            <label class="flex items-start gap-2">
                <input type="checkbox" name="confirm" value="1" required class="mt-0.5 h-4 w-4 rounded border-gray-300">
                <span><?= e(t('backups.confirm', ['version' => $b['version']])) ?></span>
            </label>
            <p class="text-xs text-gray-600"><?= e(t('backups.safety_note')) ?></p>
            <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 font-medium text-white hover:bg-gray-700"<?= $dbForced && !$b['has_db'] ? ' disabled' : '' ?>><?= e(t('backups.restore_to', ['version' => $b['version']])) ?></button>
        </form>
        <?php echo View::partial('offcanvas', ['id' => 'restore-' . $i, 'title' => t('backups.restore_title', ['version' => $b['version']]), 'body' => (string) ob_get_clean()]);
    endforeach;
endif; ?>
