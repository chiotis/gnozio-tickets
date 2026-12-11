<?php /** @var string $tab @var array $tabs @var array $errors */ ?>
<div class="max-w-3xl">
    <div class="mb-6 overflow-x-auto border-b border-gray-200">
        <nav class="-mb-px flex gap-6">
            <?php foreach ($tabs as $name): ?>
                <a href="<?= e(url('/admin/settings?tab=' . $name)) ?>"
                   class="whitespace-nowrap border-b-2 pb-3 text-sm font-medium <?= $tab === $name ? 'border-gray-900 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700' ?>"
                   <?= $tab === $name ? 'aria-current="page"' : '' ?>><?= e(t('settings.tab.' . $name)) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
    <?php include __DIR__ . '/tab-' . $tab . '.php'; ?>
</div>
