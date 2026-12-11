<?php
use App\Core\View;
use App\Services\Payments\VivaClient;
/** @var array $errors @var array $webhooks */
$field = fn (array $args) => View::partial('field', $args + ['errors' => $errors]);
$missing = VivaClient::missing();
$copy = static fn (string $id, string $label, string $value): string => '<div><label for="' . e($id) . '" class="mb-1 block text-sm font-medium text-gray-700">' . e($label) . '</label>'
    . '<input id="' . e($id) . '" type="text" readonly value="' . e($value) . '" data-select-on-focus class="block w-full rounded-md border border-gray-300 bg-gray-50 px-3 py-2 font-mono text-xs text-gray-900"></div>';
?>
<div class="space-y-6">
    <form method="post" action="<?= e(url('/admin/settings/payments')) ?>" novalidate class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
        <?= csrf_field() ?>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-semibold text-gray-900">Viva Smart Checkout</h2>
            <span class="rounded-full px-2 py-0.5 text-xs font-medium <?= $missing ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800' ?>">
                <?= e($missing ? t('settings.viva_incomplete') : t('settings.viva_ready', ['env' => VivaClient::env()])) ?>
            </span>
        </div>
        <p class="text-sm text-gray-600"><?= e(t('settings.viva_intro')) ?></p>
        <?= $field(['name' => 'viva_env', 'label' => t('settings.viva_env'), 'value' => old('viva_env', (string) setting('viva.env', 'demo')),
            'options' => ['demo' => t('settings.viva_env_demo'), 'live' => t('settings.viva_env_live')]]) ?>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $field(['name' => 'viva_client_id', 'label' => 'Client ID', 'value' => old('viva_client_id', (string) setting('viva.client_id', '')), 'autocomplete' => 'off']) ?>
            <?= $field(['name' => 'viva_client_secret', 'label' => 'Client secret', 'type' => 'password', 'autocomplete' => 'new-password',
                'help' => (string) setting('viva.client_secret', '') !== '' ? t('settings.smtp_password_help') : null]) ?>
            <?= $field(['name' => 'viva_merchant_id', 'label' => 'Merchant ID', 'value' => old('viva_merchant_id', (string) setting('viva.merchant_id', '')), 'autocomplete' => 'off']) ?>
            <?= $field(['name' => 'viva_api_key', 'label' => 'API key', 'type' => 'password', 'autocomplete' => 'new-password',
                'help' => (string) setting('viva.api_key', '') !== '' ? t('settings.smtp_password_help') : null]) ?>
            <?= $field(['name' => 'viva_source_code', 'label' => t('settings.viva_source_code'), 'value' => old('viva_source_code', (string) setting('viva.source_code', '')),
                'autocomplete' => 'off', 'help' => t('settings.viva_source_help')]) ?>
            <?= $field(['name' => 'viva_payment_minutes', 'label' => t('settings.viva_payment_minutes'), 'type' => 'number',
                'value' => old('viva_payment_minutes', (string) setting('viva.payment_minutes', '30')), 'help' => t('settings.viva_payment_minutes_help')]) ?>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
        </div>
    </form>

    <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="text-base font-semibold text-gray-900"><?= e(t('settings.viva_urls')) ?></h2>
        <p class="text-sm text-gray-600"><?= e(t('settings.viva_urls_help')) ?></p>
        <?= $copy('viva-success', t('settings.viva_success_url'), absolute_url('/payments/viva/success')) ?>
        <?= $copy('viva-failure', t('settings.viva_failure_url'), absolute_url('/payments/viva/failure')) ?>
        <?= $copy('viva-webhook', t('settings.viva_webhook_url'), absolute_url('/payments/viva/webhook')) ?>
        <p class="text-xs text-gray-500"><?= e(t('settings.viva_webhook_help')) ?></p>
        <form method="post" action="<?= e(url('/admin/settings/payments/test')) ?>" data-busy="<?= e(t('book.submitting')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('settings.viva_test')) ?></button>
        </form>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="mb-3 text-base font-semibold text-gray-900"><?= e(t('settings.viva_webhooks')) ?></h2>
        <?php if (!$webhooks): ?>
            <p class="text-sm text-gray-600"><?= e(t('settings.viva_webhooks_empty')) ?></p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-gray-500"><tr><th class="py-1 pr-3 font-medium"><?= e(t('settings.viva_wh_time')) ?></th><th class="py-1 pr-3 font-medium"><?= e(t('settings.viva_wh_type')) ?></th><th class="py-1 pr-3 font-medium"><?= e(t('settings.viva_wh_result')) ?></th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($webhooks as $w): ?>
                            <tr>
                                <td class="whitespace-nowrap py-1.5 pr-3 text-gray-700"><?= e(format_datetime((string) $w['created_at'], 'd/m H:i:s')) ?></td>
                                <td class="py-1.5 pr-3 font-mono"><?= e((string) $w['event_type']) ?></td>
                                <td class="py-1.5 pr-3"><?= e((string) ($w['result'] ?? 'retry')) ?><?= $w['error'] ? ' <span class="text-red-700">· ' . e((string) $w['error']) . '</span>' : '' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
