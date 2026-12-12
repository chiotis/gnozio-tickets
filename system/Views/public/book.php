<?php
/**
 * The booking page: event header and the multi-step form.
 * @var array $event @var array|null $user (null for a guest) @var App\Services\Forms\FormDefinition $form @var array $answers
 * @var array $errors @var DateTimeImmutable $at @var array $display @var string|null $step
 */
App\Core\View::share('meta', ['accent' => $event['accent'], 'noindex' => true, 'scripts' => ['conditions.js', 'booking.js']]);
?>
<div class="mx-auto max-w-6xl px-4 pb-28 pt-6 sm:px-6 lg:pb-12">
    <a href="<?= e(url('/e/' . $event['slug'])) ?>" class="text-sm font-medium text-gray-600 hover:text-gray-900">← <?= e(tr($event['title'])) ?></a>
    <h1 class="mt-2 text-2xl font-bold text-gray-900 sm:text-3xl"><?= e(t('book.heading')) ?></h1>
    <p class="mt-1 text-sm text-gray-600"><?= e(format_date_range($event['starts_at'], $event['ends_at'], $event['timezone'])) ?> ·
        <?php if ($user !== null): ?><?= e(t('book.signed_in_as', ['name' => $user['name'], 'email' => $user['email']])) ?>
        <?php else: ?><?= e(t('book.have_account')) ?> <a href="<?= e(url('/login?next=' . rawurlencode('/e/' . $event['slug'] . '/book'))) ?>" class="font-medium text-(--accent) underline hover:opacity-80"><?= e(t('book.sign_in_link')) ?></a><?php endif; ?></p>
    <?php if ($errors): ?>
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"><?= e(t('book.fix_errors')) ?>
            <?php if (isset($errors['_quote'])): ?><p class="mt-1 font-medium"><?= e(t($errors['_quote'])) ?></p><?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="mt-6">
        <?= App\Core\View::render('booking/form', [
            'form' => $form, 'event' => $event, 'answers' => $answers, 'errors' => $errors, 'at' => $at, 'display' => $display,
            'quoteUrl' => url('/e/' . $event['slug'] . '/book/quote'), 'submitUrl' => url('/e/' . $event['slug'] . '/book'),
            'preview' => false, 'step' => $step, 'remaining' => $remaining ?? [],
        ]) ?>
    </div>
</div>
