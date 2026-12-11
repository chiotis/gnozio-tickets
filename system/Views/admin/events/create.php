<?php /** @var array $errors */
use App\Core\View;
$old = $_SESSION['_old'] ?? [];
?>
<form method="post" action="<?= e(url('/admin/events')) ?>" novalidate class="max-w-3xl space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
    <?= csrf_field() ?>
    <p class="text-sm text-gray-600"><?= e(t('events.new_intro')) ?></p>
    <?= View::partial('trfield', ['name' => 'title', 'label' => t('events.field.title'), 'value' => $old['title'] ?? [], 'errors' => $errors]) ?>
    <?= View::partial('field', ['name' => 'slug', 'label' => t('events.field.slug'), 'value' => (string) ($old['slug'] ?? ''), 'errors' => $errors, 'help' => t('events.field.slug_help')]) ?>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?= View::partial('field', ['name' => 'starts_at', 'label' => t('events.field.starts_at'), 'type' => 'datetime-local', 'value' => (string) ($old['starts_at'] ?? ''), 'errors' => $errors]) ?>
        <?= View::partial('field', ['name' => 'ends_at', 'label' => t('events.field.ends_at'), 'type' => 'datetime-local', 'value' => (string) ($old['ends_at'] ?? ''), 'errors' => $errors]) ?>
    </div>
    <div class="flex justify-end gap-2">
        <a href="<?= e(url('/admin/events')) ?>" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('app.cancel')) ?></a>
        <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('events.create')) ?></button>
    </div>
</form>
