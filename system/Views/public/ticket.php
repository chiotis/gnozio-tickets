<?php
/**
 * A ticket at the door: big QR code, holder, type, event. Bright and readable on a phone.
 * @var array $ticket @var array $booking @var array|null $event @var string|null $qr @var array|null $replacement
 */
App\Core\View::share('meta', ['accent' => $event['accent'] ?? null, 'noindex' => true]);
$valid = $ticket['status'] === 'valid' && in_array($booking['status'], App\Models\Booking::CONSUMING, true);
$venue = $event['locations'][0] ?? null;
$venueText = is_array($venue) ? trim(tr($venue['name'] ?? '') . (tr($venue['address'] ?? '') !== '' ? ', ' . tr($venue['address']) : ''), ', ') : '';
?>
<div class="mx-auto max-w-md px-4 py-6 sm:py-10">
    <article class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <header class="<?= $valid ? 'bg-(--accent)' : 'bg-gray-500' ?> px-5 py-3 text-sm font-semibold uppercase tracking-wide text-white">
            <?= e($valid ? t('tickets.ticket') : t('tickets.void_stamp')) ?>
        </header>
        <div class="px-5 pt-5">
            <h1 class="text-xl font-bold text-gray-900"><?= e($event !== null ? tr($event['title']) : '') ?></h1>
            <?php if ($event !== null && $event['starts_at']): ?>
                <p class="mt-1 text-sm text-gray-600"><?= e(format_date_range($event['starts_at'], $event['ends_at'], $event['timezone'] ?? null)) ?></p>
            <?php endif; ?>
            <?php if ($venueText !== ''): ?><p class="text-sm text-gray-600"><?= e($venueText) ?></p><?php endif; ?>
        </div>
        <?php if ($valid && $qr !== null): ?>
            <div class="mx-auto mt-4 w-full max-w-xs px-5" data-ticket-qr><?= $qr /* SVG built by QrCode, no user input */ ?></div>
            <p class="mt-1 text-center font-mono text-lg font-bold tracking-wider text-gray-900"><?= e($ticket['short_code']) ?></p>
            <p class="mt-1 px-5 text-center text-xs text-gray-500"><?= e(t('tickets.show_at_door')) ?></p>
        <?php else: ?>
            <div class="mx-5 mt-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                <p class="font-semibold"><?= e(t('tickets.void_notice')) ?></p>
                <?php if ($replacement !== null): ?><p class="mt-1"><?= e(t('tickets.replaced')) ?></p><?php endif; ?>
            </div>
        <?php endif; ?>
        <dl class="mt-5 grid grid-cols-2 gap-x-4 gap-y-3 border-t border-gray-100 px-5 py-4 text-sm">
            <div class="col-span-2"><dt class="text-xs text-gray-500"><?= e(t('tickets.holder')) ?></dt><dd class="text-base font-semibold text-gray-900"><?= e(trim((string) $ticket['holder_name']) !== '' ? (string) $ticket['holder_name'] : '—') ?></dd></div>
            <div><dt class="text-xs text-gray-500"><?= e(t('tickets.type')) ?></dt><dd class="font-medium text-gray-900"><?= e($ticket['type_label']) ?></dd></div>
            <div><dt class="text-xs text-gray-500"><?= e(t('book.reference')) ?></dt><dd class="font-mono font-medium text-gray-900"><?= e($booking['ref']) ?></dd></div>
        </dl>
        <?php if ($valid): ?>
            <div class="border-t border-gray-100 px-5 py-4">
                <a href="<?= e(url('/t/' . $ticket['code'] . '/pdf')) ?>" class="block w-full rounded-lg bg-gray-900 px-4 py-3 text-center text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('tickets.download_pdf')) ?></a>
            </div>
        <?php endif; ?>
    </article>
    <p class="mt-4 text-center text-xs text-gray-500"><?= e(t('tickets.keep_private')) ?></p>
</div>
