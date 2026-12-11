<?php
/** Booker and code report (docs/ADMIN_BOOKINGS.md §6). @var array $report @var string $slug @var array $events */
$input = 'block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200';
$filter = static fn (array $p): string => e(url('/admin/bookings') . '?' . http_build_query(($slug !== '' ? ['event' => $slug] : []) + $p + ['status' => implode(',', App\Services\Bookings\BookingQuery::SOLD)]));
$table = static function (array $rows, string $first, bool $byBooker) use ($filter): string {
    ob_start(); ?>
    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-3"><?= e($first) ?></th><th class="px-4 py-3"><?= e($byBooker ? t('reports.codes') : t('codes.booker')) ?></th>
                    <th class="px-4 py-3 text-right"><?= e(t('reports.bookings')) ?></th><th class="px-4 py-3 text-right"><?= e(t('reports.persons')) ?></th>
                    <th class="px-4 py-3 text-right"><?= e(t('reports.total')) ?></th><th class="px-4 py-3 text-right"><?= e(t('reports.collected')) ?></th>
                    <th class="px-4 py-3 text-right"><?= e(t('reports.outstanding')) ?></th><th class="px-4 py-3 text-right"><?= e(t('reports.discount')) ?></th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($rows as $r): ?>
                    <tr class="hover:bg-gray-50 <?= $r['bookings'] === 0 ? 'text-gray-500' : '' ?>">
                        <td class="whitespace-nowrap px-4 py-2 font-medium"><a class="hover:underline <?= $byBooker ? '' : 'font-mono' ?>" href="<?= $filter($byBooker ? ['booker' => $r['booker']] : ['code' => $r['code']]) ?>"><?= e($byBooker ? $r['booker'] : $r['code']) ?></a></td>
                        <td class="whitespace-nowrap px-4 py-2 <?= $byBooker ? 'font-mono text-xs' : '' ?>"><?= e((string) ($byBooker ? $r['codes'] : $r['booker'])) ?></td>
                        <td class="px-4 py-2 text-right tabular-nums"><?= (int) $r['bookings'] ?></td>
                        <td class="px-4 py-2 text-right tabular-nums"><?= (int) $r['persons'] ?></td>
                        <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums"><?= e(money($r['total'])) ?></td>
                        <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums"><?= e(money($r['paid'])) ?></td>
                        <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums"><?= e(money($r['balance'])) ?></td>
                        <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums"><?= e(money($r['discount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php return (string) ob_get_clean();
};
?>
<div class="max-w-6xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <form method="get" action="<?= e(url('/admin/reports/codes')) ?>" class="flex items-end gap-2">
            <div><label for="r-event" class="mb-1 block text-xs font-medium text-gray-600"><?= e(t('bookings.col.event')) ?></label>
                <select id="r-event" name="event" class="<?= $input ?>" data-autosubmit>
                    <option value=""><?= e(t('bookings.all_events')) ?></option>
                    <?php foreach ($events as $ev): ?><option value="<?= e($ev['slug']) ?>"<?= $ev['slug'] === $slug ? ' selected' : '' ?>><?= e($ev['title']) ?></option><?php endforeach; ?>
                </select></div>
            <noscript><button type="submit" class="rounded-md bg-gray-900 px-3 py-2 text-sm text-white"><?= e(t('app.apply')) ?></button></noscript>
        </form>
        <a href="<?= e(url('/admin/reports/codes') . '?' . http_build_query(array_filter(['event' => $slug, 'format' => 'xlsx']))) ?>" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('reports.download')) ?></a>
    </div>
    <p class="text-sm text-gray-600"><?= e(t('reports.codes_intro')) ?></p>
    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900"><?= e(t('reports.by_booker')) ?></h2>
        <?= $report['bookers'] ? $table($report['bookers'], t('codes.booker'), true) : '<p class="text-sm text-gray-500">' . e(t('reports.none')) . '</p>' ?>
    </section>
    <section class="space-y-2">
        <h2 class="text-base font-semibold text-gray-900"><?= e(t('reports.by_code')) ?></h2>
        <?= $report['codes'] ? $table($report['codes'], t('codes.code'), false) : '<p class="text-sm text-gray-500">' . e(t('reports.none')) . '</p>' ?>
    </section>
</div>
<?php App\Core\View::share('meta', ['scripts' => ['admin-bookings.js']]); ?>
