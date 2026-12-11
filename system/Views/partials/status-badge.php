<?php
/** A booking status as a small coloured badge. @var string $status */
$colour = match ($status) {
    'paid', 'confirmed' => 'bg-green-100 text-green-800',
    'deposit_paid' => 'bg-sky-100 text-sky-800',
    'pending_payment', 'conflict' => 'bg-amber-100 text-amber-800',
    default => 'bg-gray-100 text-gray-700',
};
?>
<span class="inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium <?= $colour ?>"><?= e(t('bookings.status.' . $status)) ?></span>
