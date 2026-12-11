<?php
/** The booking form arrives in M2; this page proves the sign-in path works. @var array $event @var array $user */
$meta = ['accent' => $event['accent'], 'noindex' => true];
App\Core\View::share('meta', $meta);
$thumb = App\Models\Event::imageUrl($event['slug'], $event['hero']['image'], '960');
?>
<div class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
    <a href="<?= e(url('/e/' . $event['slug'])) ?>" class="text-sm font-medium text-gray-600 hover:text-gray-900">← <?= e(tr($event['title'])) ?></a>
    <h1 class="mt-3 text-2xl font-bold text-gray-900"><?= e(t('book.heading')) ?></h1>
    <p class="mt-1 text-sm text-gray-600"><?= e(t('book.signed_in_as', ['name' => $user['name'], 'email' => $user['email']])) ?></p>
    <div class="mt-6 overflow-hidden rounded-xl border border-gray-200 shadow-sm">
        <?php if ($thumb): ?>
            <img src="<?= e($thumb) ?>" alt="" class="aspect-[3/1] w-full object-cover">
        <?php endif; ?>
        <div class="p-6">
            <p class="font-semibold text-gray-900"><?= e(tr($event['title'])) ?></p>
            <p class="text-sm text-gray-600"><?= e(format_date_range($event['starts_at'], $event['ends_at'], $event['timezone'])) ?></p>
            <div class="mt-5 rounded-lg bg-gray-50 p-4 text-sm text-gray-700"><?= e(t('book.coming_soon')) ?></div>
        </div>
    </div>
</div>
