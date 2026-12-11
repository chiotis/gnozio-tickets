<?php /** @var string $pageTitle @var string $html */ ?>
<div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 sm:py-12">
    <h1 class="mb-6 text-2xl font-bold text-gray-900 sm:text-3xl"><?= e($pageTitle) ?></h1>
    <?= App\Core\View::partial('markdown', ['html' => $html]) ?>
</div>
