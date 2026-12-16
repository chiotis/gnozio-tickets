<?php /** Edit one page. @var array $page @var string $action @var array $errors */
use App\Core\View;
use App\Models\Page;

$field = static fn (array $args) => View::partial('field', $args + ['errors' => $errors]);
$trfield = static fn (array $args) => View::partial('trfield', $args + ['errors' => $errors]);
$card = 'space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm';
?>
<div class="max-w-5xl space-y-4">
    <a href="<?= e(url('/admin/pages')) ?>" class="text-sm text-gray-600 hover:text-gray-900">← <?= e(t('pages.title')) ?></a>
    <form method="post" action="<?= e(url($action)) ?>" novalidate class="space-y-4">
        <?= csrf_field() ?>
        <section class="<?= $card ?>">
            <?= $trfield(['name' => 'title', 'label' => t('pages.field.title'), 'value' => $page['title'],
                'help' => $page['builtin'] ? t('pages.field.title_builtin_help', ['default' => t('footer.' . $page['slug'])]) : null]) ?>
            <?php if (!$page['builtin']): ?>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <?= $field(['name' => 'slug', 'label' => t('pages.field.slug'), 'value' => $page['slug'], 'help' => t('pages.field.slug_help')]) ?>
                    <?= $field(['name' => 'order', 'label' => t('pages.field.order'), 'type' => 'number', 'value' => (string) $page['order'], 'help' => t('pages.field.order_help')]) ?>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="footer" value="1"<?= $page['footer'] ? ' checked' : '' ?> class="h-4 w-4"> <?= e(t('pages.field.footer')) ?></label>
            <?php else: ?>
                <p class="text-sm text-gray-600"><?= e(t('pages.builtin_help', ['url' => Page::url($page['slug'])])) ?></p>
            <?php endif; ?>
        </section>
        <section class="<?= $card ?>">
            <?= $trfield(['name' => 'body', 'label' => t('pages.field.body'), 'value' => $page['body'], 'textarea' => true, 'rows' => 20, 'help' => t('events.markdown_help')]) ?>
        </section>
        <div class="sticky bottom-0 -mx-1 flex items-center justify-between gap-2 bg-gray-50/90 px-1 py-3 backdrop-blur">
            <div>
                <?php if ($page['exists']): ?>
                    <a href="<?= e(url(Page::url($page['slug']))) ?>" target="_blank" class="text-sm text-gray-600 underline hover:text-gray-900"><?= e(t('pages.view')) ?> ↗</a>
                <?php endif; ?>
            </div>
            <div class="flex gap-2">
                <?php if ($page['exists'] && !$page['builtin']): ?>
                    <button type="submit" form="page-delete" class="rounded-md border border-red-200 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50"><?= e(t('app.delete')) ?></button>
                <?php endif; ?>
                <button type="submit" class="rounded-md bg-gray-900 px-5 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
            </div>
        </div>
    </form>
    <?php if ($page['exists'] && !$page['builtin']): ?>
        <form id="page-delete" method="post" action="<?= e(url('/admin/pages/' . $page['slug'] . '/delete')) ?>" data-confirm="<?= e(t('pages.delete_confirm')) ?>" class="hidden"><?= csrf_field() ?></form>
    <?php endif; ?>
</div>
