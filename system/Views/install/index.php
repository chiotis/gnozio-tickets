<?php
use App\Core\View;
/** @var array $checks @var bool $ready @var array $errors @var string $detectedUrl @var array $timezones */
$tzOptions = array_combine($timezones, $timezones);
$field = fn (array $args) => View::partial('field', $args + ['errors' => $errors]);
?>
<div class="mb-6">
    <h1 class="text-2xl font-semibold text-gray-900"><?= e(t('install.title')) ?></h1>
    <p class="mt-1 text-sm text-gray-600"><?= e(t('install.intro')) ?></p>
</div>

<section class="mb-6 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
    <h2 class="mb-3 text-sm font-semibold text-gray-900"><?= e(t('install.requirements')) ?></h2>
    <ul class="grid grid-cols-1 gap-1 text-sm sm:grid-cols-2">
        <?php foreach ($checks as $check): ?>
            <li class="flex items-center gap-2 <?= $check['ok'] ? 'text-gray-700' : ($check['required'] ? 'text-red-700' : 'text-amber-700') ?>">
                <span aria-hidden="true"><?= $check['ok'] ? '✓' : '✕' ?></span>
                <span><?= e($check['label']) ?><?= $check['required'] ? '' : ' (' . e(t('install.optional')) . ')' ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if (!$ready): ?>
        <p class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800"><?= e(t('install.requirements_failed')) ?></p>
    <?php endif; ?>
</section>

<?php if ($ready): ?>
<form method="post" action="<?= e(url('/install')) ?>" class="space-y-6" novalidate>
    <?= csrf_field() ?>
    <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="text-sm font-semibold text-gray-900"><?= e(t('install.site')) ?></h2>
        <?= $field(['name' => 'site_name', 'label' => t('install.site_name'), 'value' => old('site_name'), 'required' => true]) ?>
        <?= $field(['name' => 'app_url', 'label' => t('install.app_url'), 'type' => 'url', 'value' => old('app_url', $detectedUrl)]) ?>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <?= $field(['name' => 'timezone', 'label' => t('install.timezone'), 'value' => old('timezone', 'Europe/Athens'), 'options' => $tzOptions]) ?>
            <?= $field(['name' => 'locale', 'label' => t('install.locale'), 'value' => old('locale', App\Core\Lang::locale()), 'options' => App\Core\Lang::AVAILABLE]) ?>
        </div>
    </section>
    <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="text-sm font-semibold text-gray-900"><?= e(t('install.admin')) ?></h2>
        <?= $field(['name' => 'admin_name', 'label' => t('install.admin_name'), 'value' => old('admin_name'), 'autocomplete' => 'name', 'required' => true]) ?>
        <?= $field(['name' => 'admin_email', 'label' => t('install.admin_email'), 'type' => 'email', 'value' => old('admin_email'), 'autocomplete' => 'email', 'required' => true]) ?>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <?= $field(['name' => 'admin_password', 'label' => t('install.admin_password'), 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
            <?= $field(['name' => 'admin_password_confirm', 'label' => t('install.admin_password_confirm'), 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
        </div>
    </section>
    <button type="submit" class="w-full rounded-md bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('install.submit')) ?></button>
</form>
<?php endif; ?>
