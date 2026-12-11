<?php
/** @var array $user @var array $errors @var bool $google @var array $bookings */
use App\Core\View;
$field = fn (array $args) => View::partial('field', $args + ['errors' => $errors]);
$card = 'rounded-lg border border-gray-200 bg-white p-5 shadow-sm sm:p-6';
?>
<div class="mx-auto max-w-2xl space-y-6 px-4 py-8 sm:px-6">
    <div class="flex items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold text-gray-900"><?= e(t('account.title')) ?></h1>
        <form method="post" action="<?= e(url('/logout')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('auth.logout')) ?></button>
        </form>
    </div>

    <?php if ($user['email_verified_at'] === null): ?>
        <div class="flex flex-col gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between">
            <p><?= e(t('account.verify_notice', ['email' => $user['email']])) ?></p>
            <form method="post" action="<?= e(url('/account/verify')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="whitespace-nowrap rounded-md bg-amber-800 px-3 py-1.5 font-semibold text-white hover:bg-amber-900"><?= e(t('account.resend')) ?></button>
            </form>
        </div>
    <?php endif; ?>

    <section id="bookings" class="<?= $card ?>">
        <h2 class="mb-3 text-base font-semibold text-gray-900"><?= e(t('account.bookings')) ?></h2>
        <?php if (!$bookings): ?>
            <p class="text-sm text-gray-600"><?= e(t('account.bookings_empty')) ?></p>
            <a href="<?= e(url('/')) ?>" class="mt-3 inline-block text-sm font-semibold text-gray-900 underline"><?= e(t('home.browse')) ?></a>
        <?php else: ?>
            <ul class="-mx-2 divide-y divide-gray-100">
                <?php foreach ($bookings as $b): ?>
                    <?php
                    $live = $b['status'] !== 'pending_payment' || (string) $b['hold_expires_at'] > now_utc();
                    $status = $live ? $b['status'] : 'expired';
                    $balance = (int) $b['total_cents'] - (int) $b['paid_cents'];
                    $event = $b['event_slug'] ? App\Models\Event::find((string) $b['event_slug']) : null;
                    ?>
                    <li>
                        <a href="<?= e(url('/bookings/' . $b['ref'])) ?>" class="flex flex-col gap-1 rounded-md px-2 py-3 hover:bg-gray-50 sm:flex-row sm:items-center sm:justify-between">
                            <span>
                                <span class="block text-sm font-medium text-gray-900"><?= e($event ? tr($event['title']) : (string) $b['event_slug']) ?></span>
                                <span class="block text-xs text-gray-500"><span class="font-mono"><?= e($b['ref']) ?></span> · <?= e(format_datetime((string) $b['created_at'], 'd/m/Y')) ?></span>
                            </span>
                            <span class="flex items-center gap-3 text-sm">
                                <span class="tabular-nums text-gray-700"><?= e(money((int) $b['total_cents'], (string) $b['currency'])) ?><?php if ((int) $b['paid_cents'] > 0 && $balance > 0): ?> <span class="text-xs text-gray-500">(<?= e(t('account.balance_short', ['amount' => money($balance, (string) $b['currency'])])) ?>)</span><?php endif; ?></span>
                                <?= App\Core\View::partial('status-badge', ['status' => $status]) ?>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="<?= $card ?>">
        <h2 class="mb-4 text-base font-semibold text-gray-900"><?= e(t('account.profile')) ?></h2>
        <form method="post" action="<?= e(url('/account/profile')) ?>" class="space-y-4" novalidate>
            <?= csrf_field() ?>
            <div>
                <p class="mb-1 block text-sm font-medium text-gray-700"><?= e(t('auth.email')) ?></p>
                <p class="text-sm text-gray-900"><?= e($user['email']) ?>
                    <?php if ($user['google_sub']): ?><span class="ml-2 rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600">Google</span><?php endif; ?>
                </p>
            </div>
            <?= $field(['name' => 'name', 'label' => t('auth.name'), 'value' => old('name', (string) $user['name']), 'autocomplete' => 'name']) ?>
            <?= $field(['name' => 'phone', 'label' => t('account.phone'), 'type' => 'tel', 'value' => old('phone', (string) $user['phone']), 'autocomplete' => 'tel']) ?>
            <?= $field(['name' => 'locale', 'label' => t('account.locale'), 'value' => old('locale', (string) $user['locale']), 'options' => App\Core\Lang::AVAILABLE]) ?>
            <div class="flex justify-end">
                <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
            </div>
        </form>
    </section>

    <section id="password" class="<?= $card ?>">
        <h2 class="mb-4 text-base font-semibold text-gray-900"><?= e($user['password_hash'] ? t('account.change_password') : t('account.set_password')) ?></h2>
        <form method="post" action="<?= e(url('/account/password')) ?>" class="space-y-4" novalidate>
            <?= csrf_field() ?>
            <?php if ($user['password_hash']): ?>
                <?= $field(['name' => 'current_password', 'label' => t('account.current_password'), 'type' => 'password', 'autocomplete' => 'current-password']) ?>
            <?php else: ?>
                <p class="text-sm text-gray-600"><?= e(t('account.set_password_help')) ?></p>
            <?php endif; ?>
            <?= $field(['name' => 'password', 'label' => t('auth.new_password'), 'type' => 'password', 'autocomplete' => 'new-password', 'help' => t('auth.password_help')]) ?>
            <div class="flex justify-end">
                <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
            </div>
        </form>
    </section>

    <?php if ($google && !$user['google_sub']): ?>
        <section class="<?= $card ?>">
            <h2 class="mb-1 text-base font-semibold text-gray-900"><?= e(t('account.google')) ?></h2>
            <p class="mb-3 text-sm text-gray-600"><?= e(t('account.google_help')) ?></p>
            <a href="<?= e(url('/auth/google?next=%2Faccount')) ?>" class="inline-block rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('account.google_connect')) ?></a>
        </section>
    <?php endif; ?>

    <section id="privacy" class="<?= $card ?>">
        <h2 class="mb-1 text-base font-semibold text-gray-900"><?= e(t('account.my_data')) ?></h2>
        <p class="mb-3 text-sm text-gray-600"><?= e(t('account.my_data_help')) ?></p>
        <a href="<?= e(url('/account/data')) ?>" class="inline-block rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('account.download_data')) ?></a>
    </section>

    <?php if ($user['role'] === 'buyer'): ?>
        <section id="delete" class="<?= $card ?>">
            <h2 class="mb-1 text-base font-semibold text-gray-900"><?= e(t('account.delete_title')) ?></h2>
            <p class="mb-3 text-sm text-gray-600"><?= e(t('account.delete_help')) ?></p>
            <?php if ($activeBookings > 0): ?>
                <p class="rounded-md bg-amber-50 p-3 text-sm text-amber-900"><?= e(t('account.delete_blocked')) ?></p>
            <?php else: ?>
                <form method="post" action="<?= e(url('/account/delete')) ?>" class="space-y-4" novalidate data-confirm="<?= e(t('account.delete_confirm')) ?>">
                    <?= csrf_field() ?>
                    <?php if ($user['password_hash']): ?>
                        <?= $field(['name' => 'delete_password', 'label' => t('account.delete_password'), 'type' => 'password', 'autocomplete' => 'current-password']) ?>
                    <?php else: ?>
                        <?= $field(['name' => 'delete_email', 'label' => t('account.delete_email'), 'type' => 'email', 'autocomplete' => 'off']) ?>
                    <?php endif; ?>
                    <div class="flex justify-end">
                        <button type="submit" class="rounded-md border border-red-300 bg-white px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50"><?= e(t('account.delete_button')) ?></button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
