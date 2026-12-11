<?php
/** An account's role (and status) as small badges. @var string $role @var string $status */
$colour = match ($role) {
    'superadmin', 'admin' => 'bg-violet-100 text-violet-800',
    'staff', 'checkin' => 'bg-sky-100 text-sky-800',
    default => 'bg-gray-100 text-gray-700',
};
?>
<span class="inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium <?= $colour ?>"><?= e(t('users.role.' . $role)) ?></span><?php if (($status ?? 'active') === 'disabled'): ?>
<span class="ml-1 inline-block whitespace-nowrap rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"><?= e(t('users.status.disabled')) ?></span><?php endif; ?>
