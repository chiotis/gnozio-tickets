<?php
/**
 * Settings → System → Updates.
 * @var array{checked_at:int, latest:?array, error:?string} $updateCheck
 * @var list<string> $updateProblems  pre-flight problems for the available release
 * @var ?array $lastUpdate            outcome of the last update run
 */
use App\Core\Auth;
use App\Core\View;

$latest = $updateCheck['latest'];
$isSuperadmin = Auth::hasRole('superadmin');
$checkedAt = $updateCheck['checked_at'] ? format_datetime(gmdate('Y-m-d\TH:i:s\Z', (int) $updateCheck['checked_at'])) : '';
?>
<section class="mb-6 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-base font-semibold text-gray-900"><?= e(t('updates.title')) ?></h2>
            <p class="mt-1 text-sm text-gray-600"><?= e(t('updates.installed', ['version' => APP_VERSION])) ?></p>
        </div>
        <form method="post" action="<?= e(url('/admin/settings/updates/check')) ?>" data-busy="<?= e(t('updates.checking')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('updates.check_now')) ?></button>
        </form>
    </div>

    <?php if ($latest !== null): ?>
        <div class="mt-4 rounded-md border border-blue-200 bg-blue-50 p-4">
            <p class="text-sm font-medium text-blue-900"><?= e(t('updates.available', ['version' => $latest['version']])) ?></p>
            <p class="mt-1 text-sm text-blue-800">
                <button type="button" class="underline hover:text-blue-600" data-canvas-open="release-notes"><?= e(t('updates.whats_new')) ?></button>
            </p>
            <?php if ($updateProblems): ?>
                <div class="mt-3 text-sm text-gray-800">
                    <p class="font-medium"><?= e(t('updates.cannot_self_update')) ?></p>
                    <ul class="mt-1 list-disc pl-5">
                        <?php foreach ($updateProblems as $problem): ?><li><?= e($problem) ?></li><?php endforeach; ?>
                    </ul>
                    <p class="mt-2"><?= e(t('updates.manual_help')) ?></p>
                    <a href="<?= e($latest['zip_url']) ?>" class="mt-2 inline-block font-medium underline"><?= e(t('updates.download_zip')) ?></a>
                </div>
            <?php elseif ($isSuperadmin): ?>
                <form method="post" action="<?= e(url('/admin/settings/updates/apply')) ?>" class="mt-3 space-y-3"
                      data-confirm="<?= e(t('updates.confirm', ['version' => $latest['version']])) ?>"
                      data-busy="<?= e(t('updates.updating')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="version" value="<?= e($latest['version']) ?>">
                    <?php if ($latest['breaking']): ?>
                        <label class="flex items-start gap-2 text-sm text-gray-800">
                            <input type="checkbox" name="confirm_breaking" value="1" required class="mt-0.5 rounded border-gray-300">
                            <span><?= e(t('updates.breaking_confirm')) ?></span>
                        </label>
                    <?php endif; ?>
                    <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700"><?= e(t('updates.update_now', ['version' => $latest['version']])) ?></button>
                    <p class="text-xs text-gray-600"><?= e(t('updates.update_help')) ?></p>
                </form>
            <?php else: ?>
                <p class="mt-2 text-sm text-gray-700"><?= e(t('updates.superadmin_only')) ?></p>
            <?php endif; ?>
        </div>
        <?= View::partial('offcanvas', [
            'id' => 'release-notes',
            'title' => t('updates.notes_title', ['version' => $latest['version']]),
            'body' => '<div class="whitespace-pre-line text-sm text-gray-800">' . e($latest['notes'] !== '' ? $latest['notes'] : t('updates.no_notes')) . '</div>'
                . ($latest['url'] !== '' ? '<a class="mt-4 inline-block text-sm font-medium underline" href="' . e($latest['url']) . '" target="_blank" rel="noopener">GitHub</a>' : ''),
        ]) ?>
    <?php elseif ($updateCheck['error'] !== null): ?>
        <p class="mt-4 text-sm text-red-700"><?= e(t('updates.check_failed', ['error' => $updateCheck['error']])) ?></p>
    <?php elseif (($updateCheck['blocked'] ?? null) !== null): ?>
        <p class="mt-4 text-sm text-amber-800"><?= e(t('updates.blocked_' . $updateCheck['blocked']['reason'], ['version' => $updateCheck['blocked']['version'], 'need' => $updateCheck['blocked']['need'], 'php' => PHP_VERSION])) ?></p>
    <?php else: ?>
        <p class="mt-4 text-sm text-green-800"><?= e(t('updates.up_to_date')) ?></p>
    <?php endif; ?>

    <?php if ($isSuperadmin): ?>
        <form method="post" action="<?= e(url('/admin/settings/updates/channel')) ?>" class="mt-4 flex flex-wrap items-end gap-2">
            <?= csrf_field() ?>
            <div>
                <label for="update-channel" class="mb-1 block text-sm font-medium text-gray-700"><?= e(t('updates.channel')) ?></label>
                <select id="update-channel" name="channel" class="rounded-md border border-gray-300 px-3 py-2 text-sm">
                    <?php foreach (App\Services\Update\ReleaseChecker::CHANNELS as $ch): ?>
                        <option value="<?= e($ch) ?>"<?= $updateChannel === $ch ? ' selected' : '' ?>><?= e(t('updates.channel.' . $ch)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('app.save')) ?></button>
            <p class="w-full text-xs text-gray-500"><?= e(t('updates.channel_help')) ?></p>
        </form>
    <?php endif; ?>

    <p class="mt-4 text-xs text-gray-500">
        <?= $checkedAt !== '' ? e(t('updates.checked_at', ['time' => $checkedAt])) : '' ?>
        <?php if ($lastUpdate !== null): ?>
            · <?= e(t(($lastUpdate['action'] ?? 'update') === 'restore' ? ($lastUpdate['ok'] ? 'backups.last_ok' : 'backups.last_failed') : ($lastUpdate['ok'] ? 'updates.last_ok' : 'updates.last_failed'), [
                'from' => $lastUpdate['from'], 'to' => $lastUpdate['to'], 'time' => format_datetime($lastUpdate['finished_at']),
            ])) ?>
            <button type="button" class="underline hover:text-gray-700" data-canvas-open="update-log"><?= e(t('updates.show_log')) ?></button>
        <?php endif; ?>
    </p>
</section>
<?php if ($lastUpdate !== null):
    $logHtml = '<ol class="space-y-2 text-sm">';
    foreach ($lastUpdate['log'] as $entry) {
        $logHtml .= '<li class="border-b border-gray-100 pb-2"><span class="font-mono text-xs text-gray-500">' . e(format_datetime($entry['time'], 'H:i:s'))
            . '</span> <span class="font-medium ' . ($entry['step'] === 'failed' ? 'text-red-700' : 'text-gray-900') . '">' . e($entry['step']) . '</span>'
            . '<div class="text-gray-700 break-words">' . e($entry['message']) . '</div></li>';
    }
    $logHtml .= '</ol>';
    echo View::partial('offcanvas', ['id' => 'update-log', 'title' => t('updates.log_title'), 'body' => $logHtml]);
endif; ?>
