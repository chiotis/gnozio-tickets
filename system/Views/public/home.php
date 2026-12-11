<?php /** @var array|null $user */ ?>
<div class="rounded-lg border border-gray-200 bg-white p-6 text-center shadow-sm sm:p-8">
    <h1 class="text-2xl font-semibold text-gray-900"><?= e(t('home.welcome')) ?></h1>
    <p class="mt-2 text-sm text-gray-600"><?= e(t('home.coming_soon')) ?></p>
    <div class="mt-6">
        <?php if ($user && App\Core\Auth::isStaff($user)): ?>
            <a href="<?= e(url('/admin')) ?>" class="inline-block rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('home.staff_area')) ?></a>
        <?php elseif (!$user): ?>
            <a href="<?= e(url('/login')) ?>" class="inline-block rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('auth.login')) ?></a>
        <?php endif; ?>
    </div>
</div>
