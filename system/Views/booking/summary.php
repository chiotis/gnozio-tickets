<?php
/** Price summary (also returned as HTML by the quote endpoint). @var array $display from BookingController::present() */
$lines = $display['lines'] ?? [];
?>
<h2 class="text-base font-semibold text-gray-900"><?= e(t('book.summary')) ?></h2>
<?php if ($lines === []): ?>
    <p class="mt-3 text-sm text-gray-500"><?= e(t('book.summary_empty')) ?></p>
<?php else: ?>
    <ul class="mt-3 divide-y divide-gray-100 text-sm">
        <?php foreach ($lines as $line): ?>
            <li class="flex justify-between gap-3 py-2">
                <span class="min-w-0">
                    <span class="block text-gray-900"><?= e($line['label']) ?></span>
                    <?php if ($line['detail'] !== ''): ?><span class="block text-xs text-gray-500"><?= e($line['detail']) ?></span><?php endif; ?>
                </span>
                <span class="shrink-0 tabular-nums <?= $line['negative'] ? 'text-green-700' : 'text-gray-900' ?>"><?= e($line['amount']) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
    <div class="mt-2 flex justify-between border-t border-gray-200 pt-3 text-base font-semibold text-gray-900">
        <span><?= e(t('book.total')) ?></span><span class="tabular-nums"><?= e($display['total']) ?></span>
    </div>
    <?php if (($display['payment_mode'] ?? 'full') === 'deposit'): ?>
        <div class="mt-2 flex justify-between text-sm text-gray-900"><span><?= e(t('book.due_now')) ?></span><span class="font-semibold tabular-nums"><?= e($display['due_now']) ?></span></div>
        <div class="mt-1 flex justify-between text-sm text-gray-600"><span><?= e(t('book.balance_offline')) ?></span><span class="tabular-nums"><?= e($display['balance']) ?></span></div>
    <?php endif; ?>
<?php endif; ?>
<?php foreach ($display['warnings'] ?? [] as $w): ?>
    <p class="mt-3 rounded-md bg-amber-50 p-2 text-xs text-amber-800"><?= e($w) ?></p>
<?php endforeach; ?>
<?php foreach ($display['errors'] ?? [] as $err): ?>
    <p class="mt-3 rounded-md bg-red-50 p-2 text-xs text-red-700"><?= e($err['message']) ?></p>
<?php endforeach; ?>
