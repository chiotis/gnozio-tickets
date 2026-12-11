<?php /** @var int $code @var string $message */ ?>
<div class="rounded-lg border border-gray-200 bg-white p-8 text-center shadow-sm">
    <p class="text-4xl font-semibold text-gray-300"><?= e($code) ?></p>
    <p class="mt-3 text-sm text-gray-700"><?= e($message) ?></p>
    <a href="<?= e(url('/')) ?>" class="mt-6 inline-block text-sm font-medium text-gray-900 underline"><?= e(t('errors.back_home')) ?></a>
</div>
