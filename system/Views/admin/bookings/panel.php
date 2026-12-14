<?php
/**
 * Side panel of one booking, loaded into #booking-panel (docs/ADMIN_BOOKINGS.md §2).
 * @var array $b @var ?array $buyer @var ?array $event @var array $items @var array $attendees @var array $answers @var array $payments
 * @var array $emails @var array $notes @var array $history @var array $tags @var array $allTags @var array $codes @var string $return
 * @var string $tab @var bool $isAdmin
 */
use App\Core\Crypto;
use App\Core\View;
use App\Services\Bookings\BookingActions;
use App\Services\Bookings\BookingFields;
use App\Services\Forms\FormDefinition;

$cur = (string) $b['currency'];
$balance = (int) $b['total_cents'] - (int) $b['paid_cents'];
$closed = in_array($b['status'], ['cancelled', 'expired'], true);
$input = 'block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200';
$lbl = 'mb-1 block text-xs font-medium text-gray-600';
$primary = 'rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700';
$secondary = 'rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50';
$action = static fn (string $path): string => e(url('/admin/bookings/' . (int) $b['id'] . $path));
$hidden = csrf_field() . '<input type="hidden" name="return" value="' . e($return) . '">';
$today = local_time(now_utc())->format('Y-m-d');
$amount = static fn (int $c): string => $c < 0 ? '−' . money(-$c, $cur) : money($c, $cur);
$tabs = ['summary' => t('bookings.tab.summary'), 'attendees' => t('bookings.tab.attendees') . ' (' . count($attendees) . ')', 'payments' => t('bookings.tab.payments'),
    'emails' => t('bookings.tab.emails'), 'notes' => t('bookings.tab.notes') . ($notes ? ' (' . count($notes) . ')' : '')];
$tickets ??= [];
$ticketsExpected ??= false;
if ($tickets !== [] || $ticketsExpected) {
    $validTickets = count(array_filter($tickets, static fn ($tk) => $tk['status'] === 'valid'));
    $tabs = array_slice($tabs, 0, 2, true) + ['tickets' => t('tickets.tab') . ' (' . $validTickets . ')'] + array_slice($tabs, 2, null, true);
}
$tab = isset($tabs[$tab]) ? $tab : 'summary';
$methods = array_combine(BookingActions::METHODS, array_map(static fn ($m) => t('bookings.pay.method.' . $m), BookingActions::METHODS));
$select = static function (string $name, array $options, string $value, string $class): string {
    $html = '<select name="' . e($name) . '" class="' . $class . '">';
    foreach ($options as $k => $v) {
        $html .= '<option value="' . e((string) $k) . '"' . ((string) $k === $value ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    return $html . '</select>';
};
// One editable answer (text, select, radio...) as a form control.
$control = static function (string $name, array $field, mixed $raw) use ($input, $select): string {
    $type = $field['type'] ?? 'text';
    if (in_array($type, ['select', 'radio'], true)) {
        $opts = array_map('tr', FormDefinition::options($field));
        return $select($name, ($field['required'] ?? false) ? $opts : ['' => '–'] + $opts, (string) $raw, $input);
    }
    if ($type === 'textarea') {
        return '<textarea name="' . e($name) . '" rows="2" class="' . $input . '">' . e((string) $raw) . '</textarea>';
    }
    $html = ['email' => 'email', 'date' => 'date', 'phone' => 'tel'][$type] ?? 'text';
    return '<input type="' . $html . '" name="' . e($name) . '" value="' . e(is_scalar($raw) ? (string) $raw : '') . '" class="' . $input . '">';
};
?>
<div data-panel-root data-ref="<?= e($b['ref']) ?>" data-booking-id="<?= (int) $b['id'] ?>" data-csrf="<?= e(csrf_token()) ?>">
    <div class="space-y-3 border-b border-gray-200 px-4 py-4 sm:px-6">
        <div class="flex flex-wrap items-center gap-2">
            <?= View::partial('status-badge', ['status' => $b['status']]) ?>
            <span class="text-sm text-gray-600"><?= e(BookingFields::packageLabel($b)) ?><?= $b['occupancy_id'] ? ' · ' . e(BookingFields::occupancyLabel($b)) : '' ?> · <?= e(t('bookings.persons_n', ['n' => (int) $b['persons']])) ?></span>
        </div>
        <?php if ($buyer): ?>
            <p class="text-sm"><span class="font-medium text-gray-900"><?= e($buyer['name']) ?></span>
                · <a href="mailto:<?= e($buyer['email']) ?>" class="text-gray-700 underline"><?= e($buyer['email']) ?></a>
                <?= $buyer['phone'] ? ' · <a href="tel:' . e($buyer['phone']) . '" class="text-gray-700 underline">' . e($buyer['phone']) . '</a>' : '' ?></p>
        <?php endif; ?>
        <dl class="grid grid-cols-3 gap-2 text-sm">
            <div class="rounded-md bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500"><?= e(t('bookings.col.total')) ?></dt><dd class="font-semibold tabular-nums"><?= e(money((int) $b['total_cents'], $cur)) ?></dd></div>
            <div class="rounded-md bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500"><?= e(t('bookings.col.paid')) ?></dt><dd class="font-semibold tabular-nums"><?= e(money((int) $b['paid_cents'], $cur)) ?></dd></div>
            <div class="rounded-md <?= $balance > 0 && !$closed ? 'bg-amber-50' : 'bg-gray-50' ?> px-3 py-2"><dt class="text-xs text-gray-500"><?= e(t('bookings.col.balance')) ?></dt><dd class="font-semibold tabular-nums"><?= $closed ? '–' : e(money(max(0, $balance), $cur)) ?></dd></div>
        </dl>
        <div class="flex flex-wrap items-center gap-1" aria-label="<?= e(t('bookings.col.tags')) ?>">
            <?php foreach ($tags as $tg): ?>
                <form method="post" action="<?= $action('/tags') ?>" class="inline"><?= $hidden ?><input type="hidden" name="remove" value="<?= e($tg) ?>">
                    <button type="submit" class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800 hover:bg-amber-100" title="<?= e(t('app.remove')) ?>"><?= e($tg) ?> ✕</button></form>
            <?php endforeach; ?>
            <form method="post" action="<?= $action('/tags') ?>" class="inline-flex items-center gap-1"><?= $hidden ?>
                <input name="tag" list="tag-suggestions" maxlength="40" placeholder="+ <?= e(t('bookings.add_tag')) ?>" class="w-28 rounded-full border border-dashed border-gray-300 px-2 py-0.5 text-xs focus:outline-none focus:ring-2 focus:ring-gray-200" aria-label="<?= e(t('bookings.add_tag')) ?>">
                <datalist id="tag-suggestions"><?php foreach ($allTags as $tg): ?><option value="<?= e($tg) ?>"><?php endforeach; ?></datalist>
            </form>
        </div>
    </div>

    <div class="sticky top-0 z-10 flex gap-1 overflow-x-auto border-b border-gray-200 bg-white px-4 sm:px-6" role="tablist">
        <?php foreach ($tabs as $key => $label): ?>
            <button type="button" role="tab" data-tab-button="<?= e($key) ?>" aria-selected="<?= $key === $tab ? 'true' : 'false' ?>"
                    class="whitespace-nowrap border-b-2 px-3 py-2 text-sm font-medium <?= $key === $tab ? 'border-gray-900 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-900' ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
    </div>

    <div class="px-4 py-5 sm:px-6">
        <!-- Summary -->
        <section data-tab-panel="summary" class="<?= $tab === 'summary' ? '' : 'hidden ' ?>space-y-5">
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <dt class="text-gray-500"><?= e(t('bookings.col.event')) ?></dt><dd><?= e($event ? tr($event['title']) : '') ?></dd>
                <dt class="text-gray-500"><?= e(t('bookings.col.created')) ?></dt><dd><?= e(format_datetime($b['created_at'])) ?></dd>
                <?php if ($b['confirmed_at']): ?><dt class="text-gray-500"><?= e(t('bookings.confirmed_at')) ?></dt><dd><?= e(format_datetime($b['confirmed_at'])) ?></dd><?php endif; ?>
                <?php if ($b['cancelled_at']): ?><dt class="text-gray-500"><?= e(t('bookings.cancelled_at')) ?></dt><dd><?= e(format_datetime($b['cancelled_at'])) ?></dd><?php endif; ?>
                <dt class="text-gray-500"><?= e(t('bookings.payment_mode')) ?></dt><dd><?= e(t('bookings.mode.' . $b['payment_mode'])) ?></dd>
                <?php if ($b['tier_label']): ?><dt class="text-gray-500"><?= e(t('bookings.tier')) ?></dt><dd><?= e($b['tier_label']) ?></dd><?php endif; ?>
                <?php if ($codes): ?><dt class="text-gray-500"><?= e(t('bookings.col.code')) ?></dt><dd><?= e(implode(', ', array_map(static fn ($c) => $c['code'] . ($c['booker'] ? ' (' . $c['booker'] . ')' : ''), $codes))) ?></dd><?php endif; ?>
                <dt class="text-gray-500"><?= e(t('bookings.locale')) ?></dt><dd><?= e(strtoupper((string) $b['locale'])) ?></dd>
            </dl>

            <div>
                <h3 class="mb-2 text-sm font-semibold text-gray-900"><?= e(t('bookings.price_breakdown')) ?></h3>
                <table class="w-full text-sm">
                    <?php foreach ($items as $item): ?>
                        <tr class="border-b border-gray-100"><td class="py-1.5"><?= e($item['kind'] === 'code' ? t('book.code_line', ['code' => $item['label']]) : $item['label']) ?><?= (int) $item['quantity'] > 1 ? ' × ' . (int) $item['quantity'] : '' ?></td>
                            <td class="py-1.5 text-right tabular-nums"><?= e($amount((int) $item['total_cents'])) ?></td></tr>
                    <?php endforeach; ?>
                    <tr><td class="pt-2 font-semibold"><?= e(t('book.total')) ?></td><td class="pt-2 text-right font-semibold tabular-nums"><?= e(money((int) $b['total_cents'], $cur)) ?></td></tr>
                    <?php if ($b['payment_mode'] === 'deposit'): ?>
                        <tr><td class="text-gray-500"><?= e(t('bookings.due_online')) ?></td><td class="text-right tabular-nums text-gray-500"><?= e(money((int) $b['due_now_cents'], $cur)) ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>

            <?php if ($answers): ?>
                <form method="post" action="<?= $action('/answers') ?>" class="space-y-3">
                    <?= $hidden ?>
                    <h3 class="text-sm font-semibold text-gray-900"><?= e(t('bookings.details')) ?></h3>
                    <?php foreach ($answers as $id => $a): ?>
                        <div><label class="<?= $lbl ?>"><?= e($a['label']) ?></label><?= !empty($a['sensitive'])
                            ? '<p class="py-2 font-mono text-sm" title="' . e(t('bookings.sensitive_export_only')) . '">' . e($a['value'] !== '' ? $a['value'] : '–') . '</p>'
                            : $control('answers[' . $id . ']', $a['field'], $a['raw']) ?></div>
                    <?php endforeach; ?>
                    <button type="submit" class="<?= $secondary ?>"><?= e(t('app.save')) ?></button>
                </form>
            <?php endif; ?>

            <?php if ($isAdmin && $b['status'] !== 'cancelled' && $b['status'] !== 'expired'): ?>
                <div class="space-y-3 rounded-lg border border-gray-200 p-4">
                    <?php if (isset(BookingActions::RESOLVE[$b['status']])): ?>
                        <form method="post" action="<?= $action('/status') ?>" class="flex flex-wrap items-end gap-2">
                            <?= $hidden ?>
                            <div class="flex-1"><label class="<?= $lbl ?>"><?= e(t('bookings.resolve_conflict')) ?></label>
                                <?= $select('status', array_combine(BookingActions::RESOLVE[$b['status']], array_map(static fn ($s) => t('bookings.status.' . $s), BookingActions::RESOLVE[$b['status']])), $balance > 0 ? 'deposit_paid' : 'paid', $input) ?></div>
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" class="h-4 w-4" checked> <?= e(t('bookings.notify_buyer')) ?></label>
                            <button type="submit" class="<?= $secondary ?>"><?= e(t('app.save')) ?></button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="<?= $action('/cancel') ?>" data-confirm="<?= e(t('bookings.confirm_cancel', ['ref' => $b['ref']])) ?>" class="flex flex-wrap items-center justify-between gap-2">
                        <?= $hidden ?>
                        <div>
                            <p class="text-sm font-medium text-gray-900"><?= e(t('bookings.cancel')) ?></p>
                            <p class="text-xs text-gray-500"><?= e(t('bookings.cancel_help')) ?></p>
                            <label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" class="h-4 w-4" checked> <?= e(t('bookings.notify_buyer')) ?></label>
                        </div>
                        <button type="submit" class="rounded-md border border-red-300 bg-white px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"><?= e(t('bookings.cancel')) ?></button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <!-- Attendees -->
        <section data-tab-panel="attendees" class="<?= $tab === 'attendees' ? '' : 'hidden ' ?>space-y-4">
            <?php foreach ($attendees as $a): $other = BookingFields::attendeeAnswers($b, $a); $id = BookingFields::idNumber($a); $addonsOf = BookingFields::attendeeAddons($b, $a); ?>
                <form method="post" action="<?= $action('/attendees/' . (int) $a['id']) ?>" class="space-y-3 rounded-lg border border-gray-200 p-4">
                    <?= $hidden ?>
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold text-gray-900"><?= e(t('bookings.attendee_n', ['n' => (int) $a['position']])) ?></h3>
                        <?php if ($addonsOf): ?><span class="text-xs text-indigo-800"><?= e(implode(', ', $addonsOf)) ?></span><?php endif; ?>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.att.name')) ?></label><input name="name" value="<?= e((string) $a['name']) ?>" class="<?= $input ?>"></div>
                        <div><label class="<?= $lbl ?>">Email</label><input type="email" name="email" value="<?= e((string) $a['email']) ?>" class="<?= $input ?>"></div>
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.att.phone')) ?></label><input type="tel" name="phone" value="<?= e((string) $a['phone']) ?>" class="<?= $input ?>"></div>
                        <?php $hasSensitive = false; foreach ($other as $fid => $o): ?>
                            <div><label class="<?= $lbl ?>"><?= e($o['label']) ?></label>
                                <?php if (!empty($o['sensitive'])): $hasSensitive = $hasSensitive || $o['value'] !== ''; ?>
                                    <p class="py-2 font-mono text-sm" data-reveal-answer="<?= e((string) $fid) ?>"><?= e($o['value'] !== '' ? $o['value'] : '–') ?></p>
                                <?php else: ?>
                                    <?= in_array($o['field']['type'] ?? '', BookingFields::EDITABLE, true) ? $control('answers[' . $fid . ']', $o['field'], $o['raw']) : '<p class="py-2 text-sm">' . e($o['value']) . '</p>' ?>
                                <?php endif; ?></div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($id !== '' || $a['birth_date'] || $hasSensitive): ?>
                        <div class="rounded-md bg-gray-50 p-3 text-sm">
                            <p class="<?= $lbl ?>"><?= e(t('bookings.sensitive')) ?></p>
                            <p><?= e(t('bookings.att.id_number')) ?>: <span class="font-mono" data-reveal-id><?= e(Crypto::mask($id)) ?></span>
                                · <?= e(t('bookings.att.birth_date')) ?>: <span data-reveal-birth>••••</span></p>
                            <?php if ($isAdmin): ?>
                                <button type="button" class="mt-2 text-xs font-medium underline" data-reveal="<?= $action('/attendees/' . (int) $a['id'] . '/reveal') ?>"><?= e(t('bookings.reveal')) ?></button>
                                <div class="mt-2 hidden grid-cols-1 gap-3 sm:grid-cols-2" data-reveal-edit>
                                    <div><label class="<?= $lbl ?>"><?= e(t('bookings.att.id_number')) ?></label><input name="id_doc_number" value="" autocomplete="off" class="<?= $input ?>" placeholder="<?= e(t('bookings.keep_empty')) ?>"></div>
                                    <div><label class="<?= $lbl ?>"><?= e(t('bookings.att.birth_date')) ?></label><input type="date" name="birth_date" value="<?= e((string) $a['birth_date']) ?>" class="<?= $input ?>"></div>
                                </div>
                            <?php else: ?>
                                <p class="mt-1 text-xs text-gray-500"><?= e(t('bookings.sensitive_admin_only')) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <button type="submit" class="<?= $secondary ?>"><?= e(t('app.save')) ?></button>
                </form>
            <?php endforeach; ?>
        </section>

        <!-- Payments -->
        <section data-tab-panel="payments" class="<?= $tab === 'payments' ? '' : 'hidden ' ?>space-y-5">
            <?php if ($balance > 0 && in_array($b['status'], BookingActions::BALANCE_STATUSES, true)): ?>
                <form method="post" action="<?= $action('/balance') ?>" class="space-y-3 rounded-lg border-2 border-green-600 p-4">
                    <?= $hidden ?>
                    <h3 class="text-sm font-semibold text-gray-900"><?= e(t('bookings.mark_balance_paid')) ?>: <?= e(money($balance, $cur)) ?></h3>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.method')) ?></label><?= $select('method', $methods, 'bank', $input) ?></div>
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.date')) ?></label><input type="date" name="paid_on" value="<?= e($today) ?>" class="<?= $input ?>"></div>
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.reference')) ?></label><input name="reference" maxlength="120" class="<?= $input ?>"></div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" class="h-4 w-4" checked> <?= e(t('bookings.notify_receipt')) ?></label>
                        <button type="submit" class="rounded-md bg-green-700 px-4 py-2 text-sm font-semibold text-white hover:bg-green-800"><?= e(t('bookings.mark_balance_paid')) ?></button>
                    </div>
                </form>
            <?php endif; ?>

            <?php if ($payments): ?>
                <ul class="divide-y divide-gray-100 rounded-lg border border-gray-200 text-sm">
                    <?php foreach ($payments as $p): ?>
                        <li class="flex flex-wrap items-start justify-between gap-2 px-4 py-3">
                            <div>
                                <p class="font-medium text-gray-900"><?= e(t('bookings.pay.kind.' . $p['kind'])) ?> · <?= e(t('bookings.pay.method.' . $p['method'])) ?></p>
                                <p class="text-xs text-gray-500"><?= e(format_datetime($p['paid_at'] ?: $p['created_at'])) ?>
                                    <?= $p['viva_order_code'] ? ' · ' . e(t('bookings.pay.order_code')) . ' <span class="font-mono">' . e($p['viva_order_code']) . '</span>' : '' ?>
                                    <?= $p['viva_transaction_id'] ? ' · <span class="font-mono">' . e($p['viva_transaction_id']) . '</span>' : '' ?>
                                    <?= $p['reference'] ? ' · ' . e($p['reference']) : '' ?>
                                    <?= $p['recorded_name'] ? ' · ' . e(t('bookings.pay.by', ['name' => $p['recorded_name']])) : '' ?></p>
                                <?php if ($p['note']): ?><p class="mt-1 text-xs text-gray-700"><?= e($p['note']) ?></p><?php endif; ?>
                            </div>
                            <div class="text-right">
                                <p class="font-semibold tabular-nums"><?= e(money((int) $p['amount_cents'], (string) $p['currency'])) ?></p>
                                <p class="text-xs <?= $p['status'] === 'succeeded' ? 'text-green-700' : 'text-gray-500' ?>"><?= e(t('bookings.pay.status.' . $p['status'])) ?></p>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="text-sm text-gray-500"><?= e(t('bookings.no_payments')) ?></p>
            <?php endif; ?>

            <?php if ($b['status'] !== 'cancelled'): ?>
                <details class="rounded-lg border border-gray-200 p-4">
                    <summary class="cursor-pointer text-sm font-semibold text-gray-900"><?= e(t('bookings.record_payment')) ?></summary>
                    <form method="post" action="<?= $action('/payments') ?>" class="mt-3 space-y-3">
                        <?= $hidden ?>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.amount')) ?> (<?= e($cur) ?>)</label><input name="amount" inputmode="decimal" required class="<?= $input ?>" placeholder="0,00"></div>
                            <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.method')) ?></label><?= $select('method', $methods, 'bank', $input) ?></div>
                            <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.date')) ?></label><input type="date" name="paid_on" value="<?= e($today) ?>" class="<?= $input ?>"></div>
                            <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.reference')) ?></label><input name="reference" maxlength="120" class="<?= $input ?>"></div>
                        </div>
                        <div><label class="<?= $lbl ?>"><?= e(t('bookings.pay.note')) ?></label><input name="note" maxlength="500" class="<?= $input ?>"></div>
                        <?php if (in_array($b['status'], ['pending_payment', 'expired'], true)): ?><p class="text-xs text-amber-800"><?= e(t('bookings.record_confirms')) ?></p><?php endif; ?>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify" value="1" class="h-4 w-4" checked> <?= e(t('bookings.notify_buyer')) ?></label>
                            <button type="submit" class="<?= $primary ?>"><?= e(t('bookings.record_payment')) ?></button>
                        </div>
                    </form>
                </details>
            <?php endif; ?>
        </section>

        <!-- Emails -->
        <section data-tab-panel="emails" class="<?= $tab === 'emails' ? '' : 'hidden ' ?>space-y-5">
            <form method="post" action="<?= $action('/email') ?>" class="flex flex-wrap items-end gap-2 rounded-lg border border-gray-200 p-4">
                <?= $hidden ?>
                <div class="min-w-[12rem] flex-1"><label class="<?= $lbl ?>"><?= e(t('bookings.send_email')) ?></label>
                    <?= $select('template', array_combine(BookingActions::RESENDABLE, array_map(static fn ($tpl) => t('bookings.email.' . $tpl), BookingActions::RESENDABLE)),
                        match ($b['status']) { 'pending_payment' => 'received', 'cancelled' => 'cancelled', 'deposit_paid' => 'balance_reminder', default => 'confirmed' }, $input) ?></div>
                <button type="submit" class="<?= $primary ?>"><?= e(t('bookings.send')) ?></button>
            </form>
            <?php if ($emails): ?>
                <ul class="divide-y divide-gray-100 rounded-lg border border-gray-200 text-sm">
                    <?php foreach ($emails as $m): ?>
                        <li class="flex items-start justify-between gap-2 px-4 py-3">
                            <div><p class="font-medium text-gray-900"><?= e($m['subject']) ?></p>
                                <p class="text-xs text-gray-500"><?= e(format_datetime($m['created_at'])) ?> · <?= e($m['to']) ?> · <span class="font-mono"><?= e($m['template']) ?></span></p>
                                <?php if ($m['error']): ?><p class="mt-1 text-xs text-red-700"><?= e($m['error']) ?></p><?php endif; ?></div>
                            <div class="flex shrink-0 flex-col items-end gap-1.5">
                                <span class="rounded px-2 py-0.5 text-xs <?= $m['status'] === 'sent' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>"><?= e(t('bookings.email_status.' . $m['status'])) ?></span>
                                <?php if ($m['has_html']): ?>
                                    <button type="button" class="rounded-md border border-gray-300 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50"
                                        data-email-preview="<?= e(url('/admin/emails/' . (int) $m['id'] . '/preview')) ?>" data-email-subject="<?= e($m['subject']) ?>"><?= e(t('emails.preview')) ?></button>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="text-sm text-gray-500"><?= e(t('bookings.no_emails')) ?></p>
            <?php endif; ?>
        </section>

        <!-- Notes and history -->
        <?php if (isset($tabs['tickets'])): ?>
        <!-- Tickets (M7) -->
        <section data-tab-panel="tickets" class="<?= $tab === 'tickets' ? '' : 'hidden ' ?>space-y-4">
            <div class="flex flex-wrap items-center gap-2">
                <?php if (in_array($b['status'], App\Models\Booking::CONSUMING, true)): ?>
                    <a href="<?= e(url('/bookings/' . $b['ref'] . '/pdf')) ?>" target="_blank" rel="noopener" class="<?= $secondary ?>"><?= e(t('tickets.download_confirmation')) ?></a>
                    <form method="post" action="<?= $action('/tickets/issue') ?>"><?= $hidden ?><button type="submit" class="<?= $secondary ?>"><?= e(t('tickets.issue_missing')) ?></button></form>
                <?php else: ?>
                    <p class="text-sm text-gray-600"><?= e(t('tickets.only_confirmed')) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($tickets === []): ?>
                <p class="rounded-lg bg-gray-50 p-4 text-sm text-gray-600"><?= e(t('tickets.none_yet')) ?></p>
            <?php endif; ?>
            <?php foreach ($tickets as $tk): $isValid = $tk['status'] === 'valid'; ?>
                <div class="rounded-lg border <?= $isValid ? 'border-gray-200' : 'border-gray-100 bg-gray-50 opacity-70' ?> p-4 text-sm">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <p class="font-semibold text-gray-900"><?= (int) $tk['position'] ?>. <?= e(trim((string) $tk['holder_name']) !== '' ? (string) $tk['holder_name'] : '—') ?>
                            <span class="font-normal text-gray-500">· <?= e($tk['type_label']) ?></span></p>
                        <span class="font-mono text-xs <?= $isValid ? 'text-gray-700' : 'text-gray-500 line-through' ?>"><?= e($tk['short_code']) ?></span>
                    </div>
                    <p class="mt-1 text-xs text-gray-500"><?= e($isValid ? t('tickets.issued_at', ['date' => format_datetime($tk['issued_at'])]) : t('tickets.voided_at', ['date' => format_datetime((string) $tk['voided_at'])])) ?></p>
                    <?php if ($isValid): ?>
                        <div class="mt-3 flex flex-wrap items-end gap-2">
                            <a href="<?= e(url('/t/' . $tk['code'])) ?>" target="_blank" rel="noopener" class="<?= $secondary ?>"><?= e(t('tickets.open')) ?></a>
                            <form method="post" action="<?= $action('/tickets/' . (int) $tk['id'] . '/rename') ?>" class="flex items-end gap-2"><?= $hidden ?>
                                <label class="sr-only" for="tk-name-<?= (int) $tk['id'] ?>"><?= e(t('tickets.holder')) ?></label>
                                <input id="tk-name-<?= (int) $tk['id'] ?>" name="holder_name" value="<?= e((string) $tk['holder_name']) ?>" maxlength="120" required class="w-44 rounded-md border border-gray-300 px-2 py-1.5 text-sm">
                                <button type="submit" class="<?= $secondary ?>"><?= e(t('tickets.rename')) ?></button>
                            </form>
                            <form method="post" action="<?= $action('/tickets/' . (int) $tk['id'] . '/reissue') ?>" data-confirm="<?= e(t('tickets.reissue_confirm')) ?>"><?= $hidden ?>
                                <input type="hidden" name="notify" value="1"><button type="submit" class="<?= $secondary ?>"><?= e(t('tickets.reissue')) ?></button></form>
                            <?php if (App\Core\Auth::hasRole('admin')): ?>
                                <form method="post" action="<?= $action('/tickets/' . (int) $tk['id'] . '/void') ?>" data-confirm="<?= e(t('tickets.void_confirm')) ?>"><?= $hidden ?>
                                    <button type="submit" class="rounded-md border border-red-200 bg-white px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"><?= e(t('tickets.void')) ?></button></form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <section data-tab-panel="notes" class="<?= $tab === 'notes' ? '' : 'hidden ' ?>space-y-5">
            <form method="post" action="<?= $action('/notes') ?>" class="space-y-2">
                <?= $hidden ?>
                <label class="<?= $lbl ?>" for="note-body"><?= e(t('bookings.add_note')) ?></label>
                <textarea id="note-body" name="body" rows="3" required maxlength="5000" class="<?= $input ?>" placeholder="<?= e(t('bookings.note_placeholder')) ?>"></textarea>
                <button type="submit" class="<?= $primary ?>"><?= e(t('bookings.add_note')) ?></button>
            </form>
            <?php foreach ($notes as $n): ?>
                <div class="rounded-lg bg-amber-50 px-4 py-3 text-sm">
                    <p class="whitespace-pre-line text-gray-900"><?= e($n['body']) ?></p>
                    <p class="mt-1 text-xs text-gray-500"><?= e((string) $n['author']) ?> · <?= e(format_datetime($n['created_at'])) ?></p>
                </div>
            <?php endforeach; ?>
            <div>
                <h3 class="mb-2 text-sm font-semibold text-gray-900"><?= e(t('bookings.history')) ?></h3>
                <ol class="space-y-2 border-l border-gray-200 pl-4 text-sm">
                    <?php foreach ($history as $h): $diff = json_decode((string) $h['diff_json'], true) ?: []; ?>
                        <li>
                            <?php $label = t('bookings.audit.' . $h['action']); ?>
                            <p class="text-gray-900"><?= e(str_starts_with($label, 'bookings.audit.') ? $h['action'] : $label) ?>
                                <?php if ($diff): ?><span class="text-xs text-gray-500"><?= e(implode(', ', array_map(static fn ($k, $v) => $k . ': ' . (is_array($v) ? implode(' → ', array_map('strval', $v)) : (is_bool($v) ? ($v ? '✓' : '✗') : (string) $v)), array_keys($diff), $diff))) ?></span><?php endif; ?></p>
                            <p class="text-xs text-gray-500"><?= e(format_datetime($h['created_at'])) ?><?= $h['author'] ? ' · ' . e($h['author']) : '' ?></p>
                        </li>
                    <?php endforeach; ?>
                    <li><p class="text-gray-900"><?= e(t('bookings.audit.created')) ?></p><p class="text-xs text-gray-500"><?= e(format_datetime($b['created_at'])) ?></p></li>
                </ol>
            </div>
        </section>
    </div>
</div>
