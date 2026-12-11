<?php /** @var array $event @var string $tab @var array $errors */
use App\Core\View;
$tabs = App\Controllers\Admin\EventsController::TABS;
?>
<div class="max-w-5xl">
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <?= View::render('admin/events/_badge', ['status' => $event['status']]) ?>
        <a href="<?= e(url('/e/' . $event['slug'])) ?>" target="_blank" class="text-sm font-medium text-gray-600 underline hover:text-gray-900"><?= e($event['status'] === 'draft' ? t('events.preview') : t('events.view_page')) ?> ↗</a>
    </div>
    <div class="mb-6 overflow-x-auto border-b border-gray-200">
        <nav class="-mb-px flex gap-6">
            <?php foreach ($tabs as $name): ?>
                <a href="<?= e(url('/admin/events/' . $event['slug'] . '?tab=' . $name)) ?>"
                   class="whitespace-nowrap border-b-2 pb-3 text-sm font-medium <?= $tab === $name ? 'border-gray-900 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700' ?>"
                   <?= $tab === $name ? 'aria-current="page"' : '' ?>><?= e(t('events.tab.' . $name)) ?></a>
            <?php endforeach; ?>
            <a href="<?= e(url('/admin/events/' . $event['slug'] . '/form')) ?>"
               class="whitespace-nowrap border-b-2 pb-3 text-sm font-medium <?= $tab === 'form' ? 'border-gray-900 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700' ?>"
               <?= $tab === 'form' ? 'aria-current="page"' : '' ?>><?= e(t('events.tab.form')) ?></a>
        </nav>
    </div>
    <?php include __DIR__ . '/tab-' . $tab . '.php'; ?>
</div>
