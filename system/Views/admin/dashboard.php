<?php $user = App\Core\Auth::user(); ?>
<div class="max-w-3xl space-y-6">
    <?php if (!empty($update)): ?>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            <span><?= e(t('updates.banner', ['version' => $update['version'], 'current' => APP_VERSION])) ?></span>
            <a href="<?= e(url('/admin/settings?tab=system')) ?>" class="font-medium underline hover:text-blue-700"><?= e(t('updates.banner_link')) ?></a>
        </div>
    <?php endif; ?>
    <p class="text-sm text-gray-600"><?= e(t('admin.dashboard_intro')) ?></p>
    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <dt class="text-xs font-medium uppercase tracking-wide text-gray-500"><?= e(t('settings.version')) ?></dt>
            <dd class="mt-1 text-lg font-semibold text-gray-900"><?= e(APP_VERSION) ?></dd>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <dt class="text-xs font-medium uppercase tracking-wide text-gray-500"><?= e(t('admin.status')) ?></dt>
            <dd class="mt-1"><span class="inline-flex items-center rounded bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800"><?= e(t('admin.status_ok')) ?></span></dd>
        </div>
        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <dt class="text-xs font-medium uppercase tracking-wide text-gray-500"><?= e(t('admin.signed_in_as', ['name' => ''])) ?></dt>
            <dd class="mt-1 truncate text-sm font-medium text-gray-900"><?= e($user['name'] ?? '') ?> <span class="text-gray-500">(<?= e($user['role'] ?? '') ?>)</span></dd>
        </div>
    </dl>
</div>
