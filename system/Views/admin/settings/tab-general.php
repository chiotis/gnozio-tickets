<?php
use App\Core\View;
/** @var array $errors */
$field = fn (array $args) => View::partial('field', $args + ['errors' => $errors]);
?>
<form method="post" action="<?= e(url('/admin/settings/general')) ?>" novalidate class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
    <?= csrf_field() ?>
    <?= $field(['name' => 'site_name', 'label' => t('settings.site_name'), 'value' => old('site_name', (string) setting('site.name', ''))]) ?>
    <?= $field(['name' => 'site_locale', 'label' => t('settings.site_locale'), 'value' => old('site_locale', (string) setting('site.locale', 'el')), 'options' => App\Core\Lang::AVAILABLE]) ?>
    <?= $field(['name' => 'contact_email', 'label' => t('settings.contact_email'), 'type' => 'email', 'value' => old('contact_email', (string) setting('site.contact_email', '')), 'help' => t('settings.contact_email_help')]) ?>
    <div class="flex justify-end">
        <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
    </div>
</form>
