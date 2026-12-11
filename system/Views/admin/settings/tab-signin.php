<?php
use App\Core\View;
/** @var array $errors */
$field = fn (array $args) => View::partial('field', $args + ['errors' => $errors]);
$hasSecret = (string) setting('google.client_secret', '') !== '';
?>
<form method="post" action="<?= e(url('/admin/settings/signin')) ?>" novalidate class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
    <?= csrf_field() ?>
    <h2 class="text-base font-semibold text-gray-900">Google Sign-In</h2>
    <ol class="list-decimal space-y-1 pl-5 text-sm text-gray-600">
        <li><?= t('settings.google_step1', ['link' => '<a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener" class="font-medium text-gray-900 underline">Google Cloud Console</a>']) ?></li>
        <li><?= e(t('settings.google_step2')) ?></li>
        <li><?= e(t('settings.google_step3')) ?></li>
    </ol>
    <div>
        <label for="redirect-uri" class="mb-1 block text-sm font-medium text-gray-700"><?= e(t('settings.google_redirect')) ?></label>
        <input id="redirect-uri" type="text" readonly value="<?= e(App\Services\Auth\GoogleOAuth::redirectUri()) ?>" data-select-on-focus
               class="block w-full rounded-md border border-gray-300 bg-gray-50 px-3 py-2 font-mono text-xs text-gray-900">
        <p class="mt-1 text-xs text-gray-500"><?= e(t('settings.google_redirect_help')) ?></p>
    </div>
    <?= $field(['name' => 'google_client_id', 'label' => t('settings.google_client_id'), 'value' => old('google_client_id', (string) setting('google.client_id', '')), 'autocomplete' => 'off']) ?>
    <?= $field(['name' => 'google_client_secret', 'label' => t('settings.google_client_secret'), 'type' => 'password', 'autocomplete' => 'new-password',
        'help' => $hasSecret ? t('settings.smtp_password_help') : null]) ?>
    <p class="text-xs text-gray-500"><?= e(t('settings.google_disable_help')) ?></p>
    <div class="flex justify-end">
        <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
    </div>
</form>
