<?php
use App\Core\View;
/** @var array $errors */
$field = fn (array $args) => View::partial('field', $args + ['errors' => $errors]);
?>
<form method="post" action="<?= e(url('/admin/settings/email')) ?>" novalidate class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
    <?= csrf_field() ?>
    <p class="text-sm text-gray-600"><?= e(t('settings.email_help')) ?></p>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?= $field(['name' => 'from_name', 'label' => t('settings.from_name'), 'value' => old('from_name', (string) setting('mail.from_name', ''))]) ?>
        <?= $field(['name' => 'from_email', 'label' => t('settings.from_email'), 'type' => 'email', 'value' => old('from_email', (string) setting('mail.from_email', ''))]) ?>
    </div>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="sm:col-span-2"><?= $field(['name' => 'smtp_host', 'label' => t('settings.smtp_host'), 'value' => old('smtp_host', (string) setting('mail.smtp_host', ''))]) ?></div>
        <?= $field(['name' => 'smtp_port', 'label' => t('settings.smtp_port'), 'type' => 'text', 'value' => old('smtp_port', (string) setting('mail.smtp_port', '587'))]) ?>
    </div>
    <?= $field(['name' => 'smtp_encryption', 'label' => t('settings.smtp_encryption'), 'value' => old('smtp_encryption', (string) setting('mail.smtp_encryption', 'tls')),
        'options' => ['tls' => 'STARTTLS', 'ssl' => 'SSL/TLS', '' => t('settings.smtp_encryption_none')]]) ?>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?= $field(['name' => 'smtp_username', 'label' => t('settings.smtp_username'), 'value' => old('smtp_username', (string) setting('mail.smtp_username', '')), 'autocomplete' => 'off']) ?>
        <?= $field(['name' => 'smtp_password', 'label' => t('settings.smtp_password'), 'type' => 'password', 'autocomplete' => 'new-password', 'help' => t('settings.smtp_password_help')]) ?>
    </div>
    <div class="flex justify-end">
        <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
    </div>
</form>
