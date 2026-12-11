<?php
use App\Core\View;
/**
 * @var array $errors
 * @var string $privacyEmail
 * @var ?array{user:?array, bookings:int, active:int, attendees:int} $privacyResult
 */
$field = fn (array $args) => View::partial('field', $args + ['errors' => $errors]);
$card = 'space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm';
?>
<form method="post" action="<?= e(url('/admin/settings/privacy')) ?>" novalidate class="<?= $card ?> mb-6">
    <?= csrf_field() ?>
    <h2 class="text-base font-semibold text-gray-900"><?= e(t('privacy.retention')) ?></h2>
    <?= $field(['name' => 'retention_months', 'label' => t('privacy.retention_months'), 'type' => 'number', 'inputmode' => 'numeric',
        'value' => old('retention_months', (string) setting('privacy.retention_months', '')), 'help' => t('privacy.retention_help')]) ?>
    <div class="flex justify-end">
        <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
    </div>
</form>

<section class="<?= $card ?>">
    <h2 class="text-base font-semibold text-gray-900"><?= e(t('privacy.request_title')) ?></h2>
    <p class="text-sm text-gray-600"><?= e(t('privacy.request_help')) ?></p>
    <form method="get" action="<?= e(url('/admin/settings')) ?>" class="flex flex-wrap items-end gap-2">
        <input type="hidden" name="tab" value="privacy">
        <div class="min-w-0 flex-1">
            <label for="privacy-email" class="mb-1 block text-sm font-medium text-gray-700"><?= e(t('privacy.email')) ?></label>
            <input id="privacy-email" type="email" name="email" value="<?= e($privacyEmail) ?>" autocomplete="off" required
                   class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm">
        </div>
        <button type="submit" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('privacy.find')) ?></button>
    </form>

    <?php if ($privacyResult !== null): $r = $privacyResult; ?>
        <div class="rounded-md bg-gray-50 p-4 text-sm text-gray-800" role="status">
            <?php if ($r['user'] === null && $r['attendees'] === 0): ?>
                <p><?= e(t('privacy.nothing_found')) ?></p>
            <?php else: ?>
                <ul class="list-disc space-y-1 pl-5">
                    <?php if ($r['user'] !== null): ?>
                        <li><?= e($r['user']['deleted_at'] ? t('privacy.account_deleted', ['time' => format_datetime($r['user']['deleted_at'])])
                            : t('privacy.account', ['name' => $r['user']['name'], 'time' => format_datetime($r['user']['created_at'])])) ?></li>
                        <li><?= e(t('privacy.bookings', ['count' => $r['bookings']])) ?></li>
                    <?php else: ?>
                        <li><?= e(t('privacy.no_account')) ?></li>
                    <?php endif; ?>
                    <li><?= e(t('privacy.attendee_cards', ['count' => $r['attendees']])) ?></li>
                </ul>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="<?= e(url('/admin/privacy/export?email=' . rawurlencode($privacyEmail))) ?>" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('privacy.export')) ?></a>
                </div>
                <?php if ($r['user'] !== null && $r['user']['role'] !== 'buyer'): ?>
                    <p class="mt-4 text-gray-600"><?= e(t('privacy.staff_account')) ?></p>
                <?php else: ?>
                    <form method="post" action="<?= e(url('/admin/privacy/erase')) ?>" class="mt-4 space-y-3 border-t border-gray-200 pt-4"
                          data-confirm="<?= e(t('privacy.erase_confirm')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="email" value="<?= e($privacyEmail) ?>">
                        <?php if ($r['active'] > 0): ?>
                            <p class="rounded-md bg-amber-50 p-3 text-amber-900"><?= e(t('privacy.active_warning', ['count' => $r['active']])) ?></p>
                        <?php endif; ?>
                        <p><?= e(t('privacy.erase_help')) ?></p>
                        <label class="flex items-start gap-2">
                            <input type="checkbox" name="confirm" value="1" required class="mt-0.5 h-4 w-4 rounded border-gray-300">
                            <span><?= e(t('privacy.erase_tick')) ?></span>
                        </label>
                        <button type="submit" class="rounded-md border border-red-300 bg-white px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"><?= e(t('privacy.erase')) ?></button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>
