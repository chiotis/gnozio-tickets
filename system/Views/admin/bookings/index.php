<?php
/**
 * Bookings data table (docs/ADMIN_BOOKINGS.md §1).
 * @var App\Services\Bookings\BookingQuery $query @var array $rows @var array $totals @var array $columns @var array $available
 * @var ?App\Services\Forms\FormDefinition $form @var array $events @var array $views @var array $presets @var array $tags @var array $tiers
 * @var array $addons @var array $attendees @var string $return @var int $open @var string $tab
 */
use App\Core\Auth;
use App\Core\View;
use App\Services\Bookings\BookingColumns;
use App\Services\Bookings\BookingFields;
use App\Services\Bookings\BookingQuery;
use App\Services\Forms\FormDefinition;

View::share('meta', ['scripts' => ['admin-bookings.js']]);
$input = 'block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200';
$lbl = 'mb-1 block text-xs font-medium text-gray-600';
$btn = 'inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50';
$eventSel = $query->event;
$isAdmin = Auth::hasRole('admin');
$now = now_utc();
$filtered = $query->filtered();
$pages = max(1, (int) ceil($totals['bookings'] / $query->per));
$cur = $rows[0]['currency'] ?? 'EUR';
$hidden = static function (array $params, array $skip = []): string {
    $html = '';
    foreach ($params as $k => $v) {
        if (!in_array($k, $skip, true)) {
            $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
        }
    }
    return $html;
};

// Option lists for the filters, from the selected event's form.
$packageOptions = [];
$occupancyOptions = [];
$addonOptions = [];
if ($form instanceof FormDefinition) {
    foreach ($form->packages() as $id => $p) {
        $packageOptions[(string) $id] = tr($p['label'] ?? $id);
    }
    $occ = $form->blockOfType('occupancy_select');
    foreach ($occ !== null ? FormDefinition::options($occ) : [] as $id => $label) {
        $occupancyOptions[$id] = tr($label);
    }
    foreach ($form->blocksOfType('addon') as $a) {
        $addonOptions[(string) $a['id']] = tr($a['label'] ?? $a['id']);
    }
}

// Removable chips for the active filters.
$chips = [];
$chip = static function (string $label, array $remove) use (&$chips, $query): void {
    $chips[] = ['label' => $label, 'url' => $query->url($remove + ['page' => ''])];
};
foreach ($query->status as $s) {
    $chip(t('bookings.status.' . $s), ['status' => implode(',', array_diff($query->status, [$s]))]);
}
foreach ($query->package as $p) {
    $chip($packageOptions[$p] ?? $p, ['package' => implode(',', array_diff($query->package, [$p]))]);
}
$query->occupancy !== '' && $chip($occupancyOptions[$query->occupancy] ?? $query->occupancy, ['occupancy' => '']);
$query->addon !== '' && $chip('+ ' . ($addonOptions[$query->addon] ?? $query->addon), ['addon' => '']);
$query->pay !== '' && $chip(t('bookings.pay_state.' . $query->pay), ['pay' => '']);
$query->overdue && $chip(t('bookings.filter.overdue'), ['overdue' => '']);
$query->code !== '' && $chip(t('bookings.col.code') . ': ' . $query->code, ['code' => '']);
$query->booker !== '' && $chip(t('bookings.col.booker') . ': ' . $query->booker, ['booker' => '']);
$query->from !== '' && $chip(t('bookings.filter.from') . ' ' . $query->from, ['from' => '']);
$query->to !== '' && $chip(t('bookings.filter.to') . ' ' . $query->to, ['to' => '']);
$query->tier !== '' && $chip($query->tier, ['tier' => '']);
$query->notes && $chip(t('bookings.filter.has_notes'), ['notes' => '']);
$query->tag !== '' && $chip('#' . $query->tag, ['tag' => '']);

$sortLink = static function (string $key, string $label) use ($query): string {
    $sortKey = BookingColumns::FIXED[$key][1] ?? ($key === 'ref' ? 'ref' : null);
    if ($sortKey === null) {
        return e($label);
    }
    $active = $query->sort === $sortKey;
    $dir = $active && $query->dir === 'asc' ? 'desc' : 'asc';
    $arrow = $active ? ($query->dir === 'asc' ? ' ↑' : ' ↓') : '';
    return '<a href="' . e($query->url(['sort' => $sortKey, 'dir' => $dir, 'page' => ''])) . '" class="hover:text-gray-900">' . e($label) . $arrow . '</a>';
};
$right = ['persons', 'total', 'paid', 'balance'];

$cell = static function (string $col, array $b) use ($addons, $attendees, $now): string {
    $money = static fn (int $c): string => e(money($c, (string) $b['currency']));
    $balance = (int) $b['total_cents'] - (int) $b['paid_cents'];
    if (str_starts_with($col, 'f:')) {
        return e(BookingFields::bookingAnswers($b)[substr($col, 2)]['value'] ?? '');
    }
    if (str_starts_with($col, 'a:')) {
        $id = substr($col, 2);
        $values = [];
        foreach ($attendees[(int) $b['id']] ?? [] as $a) {
            $values[] = BookingFields::attendeeAnswers($b, $a)[$id]['value'] ?? '–';
        }
        return e(implode(', ', $values));
    }
    return match ($col) {
        'created' => '<span title="' . e(format_datetime($b['created_at'], 'd/m/Y H:i:s')) . '">' . e(format_datetime($b['created_at'], 'd/m/y H:i')) . '</span>',
        'event' => e((string) $b['event_title']),
        'buyer' => '<span class="block font-medium text-gray-900">' . e((string) $b['buyer_name']) . '</span><span class="block text-xs text-gray-500">' . e((string) $b['buyer_email']) . '</span>',
        'phone' => e((string) $b['buyer_phone']),
        'package' => '<span class="inline-block whitespace-nowrap rounded bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-800">' . e(BookingFields::packageLabel($b)) . '</span>',
        'room' => e(BookingFields::occupancyLabel($b)),
        'persons' => '<span title="' . e((string) $b['attendee_names']) . '" class="cursor-help underline decoration-dotted">' . (int) $b['persons'] . '</span>',
        'addons' => implode(' ', array_map(static fn ($a) => '<span class="mb-0.5 inline-block max-w-[12rem] truncate rounded bg-indigo-50 px-1.5 py-0.5 text-xs text-indigo-800">' . e($a['label']) . ((int) $a['quantity'] > 1 ? ' ×' . (int) $a['quantity'] : '') . '</span>', $addons[(int) $b['id']] ?? [])),
        'code' => $b['codes'] ? '<span class="font-mono text-xs">' . e((string) $b['codes']) . '</span>' . ($b['bookers'] ? '<span class="block text-xs text-gray-500">' . e((string) $b['bookers']) . '</span>' : '') : '',
        'total' => $money((int) $b['total_cents']),
        'paid' => $money((int) $b['paid_cents']) . ((int) $b['total_cents'] > 0 ? '<span class="mt-1 block h-1 w-full overflow-hidden rounded bg-gray-100"><span class="block h-1 ' . ($balance <= 0 ? 'bg-green-500' : 'bg-sky-500') . '" data-width="' . min(100, (int) round(100 * (int) $b['paid_cents'] / max(1, (int) $b['total_cents']))) . '"></span></span>' : ''),
        'balance' => $balance > 0 && !in_array($b['status'], ['cancelled', 'expired'], true)
            ? '<span class="font-semibold ' . (($b['balance_due_at'] ?? null) !== null && $b['balance_due_at'] < $now ? 'text-red-700' : 'text-gray-900') . '">' . $money($balance) . '</span>'
            : '<span class="text-gray-400">–</span>',
        'status' => View::partial('status-badge', ['status' => $b['status']]),
        'tags' => implode(' ', array_map(static fn ($t) => '<span class="inline-block whitespace-nowrap rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">' . e(trim($t)) . '</span>', array_filter(explode(',', (string) $b['tags'])))),
        'tier' => e((string) $b['tier_label']),
        'mode' => e(t('bookings.mode.' . $b['payment_mode'])),
        default => '',
    };
};
?>
<div class="space-y-4" data-bookings data-panel-url="<?= e(url('/admin/bookings/__ID__/panel')) ?>" data-return="<?= e($return) ?>"
     data-open="<?= $open > 0 ? (int) $open : '' ?>" data-tab="<?= e($tab) ?>">

    <!-- Toolbar -->
    <div class="flex flex-col gap-2 xl:flex-row xl:items-center">
        <form method="get" action="<?= e(url('/admin/bookings')) ?>" class="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-center" data-search-form>
            <?= $hidden($query->toArray(), ['q', 'event', 'page']) ?>
            <select name="event" class="<?= $input ?> sm:w-auto sm:max-w-[16rem]" data-autosubmit aria-label="<?= e(t('bookings.col.event')) ?>">
                <option value=""><?= e(t('bookings.all_events')) ?></option>
                <?php foreach ($events as $ev): ?>
                    <option value="<?= e($ev['slug']) ?>"<?= $ev['slug'] === $eventSel ? ' selected' : '' ?>><?= e($ev['title']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="search" name="q" value="<?= e($query->q) ?>" placeholder="<?= e(t('bookings.search_placeholder')) ?>" aria-label="<?= e(t('app.search')) ?>"
                   class="<?= $input ?> min-w-0 flex-1" data-autosubmit-delay="400" autocomplete="off">
        </form>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" data-toggle="booking-filters" aria-expanded="<?= $filtered ? 'true' : 'false' ?>" class="<?= $btn ?> <?= $filtered ? 'ring-2 ring-gray-900' : '' ?>"><?= e(t('app.filter')) ?></button>
            <button type="button" data-toggle="booking-views" class="<?= $btn ?>"><?= e(t('bookings.views.title')) ?></button>
            <button type="button" data-canvas-open="columns-canvas" class="<?= $btn ?>"><?= e(t('bookings.columns')) ?></button>
            <button type="button" data-toggle="booking-export" class="<?= $btn ?>"><?= e(t('bookings.export')) ?></button>
            <?php if ($eventSel !== ''): ?>
                <a href="<?= e(url('/admin/events/' . $eventSel . '/dashboard')) ?>" class="<?= $btn ?>"><?= e(t('reports.event_dashboard')) ?></a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filters (hidden behind the Filter button) -->
    <form id="booking-filters" method="get" action="<?= e(url('/admin/bookings')) ?>" class="<?= $filtered ? '' : 'hidden ' ?>space-y-4 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
        <?= $hidden(array_intersect_key($query->toArray(), array_flip(['q', 'event', 'sort', 'dir', 'per']))) ?>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <fieldset>
                <legend class="<?= $lbl ?>"><?= e(t('bookings.col.status')) ?></legend>
                <div class="grid grid-cols-1 gap-1 text-sm">
                    <?php foreach (BookingQuery::STATUSES as $s): ?>
                        <label class="flex items-center gap-2"><input type="checkbox" name="status[]" value="<?= e($s) ?>" class="h-4 w-4"<?= in_array($s, $query->status, true) ? ' checked' : '' ?>> <?= e(t('bookings.status.' . $s)) ?></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="space-y-3">
                <?php if ($packageOptions): ?>
                    <fieldset>
                        <legend class="<?= $lbl ?>"><?= e(t('bookings.col.package')) ?></legend>
                        <div class="grid grid-cols-1 gap-1 text-sm">
                            <?php foreach ($packageOptions as $id => $label): ?>
                                <label class="flex items-center gap-2"><input type="checkbox" name="package[]" value="<?= e($id) ?>" class="h-4 w-4"<?= in_array($id, $query->package, true) ? ' checked' : '' ?>> <?= e($label) ?></label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php else: ?>
                    <p class="text-xs text-gray-500"><?= e(t('bookings.filter.pick_event')) ?></p>
                <?php endif; ?>
            </div>
            <div class="space-y-3">
                <?php if ($occupancyOptions): ?>
                    <div><label class="<?= $lbl ?>" for="f-occupancy"><?= e(t('bookings.col.room')) ?></label>
                        <select id="f-occupancy" name="occupancy" class="<?= $input ?>"><option value=""><?= e(t('app.all')) ?></option>
                            <?php foreach ($occupancyOptions as $id => $label): ?><option value="<?= e($id) ?>"<?= $id === $query->occupancy ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                        </select></div>
                <?php endif; ?>
                <?php if ($addonOptions): ?>
                    <div><label class="<?= $lbl ?>" for="f-addon"><?= e(t('bookings.filter.addon')) ?></label>
                        <select id="f-addon" name="addon" class="<?= $input ?>"><option value=""><?= e(t('app.all')) ?></option>
                            <?php foreach ($addonOptions as $id => $label): ?><option value="<?= e($id) ?>"<?= $id === $query->addon ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                        </select></div>
                <?php endif; ?>
                <div><label class="<?= $lbl ?>" for="f-pay"><?= e(t('bookings.filter.payment')) ?></label>
                    <select id="f-pay" name="pay" class="<?= $input ?>"><option value=""><?= e(t('app.all')) ?></option>
                        <?php foreach (BookingQuery::PAY_STATES as $p): ?><option value="<?= e($p) ?>"<?= $p === $query->pay ? ' selected' : '' ?>><?= e(t('bookings.pay_state.' . $p)) ?></option><?php endforeach; ?>
                    </select></div>
                <?php if ($tiers): ?>
                    <div><label class="<?= $lbl ?>" for="f-tier"><?= e(t('bookings.tier')) ?></label>
                        <select id="f-tier" name="tier" class="<?= $input ?>"><option value=""><?= e(t('app.all')) ?></option>
                            <?php foreach ($tiers as $tier): ?><option value="<?= e($tier) ?>"<?= $tier === $query->tier ? ' selected' : '' ?>><?= e($tier) ?></option><?php endforeach; ?>
                        </select></div>
                <?php endif; ?>
            </div>
            <div class="space-y-3">
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="<?= $lbl ?>" for="f-code"><?= e(t('bookings.col.code')) ?></label><input id="f-code" name="code" value="<?= e($query->code) ?>" class="<?= $input ?> font-mono uppercase"></div>
                    <div><label class="<?= $lbl ?>" for="f-booker"><?= e(t('bookings.col.booker')) ?></label><input id="f-booker" name="booker" value="<?= e($query->booker) ?>" class="<?= $input ?>"></div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="<?= $lbl ?>" for="f-from"><?= e(t('bookings.filter.from')) ?></label><input id="f-from" type="date" name="from" value="<?= e($query->from) ?>" class="<?= $input ?>"></div>
                    <div><label class="<?= $lbl ?>" for="f-to"><?= e(t('bookings.filter.to')) ?></label><input id="f-to" type="date" name="to" value="<?= e($query->to) ?>" class="<?= $input ?>"></div>
                </div>
                <div><label class="<?= $lbl ?>" for="f-tag"><?= e(t('bookings.col.tags')) ?></label>
                    <select id="f-tag" name="tag" class="<?= $input ?>"><option value=""><?= e(t('app.all')) ?></option>
                        <?php foreach ($tags as $tg): ?><option value="<?= e($tg) ?>"<?= mb_strtolower($tg) === mb_strtolower($query->tag) ? ' selected' : '' ?>><?= e($tg) ?></option><?php endforeach; ?>
                    </select></div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="overdue" value="1" class="h-4 w-4"<?= $query->overdue ? ' checked' : '' ?>> <?= e(t('bookings.filter.overdue')) ?></label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notes" value="1" class="h-4 w-4"<?= $query->notes ? ' checked' : '' ?>> <?= e(t('bookings.filter.has_notes')) ?></label>
            </div>
        </div>
        <div class="flex gap-2 border-t border-gray-100 pt-3">
            <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.apply')) ?></button>
            <a href="<?= e($query->url(['status' => '', 'package' => '', 'occupancy' => '', 'addon' => '', 'pay' => '', 'overdue' => '', 'code' => '', 'booker' => '', 'from' => '', 'to' => '', 'tier' => '', 'notes' => '', 'tag' => '', 'page' => ''])) ?>" class="<?= $btn ?>"><?= e(t('app.clear')) ?></a>
        </div>
    </form>

    <!-- Saved views -->
    <div id="booking-views" class="hidden rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <p class="<?= $lbl ?>"><?= e(t('bookings.views.builtin')) ?></p>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($presets as $p): ?>
                        <a href="<?= e(url('/admin/bookings') . '?' . http_build_query($p['params'])) ?>" class="rounded-full border border-gray-300 px-3 py-1 text-sm hover:bg-gray-50"><?= e($p['name']) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php if ($views): ?>
                    <p class="<?= $lbl ?> mt-4"><?= e(t('bookings.views.saved_list')) ?></p>
                    <ul class="space-y-1 text-sm">
                        <?php foreach ($views as $v): ?>
                            <li class="flex items-center justify-between gap-2">
                                <a href="<?= e(url('/admin/bookings') . '?' . $v['query']) ?>" class="font-medium text-gray-900 hover:underline"><?= e($v['name']) ?></a>
                                <span class="flex items-center gap-2 text-xs text-gray-500">
                                    <?= $v['shared'] ? e(t('bookings.views.shared')) : '' ?>
                                    <?php if ((int) $v['user_id'] === (int) (Auth::user()['id'] ?? 0) || $isAdmin): ?>
                                        <form method="post" action="<?= e(url('/admin/bookings/views/' . (int) $v['id'] . '/delete')) ?>" data-confirm="<?= e(t('bookings.views.confirm_delete', ['name' => $v['name']])) ?>">
                                            <?= csrf_field() ?><input type="hidden" name="return" value="<?= e($return) ?>">
                                            <button type="submit" class="rounded p-1 hover:bg-red-50 hover:text-red-700" aria-label="<?= e(t('app.delete')) ?>">✕</button>
                                        </form>
                                    <?php endif; ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <form method="post" action="<?= e(url('/admin/bookings/views')) ?>" class="space-y-2">
                <?= csrf_field() ?><input type="hidden" name="return" value="<?= e($return) ?>">
                <label class="<?= $lbl ?>" for="view-name"><?= e(t('bookings.views.save_current')) ?></label>
                <input id="view-name" name="name" maxlength="80" required class="<?= $input ?>" placeholder="<?= e(t('bookings.views.name_placeholder')) ?>">
                <?php if ($isAdmin): ?>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="shared" value="1" class="h-4 w-4"> <?= e(t('bookings.views.share')) ?></label>
                <?php endif; ?>
                <button type="submit" class="rounded-md bg-gray-900 px-3 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
            </form>
        </div>
    </div>

    <!-- Exports -->
    <form id="booking-export" method="get" action="<?= e(url('/admin/bookings/export')) ?>" class="hidden space-y-3 rounded-lg border border-gray-200 bg-white p-4 shadow-sm" data-export-form>
        <?= $hidden($query->toArray(), ['page', 'per']) ?>
        <div class="grid gap-3 sm:grid-cols-3 sm:items-end">
            <div><label class="<?= $lbl ?>" for="x-type"><?= e(t('bookings.export.type')) ?></label>
                <select id="x-type" name="type" class="<?= $input ?>">
                    <?php foreach (App\Services\Bookings\BookingExport::TYPES as $type): ?><option value="<?= e($type) ?>"><?= e(t('bookings.export.' . $type)) ?></option><?php endforeach; ?>
                </select></div>
            <div><label class="<?= $lbl ?>" for="x-format"><?= e(t('bookings.export.format')) ?></label>
                <select id="x-format" name="format" class="<?= $input ?>"><option value="xlsx">Excel (.xlsx)</option><option value="csv">CSV</option></select></div>
            <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('bookings.export.download', ['count' => $totals['bookings']])) ?></button>
        </div>
        <?php if ($isAdmin): ?>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sensitive" value="1" class="h-4 w-4"> <?= e(t('bookings.export.sensitive')) ?></label>
        <?php endif; ?>
        <p class="text-xs text-gray-500"><?= e(t('bookings.export.help')) ?></p>
    </form>

    <?php if ($chips): ?>
        <div class="flex flex-wrap items-center gap-2">
            <?php foreach ($chips as $c): ?>
                <a href="<?= e($c['url']) ?>" class="inline-flex items-center gap-1 rounded-full bg-gray-900 px-3 py-1 text-xs font-medium text-white hover:bg-gray-700"><?= e($c['label']) ?> <span aria-hidden="true">✕</span><span class="sr-only"><?= e(t('app.remove')) ?></span></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Bulk actions: shown once rows are ticked -->
    <form id="bulk-form" method="get" action="<?= e(url('/admin/bookings/bulk')) ?>" class="hidden flex-wrap items-center gap-2 rounded-lg border border-gray-900 bg-gray-900 px-4 py-2 text-sm text-white" data-bulk-bar>
        <?= $hidden($query->toArray(), ['page', 'per']) ?>
        <input type="hidden" name="return" value="<?= e($return) ?>">
        <input type="hidden" name="all" value="" data-bulk-all>
        <span data-bulk-count data-template-one="<?= e(t('bookings.bulk.selected_one')) ?>" data-template="<?= e(t('bookings.bulk.selected')) ?>"></span>
        <?php if ($totals['bookings'] > count($rows)): ?>
            <button type="button" class="underline hover:no-underline" data-bulk-select-all data-label-all="<?= e(t('bookings.bulk.all_matching', ['count' => $totals['bookings']])) ?>"><?= e(t('bookings.bulk.select_all_matching', ['count' => $totals['bookings']])) ?></button>
        <?php endif; ?>
        <select name="action" class="rounded-md border-0 bg-white px-2 py-1.5 text-sm text-gray-900" aria-label="<?= e(t('bookings.bulk.action')) ?>">
            <option value="mark_paid"><?= e(t('bookings.bulk.mark_paid')) ?></option>
            <option value="email"><?= e(t('bookings.bulk.email')) ?></option>
            <option value="tag_add"><?= e(t('bookings.bulk.tag_add')) ?></option>
            <option value="tag_remove"><?= e(t('bookings.bulk.tag_remove')) ?></option>
            <option value="export"><?= e(t('bookings.bulk.export')) ?></option>
            <?php if ($isAdmin): ?><option value="status"><?= e(t('bookings.bulk.status')) ?></option><?php endif; ?>
        </select>
        <button type="submit" class="rounded-md bg-white px-3 py-1.5 font-semibold text-gray-900 hover:bg-gray-100"><?= e(t('bookings.bulk.continue')) ?></button>
    </form>

    <?php if (!$rows): ?>
        <div class="rounded-lg border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-600"><?= e(t($filtered || $query->q !== '' ? 'bookings.none_found' : 'bookings.empty')) ?></div>
    <?php else: ?>
        <div class="max-h-[75vh] overflow-auto rounded-lg border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full text-sm" data-bookings-table>
                <thead class="sticky top-0 z-20 bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 shadow-[0_1px_0_0_#e5e7eb]">
                    <tr>
                        <th class="sticky left-0 z-30 bg-gray-50 px-3 py-3">
                            <span class="flex items-center gap-3"><input type="checkbox" class="h-4 w-4" data-select-all aria-label="<?= e(t('bookings.bulk.select_page')) ?>"><?= $sortLink('ref', t('bookings.ref')) ?></span>
                        </th>
                        <?php foreach ($columns as $col): ?>
                            <th class="whitespace-nowrap px-3 py-3 <?= in_array($col, $right, true) ? 'text-right' : '' ?>"><?= $sortLink($col, $available[$col] ?? $col) ?></th>
                        <?php endforeach; ?>
                        <th class="px-3 py-3 text-right"><span class="sr-only"><?= e(t('app.actions')) ?></span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($rows as $b): $balance = (int) $b['total_cents'] - (int) $b['paid_cents']; ?>
                        <tr class="group cursor-pointer hover:bg-gray-50" data-booking-row="<?= (int) $b['id'] ?>">
                            <td class="sticky left-0 z-10 whitespace-nowrap bg-white px-3 py-2 group-hover:bg-gray-50">
                                <span class="flex items-center gap-3">
                                    <input type="checkbox" name="ids[]" value="<?= (int) $b['id'] ?>" form="bulk-form" class="h-4 w-4" data-row-check aria-label="<?= e(t('bookings.bulk.select_row', ['ref' => $b['ref']])) ?>">
                                    <button type="button" class="font-mono font-semibold text-gray-900 hover:underline" data-open-booking="<?= (int) $b['id'] ?>"><?= e($b['ref']) ?></button>
                                    <?= (int) $b['note_count'] > 0 ? '<span title="' . e(t('bookings.has_notes')) . '" class="text-xs text-gray-400">✎</span>' : '' ?>
                                </span>
                            </td>
                            <?php foreach ($columns as $col): ?>
                                <td class="px-3 py-2 align-middle <?= in_array($col, $right, true) ? 'whitespace-nowrap text-right tabular-nums' : (in_array($col, ['buyer', 'created', 'status'], true) ? 'whitespace-nowrap' : '') ?>"><?= $cell($col, $b) ?></td>
                            <?php endforeach; ?>
                            <td class="whitespace-nowrap px-3 py-2 text-right">
                                <button type="button" class="inline-flex rounded p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-900" data-open-booking="<?= (int) $b['id'] ?>" title="<?= e(t('bookings.view')) ?>" aria-label="<?= e(t('bookings.view')) ?>">👁</button>
                                <?php if ($balance > 0 && in_array($b['status'], App\Services\Bookings\BookingActions::BALANCE_STATUSES, true)): ?>
                                    <button type="button" class="inline-flex rounded p-1.5 text-gray-500 hover:bg-green-50 hover:text-green-700" data-open-booking="<?= (int) $b['id'] ?>" data-open-tab="payments" title="<?= e(t('bookings.mark_balance_paid')) ?>" aria-label="<?= e(t('bookings.mark_balance_paid')) ?>">€✓</button>
                                <?php endif; ?>
                                <button type="button" class="inline-flex rounded p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-900" data-open-booking="<?= (int) $b['id'] ?>" data-open-tab="emails" title="<?= e(t('bookings.tab.emails')) ?>" aria-label="<?= e(t('bookings.tab.emails')) ?>">✉</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="sticky bottom-0 z-20 bg-gray-50 text-sm font-semibold text-gray-900 shadow-[0_-1px_0_0_#e5e7eb]">
                    <tr>
                        <td class="sticky left-0 z-30 whitespace-nowrap bg-gray-50 px-3 py-3"><?= e(t('bookings.totals', ['count' => $totals['bookings']])) ?></td>
                        <?php foreach ($columns as $col): ?>
                            <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums"><?= match ($col) {
                                'persons' => (int) $totals['persons'],
                                'total' => e(money($totals['total'], $cur)),
                                'paid' => e(money($totals['paid'], $cur)),
                                'balance' => e(money($totals['balance'], $cur)),
                                default => '',
                            } ?></td>
                        <?php endforeach; ?>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-gray-600">
            <span><?= e(t('bookings.showing', ['from' => ($query->page - 1) * $query->per + 1, 'to' => ($query->page - 1) * $query->per + count($rows), 'count' => $totals['bookings']])) ?></span>
            <div class="flex items-center gap-2">
                <form method="get" action="<?= e(url('/admin/bookings')) ?>">
                    <?= $hidden($query->toArray(), ['per', 'page']) ?>
                    <select name="per" class="rounded-md border border-gray-300 bg-white px-2 py-1 text-sm" data-autosubmit aria-label="<?= e(t('bookings.per_page')) ?>">
                        <?php foreach (BookingQuery::PER_PAGE as $n): ?><option value="<?= $n ?>"<?= $n === $query->per ? ' selected' : '' ?>><?= e(t('bookings.per_page_n', ['n' => $n])) ?></option><?php endforeach; ?>
                    </select>
                </form>
                <?php if ($query->page > 1): ?><a href="<?= e($query->url(['page' => (string) ($query->page - 1)])) ?>" class="<?= $btn ?> py-1">‹</a><?php endif; ?>
                <span class="tabular-nums"><?= (int) $query->page ?> / <?= (int) $pages ?></span>
                <?php if ($query->page < $pages): ?><a href="<?= e($query->url(['page' => (string) ($query->page + 1)])) ?>" class="<?= $btn ?> py-1">›</a><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php
// Column chooser
ob_start(); ?>
<form method="post" action="<?= e(url('/admin/bookings/columns')) ?>" class="space-y-4">
    <?= csrf_field() ?>
    <input type="hidden" name="return" value="<?= e($return) ?>">
    <input type="hidden" name="event" value="<?= e($eventSel) ?>">
    <p class="text-sm text-gray-600"><?= e(t($eventSel !== '' ? 'bookings.columns_help_event' : 'bookings.columns_help')) ?></p>
    <div class="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
        <?php foreach ($available as $key => $label): ?>
            <label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="<?= e($key) ?>" class="h-4 w-4"<?= in_array($key, $columns, true) ? ' checked' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
    </div>
    <div class="flex justify-between gap-2 border-t border-gray-200 pt-4">
        <button type="submit" name="reset" value="1" class="<?= $btn ?>"><?= e(t('bookings.columns_reset')) ?></button>
        <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
    </div>
</form>
<?= View::partial('offcanvas', ['id' => 'columns-canvas', 'title' => t('bookings.columns'), 'body' => (string) ob_get_clean()]) ?>

<div id="booking-panel" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true" aria-labelledby="booking-panel-title" data-canvas>
    <div class="absolute inset-0 bg-black/40 opacity-0 transition-opacity duration-200" data-canvas-close data-canvas-overlay></div>
    <div class="absolute right-0 top-0 flex h-full w-full max-w-2xl translate-x-full flex-col bg-white shadow-xl transition-transform duration-300 ease-in-out" data-canvas-panel>
        <div class="flex items-center justify-between gap-2 border-b border-gray-200 px-4 py-3 sm:px-6">
            <h2 id="booking-panel-title" class="truncate text-lg font-semibold text-gray-900" data-panel-title><?= e(t('bookings.loading')) ?></h2>
            <div class="flex items-center gap-1 text-gray-500">
                <button type="button" class="rounded px-2 py-1 hover:bg-gray-100" data-panel-prev title="<?= e(t('bookings.prev')) ?> (k)" aria-label="<?= e(t('bookings.prev')) ?>">↑</button>
                <button type="button" class="rounded px-2 py-1 hover:bg-gray-100" data-panel-next title="<?= e(t('bookings.next')) ?> (j)" aria-label="<?= e(t('bookings.next')) ?>">↓</button>
                <button type="button" class="rounded p-1 hover:text-gray-700" data-canvas-close aria-label="<?= e(t('app.close')) ?>">✕</button>
            </div>
        </div>
        <div class="flex-1 overflow-y-auto" data-panel-body data-error="<?= e(t('bookings.panel_error')) ?>"></div>
    </div>
</div>
