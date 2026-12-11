<?php
/**
 * Confirm step of a bulk action: what happens to how many bookings, and its options.
 * @var string $action @var list<int> $ids @var bool $all @var App\Services\Bookings\BookingQuery $query @var int $balance
 * @var ?array $preview merge fields of the first booking @var array $tags @var string $return @var bool $isAdmin
 */
use App\Services\Bookings\BookingActions;
use App\Services\Bookings\BookingExport;

$count = count($ids);
$input = 'block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200';
$lbl = 'mb-1 block text-sm font-medium text-gray-700';
$selection = '';
if ($all) {
    $selection .= '<input type="hidden" name="all" value="1">';
    foreach ($query->toArray(['page' => '', 'per' => '']) as $k => $v) {
        $selection .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
} else {
    $selection .= '<input type="hidden" name="ids" value="' . e(implode(',', $ids)) . '">';
}
$today = local_time(now_utc())->format('Y-m-d');
$cur = 'EUR';
?>
<div class="max-w-2xl space-y-4">
    <a href="<?= e(url($return)) ?>" class="text-sm text-gray-500 hover:text-gray-900">← <?= e(t('bookings.title')) ?></a>
    <div class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-semibold text-gray-900"><?= e(t('bookings.bulk.' . $action)) ?></h2>
        <p class="mt-1 text-sm text-gray-600"><?= e(t('bookings.bulk.count', ['count' => $count])) ?></p>

        <?php if ($action === 'export'): ?>
            <form method="get" action="<?= e(url('/admin/bookings/export')) ?>" class="mt-5 space-y-4">
                <?= $selection ?>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="<?= $lbl ?>"><?= e(t('bookings.export.type')) ?></label>
                        <select name="type" class="<?= $input ?>"><?php foreach (BookingExport::TYPES as $type): ?><option value="<?= e($type) ?>"><?= e(t('bookings.export.' . $type)) ?></option><?php endforeach; ?></select></div>
                    <div><label class="<?= $lbl ?>"><?= e(t('bookings.export.format')) ?></label>
                        <select name="format" class="<?= $input ?>"><option value="xlsx">Excel (.xlsx)</option><option value="csv">CSV</option></select></div>
                </div>
                <?php if ($isAdmin): ?><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sensitive" value="1" class="h-4 w-4"> <?= e(t('bookings.export.sensitive')) ?></label><?php endif; ?>
                <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('bookings.export.download', ['count' => $count])) ?></button>
            </form>
        <?php else: ?>
            <form method="post" action="<?= e(url('/admin/bookings/bulk')) ?>" class="mt-5 space-y-4" data-busy="<?= e(t('bookings.bulk.working')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= e($action) ?>">
                <input type="hidden" name="return" value="<?= e($return) ?>">
                <?= $selection ?>

                <?php if ($action === 'mark_paid'): ?>
                    <p class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-900"><?= e(t('bookings.bulk.mark_paid_help', ['amount' => money($balance, $cur)])) ?></p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.method')) ?></label>
                            <select name="method" class="<?= $input ?>"><?php foreach (BookingActions::METHODS as $m): ?><option value="<?= e($m) ?>"><?= e(t('bookings.pay.method.' . $m)) ?></option><?php endforeach; ?></select></div>
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.date')) ?></label><input type="date" name="paid_on" value="<?= e($today) ?>" class="<?= $input ?>"></div>
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.reference')) ?></label><input name="reference" maxlength="120" class="<?= $input ?>"></div>
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" class="h-4 w-4" checked> <?= e(t('bookings.notify_receipt')) ?></label>
                <?php elseif ($action === 'tag_add' || $action === 'tag_remove'): ?>
                    <div><label class="<?= $lbl ?>"><?= e(t('bookings.tag')) ?></label>
                        <input name="tag" list="bulk-tags" required maxlength="40" class="<?= $input ?>">
                        <datalist id="bulk-tags"><?php foreach ($tags as $tg): ?><option value="<?= e($tg) ?>"><?php endforeach; ?></datalist></div>
                <?php elseif ($action === 'status'): ?>
                    <div><label class="<?= $lbl ?>"><?= e(t('bookings.bulk.new_status')) ?></label>
                        <select name="status" class="<?= $input ?>">
                            <option value="cancelled"><?= e(t('bookings.status.cancelled')) ?></option>
                            <option value="paid"><?= e(t('bookings.status.paid')) ?></option>
                            <option value="deposit_paid"><?= e(t('bookings.status.deposit_paid')) ?></option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500"><?= e(t('bookings.bulk.status_help')) ?></p></div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" class="h-4 w-4"> <?= e(t('bookings.notify_buyer')) ?></label>
                <?php elseif ($action === 'email'): ?>
                    <div><label class="<?= $lbl ?>"><?= e(t('bookings.bulk.template')) ?></label>
                        <select name="template" class="<?= $input ?>" data-email-template>
                            <option value="balance_reminder"><?= e(t('bookings.email.balance_reminder')) ?></option>
                            <option value="custom"><?= e(t('bookings.email.custom')) ?></option>
                            <option value="confirmed"><?= e(t('bookings.email.confirmed')) ?></option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500"><?= e(t('bookings.bulk.email_help')) ?></p></div>
                    <div class="hidden space-y-3" data-custom-email>
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.bulk.subject')) ?></label><input name="subject" maxlength="200" class="<?= $input ?>" value="{{event.title}}: {{booking.ref}}"></div>
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.bulk.body')) ?></label>
                            <textarea name="body" rows="8" class="<?= $input ?>" data-merge-body><?= e(t('bookings.bulk.body_default')) ?></textarea></div>
                        <?php if ($preview): ?>
                            <div class="rounded-md bg-gray-50 p-3 text-xs text-gray-600">
                                <p class="mb-1 font-medium"><?= e(t('bookings.bulk.merge_fields')) ?></p>
                                <dl class="grid grid-cols-1 gap-x-3 sm:grid-cols-2">
                                    <?php foreach ($preview as $field => $value): ?>
                                        <div class="truncate"><dt class="inline font-mono"><?= e($field) ?></dt> <dd class="inline text-gray-900"><?= e(mb_substr($value, 0, 60)) ?></dd></div>
                                    <?php endforeach; ?>
                                </dl>
                                <p class="mt-2 font-medium"><?= e(t('bookings.bulk.preview')) ?></p>
                                <div class="whitespace-pre-line rounded border border-gray-200 bg-white p-2 text-sm text-gray-900" data-merge-preview data-fields="<?= e(json_encode($preview, JSON_UNESCAPED_UNICODE)) ?>"></div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="flex gap-2 border-t border-gray-200 pt-4">
                    <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('bookings.bulk.run', ['count' => $count])) ?></button>
                    <a href="<?= e(url($return)) ?>" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('app.cancel')) ?></a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php App\Core\View::share('meta', ['scripts' => ['admin-bookings.js']]); ?>
