<?php /** The event has no (valid) booking form yet. @var array $event */ ?>
<div class="mx-auto max-w-2xl px-4 py-12 sm:px-6">
    <a href="<?= e(url('/e/' . $event['slug'])) ?>" class="text-sm font-medium text-gray-600 hover:text-gray-900">← <?= e(tr($event['title'])) ?></a>
    <h1 class="mt-3 text-2xl font-bold text-gray-900"><?= e(t('book.heading')) ?></h1>
    <p class="mt-4 rounded-lg bg-gray-50 p-5 text-gray-700"><?= e(t('book.not_ready')) ?></p>
</div>
