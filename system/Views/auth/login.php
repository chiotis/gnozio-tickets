<?php /** @var string $next */ ?>
<div class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
    <h1 class="mb-6 text-xl font-semibold text-gray-900"><?= e(t('auth.login')) ?></h1>
    <form method="post" action="<?= e(url('/login')) ?>" class="space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <?= App\Core\View::partial('field', ['name' => 'email', 'label' => t('auth.email'), 'type' => 'email', 'value' => old('email'), 'autocomplete' => 'username', 'required' => true]) ?>
        <?= App\Core\View::partial('field', ['name' => 'password', 'label' => t('auth.password'), 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
        <button type="submit" class="w-full rounded-md bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('auth.submit')) ?></button>
    </form>
</div>
