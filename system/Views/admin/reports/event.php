<?php
/** Dashboard of one event (docs/ADMIN_BOOKINGS.md §7). @var array $event @var array $stats */
$t = $stats['totals'];
$card = 'rounded-lg border border-gray-200 bg-white p-4 shadow-sm';
$maxDay = max(1, ...array_values($stats['days']));
$slug = (string) $event['slug'];
$link = static fn (array $p = []): string => e(url('/admin/bookings') . '?' . http_build_query(['event' => $slug] + $p));
?>
<div class="max-w-6xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600"><?= e(format_date_range($event['starts_at'], $event['ends_at'], $event['timezone'] ?? null)) ?></p>
        <div class="flex gap-2">
            <a href="<?= $link() ?>" class="rounded-md bg-gray-900 px-3 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('bookings.title')) ?></a>
            <a href="<?= e(url('/admin/reports/codes') . '?event=' . rawurlencode($slug)) ?>" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('reports.nav')) ?></a>
        </div>
    </div>

    <dl class="grid grid-cols-2 gap-4 lg:grid-cols-5">
        <div class="<?= $card ?>"><dt class="text-xs font-medium uppercase tracking-wide text-gray-500"><?= e(t('reports.bookings')) ?></dt><dd class="mt-1 text-2xl font-semibold tabular-nums"><?= (int) $t['bookings'] ?></dd></div>
        <div class="<?= $card ?>"><dt class="text-xs font-medium uppercase tracking-wide text-gray-500"><?= e(t('reports.persons')) ?></dt><dd class="mt-1 text-2xl font-semibold tabular-nums"><?= (int) $t['persons'] ?></dd></div>
        <div class="<?= $card ?>"><dt class="text-xs font-medium uppercase tracking-wide text-gray-500"><?= e(t('reports.total')) ?></dt><dd class="mt-1 text-2xl font-semibold tabular-nums"><?= e(money($t['total'])) ?></dd></div>
        <div class="<?= $card ?>"><dt class="text-xs font-medium uppercase tracking-wide text-gray-500"><?= e(t('reports.collected')) ?></dt><dd class="mt-1 text-2xl font-semibold tabular-nums text-green-700"><?= e(money($t['paid'])) ?></dd></div>
        <a href="<?= $link(['status' => 'deposit_paid,confirmed,conflict', 'pay' => 'deposit']) ?>" class="<?= $card ?> hover:border-gray-400"><dt class="text-xs font-medium uppercase tracking-wide text-gray-500"><?= e(t('reports.outstanding')) ?></dt><dd class="mt-1 text-2xl font-semibold tabular-nums text-amber-700"><?= e(money($t['balance'])) ?></dd></a>
    </dl>

    <?php if (!empty($stats['tickets'])): ?>
        <section class="<?= $card ?> mb-6 space-y-3">
            <h2 class="text-sm font-semibold text-gray-900"><?= e(t('tickets.sales_by_type')) ?></h2>
            <div class="overflow-x-auto">
            <table class="w-full min-w-[28rem] text-sm">
                <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500"><th class="py-1.5 font-medium"><?= e(t('tickets.type')) ?></th>
                    <th class="py-1.5 text-right font-medium"><?= e(t('tickets.sold')) ?></th><th class="py-1.5 text-right font-medium"><?= e(t('tickets.issued')) ?></th>
                    <th class="py-1.5 text-right font-medium"><?= e(t('reports.total')) ?></th></tr></thead>
                <?php foreach ($stats['tickets'] as $tk): ?>
                    <tr class="border-b border-gray-100"><td class="py-1.5"><?= e($tk['label']) ?></td>
                        <td class="py-1.5 text-right tabular-nums"><?= (int) $tk['sold'] ?><?= $tk['limit'] !== null ? ' / ' . (int) $tk['limit'] : '' ?></td>
                        <td class="py-1.5 text-right tabular-nums"><?= (int) $tk['issued'] ?></td>
                        <td class="py-1.5 text-right tabular-nums"><?= e(money((int) $tk['total'])) ?></td></tr>
                <?php endforeach; ?>
            </table>
            </div>
        </section>
    <?php endif; ?>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="<?= $card ?> space-y-3">
            <h2 class="text-sm font-semibold text-gray-900"><?= e(t('reports.by_package')) ?></h2>
            <?php if (!$stats['packages']): ?><p class="text-sm text-gray-500"><?= e(t('reports.none')) ?></p><?php endif; ?>
            <table class="w-full text-sm">
                <?php foreach ($stats['packages'] as $p): ?>
                    <tr class="border-b border-gray-100"><td class="py-1.5"><a href="<?= $link(['package' => $p['id'], 'status' => implode(',', App\Services\Bookings\BookingQuery::SOLD)]) ?>" class="hover:underline"><?= e($p['label']) ?></a></td>
                        <td class="py-1.5 text-right tabular-nums"><?= e(t('reports.bookings_persons', ['bookings' => $p['bookings'], 'persons' => $p['persons']])) ?></td>
                        <td class="py-1.5 text-right tabular-nums"><?= e(money($p['total'])) ?></td></tr>
                <?php endforeach; ?>
            </table>
            <p class="text-xs text-gray-500"><?php foreach ($stats['statuses'] as $s => $n): ?><?= e(t('bookings.status.' . $s)) ?>: <?= (int) $n ?> · <?php endforeach; ?></p>
        </section>

        <section class="<?= $card ?> space-y-3">
            <h2 class="text-sm font-semibold text-gray-900"><?= e(t('reports.quotas')) ?></h2>
            <?php if (!$stats['quotas']): ?><p class="text-sm text-gray-500"><?= e(t('reports.no_quotas')) ?></p><?php endif; ?>
            <?php foreach ($stats['quotas'] as $q): ?>
                <div>
                    <div class="flex justify-between text-sm"><span class="font-mono"><?= e($q['key']) ?></span><span class="tabular-nums"><?= (int) $q['used'] ?> / <?= (int) $q['limit'] ?></span></div>
                    <div class="mt-1 h-2 overflow-hidden rounded bg-gray-100"><div class="h-2 <?= $q['used'] >= $q['limit'] ? 'bg-red-500' : 'bg-gray-900' ?>" data-width="<?= min(100, (int) round(100 * $q['used'] / max(1, $q['limit']))) ?>"></div></div>
                </div>
            <?php endforeach; ?>
            <h2 class="pt-2 text-sm font-semibold text-gray-900"><?= e(t('reports.prices_now')) ?></h2>
            <ul class="space-y-1 text-sm">
                <?php foreach ($stats['tiers'] as $tier): ?>
                    <li class="flex justify-between gap-2"><span><?= e($tier['label']) ?><?= $tier['tier']['label'] ? ' · ' . e($tier['tier']['label']) : '' ?></span>
                        <span class="text-right tabular-nums"><?= e(money($tier['tier']['price'], $tier['currency'])) ?>
                            <?php if ($tier['change']): ?><span class="block text-xs text-gray-500"><?= e(t('book.price_rises', ['price' => money((int) $tier['tier']['next']['price'], $tier['currency']), 'date' => format_day($tier['change'])])) ?></span><?php endif; ?></span></li>
                <?php endforeach; ?>
                <?php if (!$stats['tiers']): ?><li class="text-gray-500"><?= e(t('reports.no_sales')) ?></li><?php endif; ?>
            </ul>
        </section>
    </div>

    <section class="<?= $card ?> space-y-3">
        <h2 class="text-sm font-semibold text-gray-900"><?= e(t('reports.per_day')) ?></h2>
        <div class="flex h-32 items-end gap-0.5" role="img" aria-label="<?= e(t('reports.per_day')) ?>">
            <?php foreach ($stats['days'] as $day => $n): ?>
                <div class="flex h-full flex-1 flex-col justify-end" title="<?= e(local_time($day . 'T12:00:00Z')->format('d/m') . ': ' . $n) ?>">
                    <div class="w-full rounded-t bg-gray-900" data-height="<?= $n > 0 ? max(4, (int) round(100 * $n / $maxDay)) : 0 ?>"></div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="flex justify-between text-xs text-gray-500"><span><?= e(local_time(array_key_first($stats['days']) . 'T12:00:00Z')->format('d/m')) ?></span><span><?= e(local_time(array_key_last($stats['days']) . 'T12:00:00Z')->format('d/m')) ?></span></div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <?php foreach (['bookers' => 'reports.top_bookers', 'codes' => 'reports.top_codes'] as $key => $title): ?>
            <section class="<?= $card ?> space-y-2">
                <h2 class="text-sm font-semibold text-gray-900"><?= e(t($title)) ?></h2>
                <?php if (!$stats[$key]): ?><p class="text-sm text-gray-500"><?= e(t('reports.none')) ?></p><?php endif; ?>
                <table class="w-full text-sm">
                    <?php foreach ($stats[$key] as $r): ?>
                        <tr class="border-b border-gray-100"><td class="py-1.5 <?= $key === 'codes' ? 'font-mono' : '' ?>"><?= e($key === 'codes' ? $r['code'] : $r['booker']) ?></td>
                            <td class="py-1.5 text-right tabular-nums"><?= e(t('reports.bookings_persons', ['bookings' => $r['bookings'], 'persons' => $r['persons']])) ?></td>
                            <td class="py-1.5 text-right tabular-nums"><?= e(money($r['total'])) ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </section>
        <?php endforeach; ?>
    </div>
</div>
<?php App\Core\View::share('meta', ['scripts' => ['admin-bookings.js']]); ?>
