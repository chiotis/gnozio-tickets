<?php /** @var string $next @var array|null $event @var bool $google */
$q = $next !== '' ? '?next=' . rawurlencode($next) : '';
?>
<?= App\Core\View::partial('auth-event', ['event' => $event]) ?>
<div class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
    <h1 class="mb-6 text-xl font-semibold text-gray-900"><?= e(t('auth.login')) ?></h1>
    <?php if ($google): ?>
        <?= App\Core\View::partial('google-button', ['next' => $next, 'label' => t('auth.google_continue')]) ?>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/login')) ?>" class="space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <?= App\Core\View::partial('field', ['name' => 'email', 'label' => t('auth.email'), 'type' => 'email', 'value' => old('email'), 'autocomplete' => 'username', 'required' => true]) ?>
        <div>
            <?= App\Core\View::partial('field', ['name' => 'password', 'label' => t('auth.password'), 'type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
            <a href="<?= e(url('/forgot-password')) ?>" class="mt-1 inline-block text-xs font-medium text-gray-600 underline hover:text-gray-900"><?= e(t('auth.forgot_link')) ?></a>
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-gray-300">
            <?= e(t('auth.remember')) ?>
        </label>
        <button type="submit" class="w-full rounded-md bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('auth.submit')) ?></button>
    </form>
    <p class="mt-6 text-center text-sm text-gray-600">
        <?= e(t('auth.no_account')) ?>
        <a href="<?= e(url('/register' . $q)) ?>" class="font-semibold text-gray-900 underline"><?= e(t('auth.register')) ?></a>
    </p>
</div>
