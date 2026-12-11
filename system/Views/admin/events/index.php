<?php /** @var array $events @var array $filters */
use App\Core\View;
$filtered = $filters['status'] !== '' || $filters['q'] !== '';
?>
<div class="space-y-4">
    <div class="flex items-center justify-between gap-3">
        <p class="text-sm text-gray-600"><?= e(t('events.count', ['count' => count($events)])) ?></p>
        <div class="flex items-center gap-2">
            <button type="button" data-toggle="event-filters" aria-expanded="<?= $filtered ? 'true' : 'false' ?>"
                    class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 <?= $filtered ? 'ring-2 ring-gray-900' : '' ?>"><?= e(t('app.filter')) ?></button>
            <a href="<?= e(url('/admin/events/new')) ?>" class="rounded-md bg-gray-900 px-3 py-2 text-sm font-semibold text-white hover:bg-gray-700">+ <?= e(t('events.new')) ?></a>
        </div>
    </div>

    <form id="event-filters" method="get" action="<?= e(url('/admin/events')) ?>" class="<?= $filtered ? '' : 'hidden ' ?>grid grid-cols-1 gap-3 rounded-lg border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-3 sm:items-end">
        <?= View::partial('field', ['name' => 'q', 'label' => t('app.search'), 'value' => $filters['q']]) ?>
        <?= View::partial('field', ['name' => 'status', 'label' => t('events.status'), 'value' => $filters['status'],
            'options' => ['' => t('app.all')] + array_combine(App\Models\Event::STATUSES, array_map(fn ($s) => t('events.status.' . $s), App\Models\Event::STATUSES))]) ?>
        <div class="flex gap-2">
            <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.apply')) ?></button>
            <a href="<?= e(url('/admin/events')) ?>" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('app.clear')) ?></a>
        </div>
    </form>

    <?php if (!$events): ?>
        <div class="rounded-lg border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-600"><?= e(t($filtered ? 'events.none_found' : 'events.empty')) ?></div>
    <?php else: ?>
        <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3"><?= e(t('events.event')) ?></th>
                        <th class="hidden px-4 py-3 sm:table-cell"><?= e(t('events.dates')) ?></th>
                        <th class="px-4 py-3"><?= e(t('events.status')) ?></th>
                        <th class="px-4 py-3 text-right"><span class="sr-only"><?= e(t('app.actions')) ?></span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($events as $event): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <a href="<?= e(url('/admin/events/' . $event['slug'])) ?>" class="font-medium text-gray-900 hover:underline"><?= e(tr($event['title']) ?: $event['slug']) ?></a>
                                <p class="text-xs text-gray-500">/e/<?= e($event['slug']) ?></p>
                            </td>
                            <td class="hidden whitespace-nowrap px-4 py-3 text-gray-700 sm:table-cell"><?= e(format_date_range($event['starts_at'], $event['ends_at'], $event['timezone'])) ?></td>
                            <td class="px-4 py-3"><?= View::render('admin/events/_badge', ['status' => $event['status']]) ?></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <a href="<?= e(url('/admin/events/' . $event['slug'])) ?>" class="inline-flex rounded p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-900" title="<?= e(t('app.edit')) ?>" aria-label="<?= e(t('app.edit')) ?>">✎</a>
                                <a href="<?= e(url('/e/' . $event['slug'])) ?>" target="_blank" class="inline-flex rounded p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-900" title="<?= e(t('events.view_page')) ?>" aria-label="<?= e(t('events.view_page')) ?>">↗</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
