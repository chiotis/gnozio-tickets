<?php
/**
 * A booking after "Continue to payment". Online payment (Viva) arrives in M3; until then the
 * booking waits in pending_payment and its hold expires.
 * @var array $booking @var array|null $event @var array $items @var array $attendees @var array $snapshot
 */
App\Core\View::share('meta', ['accent' => $event['accent'] ?? null, 'noindex' => true]);
$cur = $booking['currency'];
$amount = static fn (int $c): string => $c < 0 ? '−' . money(-$c, $cur) : ($c === 0 ? t('book.free') : money($c, $cur));
?>
<div class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
    <?php if ($event): ?>
        <a href="<?= e(url('/e/' . $event['slug'])) ?>" class="text-sm font-medium text-gray-600 hover:text-gray-900">← <?= e(tr($event['title'])) ?></a>
    <?php endif; ?>
    <h1 class="mt-3 text-2xl font-bold text-gray-900"><?= e(t('book.result_heading')) ?></h1>
    <p class="mt-1 text-sm text-gray-600"><?= e(t('book.reference')) ?>: <strong class="font-mono text-gray-900"><?= e($booking['ref']) ?></strong></p>

    <div class="mt-6 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
        <?= e(t('book.payment_soon')) ?>
    </div>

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
        <div class="mt-1 flex justify-between text-sm"><span><?= e($booking['payment_mode'] === 'deposit' ? t('book.deposit_now') : t('book.due_now')) ?></span><span class="font-semibold"><?= e(money((int) $booking['due_now_cents'], $cur)) ?></span></div>
        <?php if ($booking['payment_mode'] === 'deposit'): ?>
            <div class="mt-1 flex justify-between text-sm text-gray-600"><span><?= e(t('book.balance_offline')) ?></span><span><?= e(money((int) $booking['total_cents'] - (int) $booking['due_now_cents'], $cur)) ?></span></div>
            <?php if ($event && tr($event['balance_instructions']) !== ''): ?>
                <p class="mt-3 whitespace-pre-line rounded-md bg-gray-50 p-3 text-sm text-gray-700"><?= e(tr($event['balance_instructions'])) ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <h2 class="mt-8 text-lg font-semibold text-gray-900"><?= e(t('book.attendees')) ?></h2>
    <ul class="mt-2 space-y-2 text-sm">
        <?php foreach ($attendees as $a): ?>
            <li class="rounded-lg border border-gray-200 px-4 py-3"><span class="font-medium"><?= e((string) $a['name']) ?></span> <span class="text-gray-500"><?= e((string) $a['email']) ?></span></li>
        <?php endforeach; ?>
    </ul>
</div>
