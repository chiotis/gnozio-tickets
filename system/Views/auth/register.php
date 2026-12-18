<?php /** @var string $next @var array|null $event @var bool $google @var array $errors */
use App\Core\View;
$q = $next !== '' ? '?next=' . rawurlencode($next) : '';
$field = fn (array $args) => View::partial('field', $args + ['errors' => $errors]);
?>
<?= View::partial('auth-event', ['event' => $event]) ?>
<div class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
    <h1 class="mb-6 text-xl font-semibold text-gray-900"><?= e(t('auth.register')) ?></h1>
    <?php if ($google): ?>
        <?= View::partial('google-button', ['next' => $next, 'label' => t('auth.google_signup')]) ?>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/register')) ?>" class="space-y-4" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <?= $field(['name' => 'name', 'label' => t('auth.name'), 'value' => old('name'), 'autocomplete' => 'name', 'required' => true]) ?>
        <?= $field(['name' => 'email', 'label' => t('auth.email'), 'type' => 'email', 'value' => old('email'), 'autocomplete' => 'email', 'required' => true]) ?>
        <?= $field(['name' => 'password', 'label' => t('auth.password'), 'type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'help' => t('auth.password_help')]) ?>
        <?php
        // Link only the pages that have text; with neither there is nothing to accept.
        $legal = [];
        foreach (['terms', 'privacy'] as $slug) {
            if (App\Models\Page::published($slug)) {
                $legal[$slug] = '<a href="' . e(url('/' . $slug)) . '" target="_blank" class="font-medium underline">' . e(t('footer.' . $slug)) . '</a>';
            }
        }
        ?>
        <?php if ($legal): ?>
        <div>
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="terms" value="1" class="mt-0.5 h-4 w-4 rounded border-gray-300" <?= isset($errors['terms']) ? 'aria-invalid="true"' : '' ?>>
                <span><?= t(count($legal) === 2 ? 'auth.terms_label' : 'auth.terms_label_' . array_key_first($legal), $legal) ?></span>
            </label>
            <?php if (isset($errors['terms'])): ?>
                <p class="mt-1 text-sm text-red-600"><?= e(t($errors['terms'])) ?></p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <button type="submit" class="w-full rounded-md bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('auth.register_submit')) ?></button>
    </form>
    <p class="mt-6 text-center text-sm text-gray-600">
        <?= e(t('auth.have_account')) ?>
        <a href="<?= e(url('/login' . $q)) ?>" class="font-semibold text-gray-900 underline"><?= e(t('auth.login')) ?></a>
    </p>
</div>
