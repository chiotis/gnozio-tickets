<?php /** @var string $token @var array $errors */ ?>
<div class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
    <h1 class="mb-6 text-xl font-semibold text-gray-900"><?= e(t('auth.reset_title')) ?></h1>
    <form method="post" action="<?= e(url('/reset-password/' . $token)) ?>" class="space-y-4" novalidate>
        <?= csrf_field() ?>
        <?= App\Core\View::partial('field', ['name' => 'password', 'label' => t('auth.new_password'), 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'errors' => $errors, 'help' => t('auth.password_help')]) ?>
        <button type="submit" class="w-full rounded-md bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('auth.reset_submit')) ?></button>
    </form>
</div>
