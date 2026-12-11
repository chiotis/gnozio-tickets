<?php
/**
 * A booking's page for its buyer: where the payment stands, what was bought, who comes.
 * @var array $booking @var array|null $event @var array $items @var array $attendees @var array $snapshot
 * @var bool $payable @var bool $polling @var array $notices @var array $tickets
 */
$tickets ??= [];
App\Core\View::share('meta', ['accent' => $event['accent'] ?? null, 'noindex' => true]);
$cur = $booking['currency'];
$amount = static fn (int $c): string => $c < 0 ? '−' . money(-$c, $cur) : ($c === 0 ? t('book.free') : money($c, $cur));
$status = (string) $booking['status'];
if ($status === 'pending_payment' && !$payable && !$polling) {
    $status = 'expired'; // the hold is over; the cron will mark it so
}
$paidCents = (int) $booking['paid_cents'];
$balance = (int) $booking['total_cents'] - $paidCents;
$box = [
    'ok' => 'border-green-300 bg-green-50 text-green-900',
    'wait' => 'border-amber-300 bg-amber-50 text-amber-900',
    'off' => 'border-gray-300 bg-gray-50 text-gray-800',
];
?>
<div class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
    <a href="<?= e(url('/account')) ?>" class="text-sm font-medium text-gray-600 hover:text-gray-900">← <?= e(t('account.bookings')) ?></a>
    <h1 class="mt-3 text-2xl font-bold text-gray-900"><?= e(t('pay.heading.' . ($polling ? 'polling' : $status))) ?></h1>
    <p class="mt-1 text-sm text-gray-600">
        <?= e(t('book.reference')) ?>: <strong class="font-mono text-gray-900"><?= e($booking['ref']) ?></strong>
        <?php if ($event): ?> · <a href="<?= e(url('/e/' . $event['slug'])) ?>" class="underline"><?= e(tr($event['title'])) ?></a><?php endif; ?>
    </p>

    <?php if ($polling): ?>
        <div class="mt-6 rounded-lg border p-4 text-sm <?= $box['wait'] ?>" data-poll-status="<?= e(url('/bookings/' . $booking['ref'] . '/status')) ?>" data-status="<?= e($booking['status']) ?>" role="status">
            <p class="flex items-center gap-2 font-medium">
                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3"/></svg>
                <?= e(t('pay.polling')) ?>
            </p>
            <p class="mt-2 hidden" data-poll-late><?= e(t('pay.polling_late')) ?></p>
        </div>
    <?php elseif ($status === 'pending_payment'): ?>
        <div class="mt-6 rounded-lg border p-4 text-sm <?= $box['wait'] ?>">
            <p><?= e(t('pay.pending', ['amount' => money((int) $booking['due_now_cents'], $cur), 'time' => format_datetime((string) $booking['hold_expires_at'], 'H:i')])) ?></p>
            <form method="post" action="<?= e(url('/bookings/' . $booking['ref'] . '/pay')) ?>" class="mt-3" data-busy="<?= e(t('book.submitting')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="w-full rounded-md bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-700 sm:w-auto"><?= e(t('pay.button', ['amount' => money((int) $booking['due_now_cents'], $cur)])) ?></button>
            </form>
        </div>
    <?php elseif (in_array($status, ['paid', 'deposit_paid', 'confirmed'], true)): ?>
        <div class="mt-6 rounded-lg border p-4 text-sm <?= $box['ok'] ?>"><?= e(t('pay.done.' . $status, ['amount' => money($paidCents, $cur)])) ?></div>
        <?php foreach ($notices as $notice): ?>
            <p class="mt-3 rounded-lg bg-amber-100 p-4 text-sm font-bold text-amber-900"><?= e(tr($notice)) ?></p>
        <?php endforeach; ?>
    <?php elseif ($status === 'conflict'): ?>
        <div class="mt-6 rounded-lg border p-4 text-sm <?= $box['wait'] ?>"><?= e(t('pay.done.conflict', ['amount' => money($paidCents, $cur)])) ?></div>
    <?php else: ?>
        <div class="mt-6 rounded-lg border p-4 text-sm <?= $box['off'] ?>">
            <p><?= e(t('pay.done.' . $status)) ?></p>
            <?php if ($status === 'expired' && $event): ?>
                <a href="<?= e(url('/e/' . $event['slug'] . '/book')) ?>" class="mt-2 inline-block font-semibold underline"><?= e(t('pay.book_again')) ?></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($tickets !== []): ?>
        <h2 class="mt-8 text-lg font-semibold text-gray-900"><?= e(t('tickets.your_tickets')) ?></h2>
        <ul class="mt-2 grid gap-2 sm:grid-cols-2">
            <?php foreach ($tickets as $tk): ?>
                <li><a href="<?= e(url('/t/' . $tk['code'])) ?>" class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 px-4 py-3 text-sm hover:border-gray-400">
                    <span class="min-w-0"><span class="block truncate font-medium text-gray-900"><?= e(trim((string) $tk['holder_name']) !== '' ? (string) $tk['holder_name'] : $tk['type_label']) ?></span>
                        <span class="block text-xs text-gray-500"><?= e($tk['type_label']) ?> · <span class="font-mono"><?= e($tk['short_code']) ?></span></span></span>
                    <span class="shrink-0 font-semibold text-(--accent)"><?= e(t('tickets.open')) ?> →</span></a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if (in_array($status, ['paid', 'deposit_paid', 'confirmed'], true)): ?>
        <a href="<?= e(url('/bookings/' . $booking['ref'] . '/pdf')) ?>" class="mt-4 inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-900 hover:bg-gray-50">⬇ <?= e(t('tickets.download_confirmation')) ?></a>
    <?php endif; ?>

    <div class="mt-6 rounded-xl border border-gray-200 p-5">
        <ul class="divide-y divide-gray-100 text-sm">
            <?php foreach ($items as $item): ?>
                <li class="flex justify-between gap-3 py-2">
                    <span><?= e($item['kind'] === 'code' ? t('book.code_line', ['code' => $item['label']]) : $item['label']) ?><?= (int) $item['quantity'] > 1 ? ' <span class="text-gray-500">× ' . (int) $item['quantity'] . '</span>' : '' ?></span>
                    <span class="tabular-nums"><?= e($amount((int) $item['total_cents'])) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="mt-2 flex justify-between border-t border-gray-200 pt-3 font-semibold"><span><?= e(t('book.total')) ?></span><span><?= e(money((int) $booking['total_cents'], $cur)) ?></span></div>
        <?php if ($paidCents > 0): ?>
            <div class="mt-1 flex justify-between text-sm"><span><?= e(t('bookings.paid')) ?></span><span class="font-semibold"><?= e(money($paidCents, $cur)) ?></span></div>
        <?php else: ?>
            <div class="mt-1 flex justify-between text-sm"><span><?= e($booking['payment_mode'] === 'deposit' ? t('book.deposit_now') : t('book.due_now')) ?></span><span class="font-semibold"><?= e(money((int) $booking['due_now_cents'], $cur)) ?></span></div>
        <?php endif; ?>
        <?php if ($booking['payment_mode'] === 'deposit' && $balance > 0): ?>
            <div class="mt-1 flex justify-between text-sm text-gray-600"><span><?= e(t('book.balance_offline')) ?></span><span><?= e(money($paidCents > 0 ? $balance : (int) $booking['total_cents'] - (int) $booking['due_now_cents'], $cur)) ?></span></div>
            <?php if ($event && tr($event['balance_instructions']) !== ''): ?>
                <p class="mt-3 whitespace-pre-line rounded-md bg-gray-50 p-3 text-sm text-gray-700"><?= e(tr($event['balance_instructions'])) ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <h2 class="mt-8 text-lg font-semibold text-gray-900"><?= e(t('book.attendees')) ?></h2>
    <ul class="mt-2 space-y-2 text-sm">
        <?php foreach ($attendees as $a): ?>
            <li class="rounded-lg border border-gray-200 px-4 py-3"><span class="font-medium"><?= e((string) $a['name']) ?></span> <span class="break-all text-gray-500"><?= e((string) $a['email']) ?></span></li>
        <?php endforeach; ?>
    </ul>
</div>
