<?php /** @var array $event @var string $tab @var array $errors */
use App\Core\View;
$tabs = App\Controllers\Admin\EventsController::TABS;
?>
<?php $isForm = in_array($tab, ['form', 'builder'], true); ?>
<div class="<?= $isForm ? 'max-w-7xl' : 'max-w-5xl' ?>">
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <?= View::render('admin/events/_badge', ['status' => $event['status']]) ?>
        <a href="<?= e(url('/e/' . $event['slug'])) ?>" target="_blank" class="text-sm font-medium text-gray-600 underline hover:text-gray-900"><?= e($event['status'] === 'draft' ? t('events.preview') : t('events.view_page')) ?> ↗</a>
        <form method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/duplicate')) ?>" class="ml-auto">
            <?= csrf_field() ?>
            <button type="submit" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50" title="<?= e(t('events.duplicate_help')) ?>">⧉ <?= e(t('events.duplicate')) ?></button>
        </form>
    </div>
    <?php $issues = App\Models\Event::bookingIssues($event); ?>
    <?php if ($issues): ?>
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="status">
            <p class="font-semibold"><?= e(t('events.issue.heading')) ?></p>
            <ul class="mt-1 list-disc space-y-0.5 pl-5">
                <?php foreach ($issues as $issue): ?>
                    <li><?= e(t($issue['key'], $issue['params'])) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php else: ?>
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-900" role="status"><?= e(t('events.issue.none')) ?></div>
    <?php endif; ?>
    <div class="mb-6 overflow-x-auto border-b border-gray-200">
        <nav class="-mb-px flex gap-6">
            <?php foreach ($tabs as $name): ?>
                <a href="<?= e(url('/admin/events/' . $event['slug'] . '?tab=' . $name)) ?>"
                   class="whitespace-nowrap border-b-2 pb-3 text-sm font-medium <?= $tab === $name ? 'border-gray-900 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700' ?>"
                   <?= $tab === $name ? 'aria-current="page"' : '' ?>><?= e(t('events.tab.' . $name)) ?></a>
            <?php endforeach; ?>
            <a href="<?= e(url('/admin/events/' . $event['slug'] . '/form')) ?>"
               class="whitespace-nowrap border-b-2 pb-3 text-sm font-medium <?= $isForm ? 'border-gray-900 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700' ?>"
               <?= $isForm ? 'aria-current="page"' : '' ?>><?= e(t('events.tab.form')) ?></a>
        </nav>
    </div>
    <?php include __DIR__ . '/tab-' . $tab . '.php'; ?>
</div>
