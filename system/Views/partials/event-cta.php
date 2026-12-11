<?php
/** The "Book now" button, or why booking is not possible. @var array $event @var string $state @var bool $full */
$width = $full ? 'block w-full text-center' : 'inline-block';
$isStaff = App\Core\Auth::isStaff(App\Core\Auth::user());
?>
<?php if ($state === 'open' || (in_array($state, ['unavailable', 'not_ready'], true) && $isStaff)): ?>
    <a href="<?= e(url('/e/' . $event['slug'] . '/book')) ?>"
       class="<?= $width ?> rounded-lg bg-(--accent) px-6 py-3 text-base font-semibold text-white shadow-sm hover:opacity-90"><?= e(t('event.book_now')) ?></a>
<?php elseif ($state === 'not_ready' && !$isStaff): ?>
    <span class="<?= $width ?> rounded-lg bg-gray-100 px-4 py-3 text-sm font-medium text-gray-600"><?= e(t('event.booking_soon')) ?></span>
<?php elseif ($state === 'not_yet'): ?>
    <span class="<?= $width ?> rounded-lg bg-gray-100 px-4 py-3 text-sm font-medium text-gray-600"><?= e(t('event.opens_on', ['date' => format_day(local_time((string) $event['booking_opens_at'], $event['timezone']))])) ?></span>
<?php else: ?>
    <span class="<?= $width ?> rounded-lg bg-gray-100 px-4 py-3 text-sm font-medium text-gray-600"><?= e(t('event.booking_closed')) ?></span>
<?php endif; ?>
