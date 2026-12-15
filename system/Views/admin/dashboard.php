<?php $user = App\Core\Auth::user(); $events ??= []; ?>
<div class="max-w-3xl space-y-6">
<?php if (($wrongUrl = app_url_mismatch()) !== null): ?>
    <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
        <?= e(t('settings.app_url_mismatch', ['url' => $wrongUrl])) ?>
    </div>
<?php endif; ?>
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
    <?php if ($events): ?>
        <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-3"><?= e(t('bookings.col.event')) ?></th><th class="px-4 py-3 text-right"><?= e(t('reports.bookings')) ?></th>
                        <th class="px-4 py-3 text-right"><?= e(t('reports.persons')) ?></th><th class="hidden px-4 py-3 text-right sm:table-cell"><?= e(t('reports.outstanding')) ?></th><th class="px-4 py-3"><span class="sr-only"><?= e(t('app.actions')) ?></span></th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($events as $ev): ?>
                        <tr>
                            <td class="px-4 py-3"><a href="<?= e(url('/admin/events/' . $ev['slug'] . '/dashboard')) ?>" class="font-medium text-gray-900 hover:underline"><?= e($ev['title']) ?></a></td>
                            <td class="px-4 py-3 text-right tabular-nums"><?= (int) $ev['bookings'] ?></td>
                            <td class="px-4 py-3 text-right tabular-nums"><?= (int) $ev['persons'] ?></td>
                            <td class="hidden whitespace-nowrap px-4 py-3 text-right tabular-nums sm:table-cell"><?= e(money((int) $ev['balance'])) ?></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right"><a href="<?= e(url('/admin/bookings?event=' . rawurlencode($ev['slug']))) ?>" class="text-sm font-medium text-gray-700 underline hover:text-gray-900"><?= e(t('bookings.title')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
