<?php
/** Discount / booker codes. @var array $codes @var array $events @var string $q */
use App\Controllers\Admin\EventsController as EC;
use App\Core\View;

$tz = (string) config('app.timezone', 'Europe/Athens');
$input = 'block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200';
$lbl = 'mb-1 block text-sm font-medium text-gray-700';
$now = gmdate('Y-m-d\TH:i:s\Z');
$pill = static fn (string $tone, string $text): string => '<span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ' . [
    'green' => 'bg-green-50 text-green-800', 'amber' => 'bg-amber-50 text-amber-800', 'gray' => 'bg-gray-100 text-gray-600'][$tone] . '">' . e($text) . '</span>';
$status = static function (array $c) use ($now, $pill): string {
    if (!$c['active']) {
        return $pill('gray', t('codes.status.inactive'));
    }
    if ($c['valid_until'] !== null && $c['valid_until'] !== '' && $c['valid_until'] < $now) {
        return $pill('amber', t('codes.status.expired'));
    }
    if ($c['valid_from'] !== null && $c['valid_from'] !== '' && $c['valid_from'] > $now) {
        return $pill('amber', t('codes.status.not_yet'));
    }
    if ($c['max_uses'] !== null && (int) $c['uses'] >= (int) $c['max_uses']) {
        return $pill('amber', t('codes.status.used_up'));
    }
    return $pill('green', t('codes.status.active'));
};
$formBody = static function (?array $c) use ($events, $tz, $input, $lbl): string {
    $c ??= ['id' => null, 'event_id' => null, 'code' => '', 'booker' => '', 'type' => 'fixed', 'amount' => 500, 'per' => 'booking', 'valid_from' => null,
        'valid_until' => null, 'packages_json' => '[]', 'max_uses' => null, 'stackable' => 1, 'priority' => 0, 'active' => 1];
    $amount = $c['type'] === 'percent' ? (string) $c['amount'] : number_format((int) $c['amount'] / 100, 2, '.', '');
    $sel = static fn ($a, $b) => (string) $a === (string) $b ? ' selected' : '';
    ob_start(); ?>
    <form method="post" action="<?= e(url('/admin/codes' . ($c['id'] ? '/' . $c['id'] : ''))) ?>" class="space-y-4">
        <?= csrf_field() ?>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="<?= $lbl ?>"><?= e(t('codes.code')) ?></label><input name="code" value="<?= e($c['code']) ?>" required class="<?= $input ?> font-mono uppercase"></div>
            <div><label class="<?= $lbl ?>"><?= e(t('codes.booker')) ?></label><input name="booker" value="<?= e((string) $c['booker']) ?>" class="<?= $input ?>"></div>
        </div>
        <div><label class="<?= $lbl ?>"><?= e(t('codes.event')) ?></label>
            <select name="event_id" class="<?= $input ?>"><option value=""><?= e(t('codes.all_events')) ?></option>
                <?php foreach ($events as $ev): ?><option value="<?= (int) $ev['id'] ?>"<?= $sel($ev['id'], $c['event_id']) ?>><?= e($ev['title']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="grid grid-cols-3 gap-4">
            <div><label class="<?= $lbl ?>"><?= e(t('codes.type')) ?></label>
                <select name="type" class="<?= $input ?>"><option value="fixed"<?= $sel('fixed', $c['type']) ?>><?= e(t('codes.type.fixed')) ?></option><option value="percent"<?= $sel('percent', $c['type']) ?>>%</option></select></div>
            <div><label class="<?= $lbl ?>"><?= e(t('codes.amount')) ?></label><input name="amount" value="<?= e($amount) ?>" inputmode="decimal" required class="<?= $input ?>"></div>
            <div><label class="<?= $lbl ?>"><?= e(t('codes.per')) ?></label>
                <select name="per" class="<?= $input ?>"><option value="booking"<?= $sel('booking', $c['per']) ?>><?= e(t('codes.per.booking')) ?></option><option value="person"<?= $sel('person', $c['per']) ?>><?= e(t('codes.per.person')) ?></option></select></div>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="<?= $lbl ?>"><?= e(t('codes.valid_from')) ?></label><input type="datetime-local" name="valid_from" value="<?= e(EC::fromUtc($c['valid_from'], $tz)) ?>" class="<?= $input ?>"></div>
            <div><label class="<?= $lbl ?>"><?= e(t('codes.valid_until')) ?></label><input type="datetime-local" name="valid_until" value="<?= e(EC::fromUtc($c['valid_until'], $tz)) ?>" class="<?= $input ?>"></div>
        </div>
        <div><label class="<?= $lbl ?>"><?= e(t('codes.packages')) ?></label><input name="packages" value="<?= e(implode(', ', json_decode((string) $c['packages_json'], true) ?: [])) ?>" class="<?= $input ?> font-mono" placeholder="three_day, five_day">
            <p class="mt-1 text-xs text-gray-500"><?= e(t('codes.packages_help')) ?></p></div>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="<?= $lbl ?>"><?= e(t('codes.max_uses')) ?></label><input type="number" min="1" name="max_uses" value="<?= e((string) $c['max_uses']) ?>" class="<?= $input ?>"></div>
            <div><label class="<?= $lbl ?>"><?= e(t('codes.priority')) ?></label><input type="number" name="priority" value="<?= e((string) $c['priority']) ?>" class="<?= $input ?>"></div>
        </div>
        <div><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="stackable" value="1"<?= $c['stackable'] ? ' checked' : '' ?> class="h-4 w-4"> <?= e(t('codes.stackable')) ?></label>
            <p class="mt-1 text-xs text-gray-500"><?= e(t('codes.stackable_help')) ?></p></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="active" value="1"<?= $c['active'] ? ' checked' : '' ?> class="h-4 w-4"> <?= e(t('codes.active')) ?></label>
        <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
            <button type="button" data-canvas-close class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('app.cancel')) ?></button>
            <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
        </div>
    </form>
    <?php return (string) ob_get_clean();
};
?>
<div class="max-w-5xl space-y-4">
    <div class="flex items-center justify-between gap-3">
        <p class="text-sm text-gray-600"><?= e(t('codes.intro')) ?></p>
        <div class="flex shrink-0 items-center gap-2">
            <button type="button" data-toggle="code-filters" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 <?= $q !== '' ? 'ring-2 ring-gray-900' : '' ?>"><?= e(t('app.filter')) ?></button>
            <button type="button" data-canvas-open="code-new" class="rounded-md bg-gray-900 px-3 py-2 text-sm font-semibold text-white hover:bg-gray-700">+ <?= e(t('codes.new')) ?></button>
        </div>
    </div>
    <form id="code-filters" method="get" action="<?= e(url('/admin/codes')) ?>" class="<?= $q !== '' ? '' : 'hidden ' ?>flex items-end gap-3 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
        <div class="flex-1"><?= View::partial('field', ['name' => 'q', 'label' => t('app.search'), 'value' => $q]) ?></div>
        <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white"><?= e(t('app.apply')) ?></button>
    </form>
    <?php if (!$codes): ?>
        <div class="rounded-lg border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-600"><?= e(t('codes.empty')) ?></div>
    <?php else: ?>
        <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-3"><?= e(t('codes.code')) ?></th><th class="px-4 py-3"><?= e(t('codes.booker')) ?></th><th class="px-4 py-3"><?= e(t('codes.amount')) ?></th>
                        <th class="hidden px-4 py-3 md:table-cell"><?= e(t('codes.event')) ?></th><th class="px-4 py-3"><?= e(t('codes.uses')) ?></th>
                        <th class="px-4 py-3"><?= e(t('codes.col.stackable')) ?></th><th class="px-4 py-3"><?= e(t('codes.col.status')) ?></th><th class="px-4 py-3 text-right"><span class="sr-only"><?= e(t('app.actions')) ?></span></th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($codes as $c): ?>
                        <tr class="<?= $c['active'] ? '' : 'text-gray-500' ?>">
                            <td class="px-4 py-3 font-mono font-semibold"><?= e($c['code']) ?></td>
                            <td class="px-4 py-3"><?= e((string) $c['booker']) ?></td>
                            <td class="whitespace-nowrap px-4 py-3">−<?= e($c['type'] === 'percent' ? $c['amount'] . '%' : money((int) $c['amount'])) ?> <span class="text-xs text-gray-500"><?= e($c['type'] === 'fixed' ? t('codes.per.' . $c['per']) : '') ?></span></td>
                            <td class="hidden px-4 py-3 md:table-cell"><?= e($c['event_title'] ?? t('codes.all_events')) ?></td>
                            <td class="px-4 py-3 tabular-nums"><?= (int) $c['uses'] ?><?= $c['max_uses'] !== null ? ' / ' . (int) $c['max_uses'] : '' ?></td>
                            <td class="px-4 py-3" data-col="stackable"><?= $c['stackable'] ? $pill('green', t('app.yes')) : $pill('gray', t('app.no')) ?></td>
                            <td class="whitespace-nowrap px-4 py-3" data-col="status"><?= $status($c) ?></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <button type="button" data-canvas-open="code-<?= (int) $c['id'] ?>" class="inline-flex rounded p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-900" title="<?= e(t('app.edit')) ?>" aria-label="<?= e(t('app.edit')) ?>">✎</button>
                                <form method="post" action="<?= e(url('/admin/codes/' . $c['id'] . '/delete')) ?>" class="inline" data-confirm="<?= e(t('codes.confirm_delete', ['code' => $c['code']])) ?>">
                                    <?= csrf_field() ?><button type="submit" class="inline-flex rounded p-1.5 text-gray-500 hover:bg-red-50 hover:text-red-700" title="<?= e(t('app.delete')) ?>" aria-label="<?= e(t('app.delete')) ?>">🗑</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?= View::partial('offcanvas', ['id' => 'code-new', 'title' => t('codes.new'), 'body' => $formBody(null)]) ?>
<?php foreach ($codes as $c): ?>
    <?= View::partial('offcanvas', ['id' => 'code-' . $c['id'], 'title' => $c['code'], 'body' => $formBody($c)]) ?>
<?php endforeach; ?>
