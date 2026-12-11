<div class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
    <h1 class="mb-2 text-xl font-semibold text-gray-900"><?= e(t('auth.forgot_title')) ?></h1>
    <p class="mb-6 text-sm text-gray-600"><?= e(t('auth.forgot_intro')) ?></p>
    <form method="post" action="<?= e(url('/forgot-password')) ?>" class="space-y-4">
        <?= csrf_field() ?>
        <?= App\Core\View::partial('field', ['name' => 'email', 'label' => t('auth.email'), 'type' => 'email', 'autocomplete' => 'email', 'required' => true]) ?>
        <button type="submit" class="w-full rounded-md bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('auth.forgot_submit')) ?></button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="<?= e(url('/login')) ?>" class="font-medium text-gray-600 underline hover:text-gray-900"><?= e(t('auth.back_to_login')) ?></a></p>
</div>
