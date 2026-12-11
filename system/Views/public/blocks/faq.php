<?php
/** @var array $event */
if (!$event['faq']) {
    return;
}
ob_start(); ?>
<div class="divide-y divide-gray-200 rounded-lg border border-gray-200">
    <?php foreach ($event['faq'] as $item): ?>
        <details class="group p-4">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-medium text-gray-900">
                <?= e(tr($item['q'])) ?>
                <span class="text-gray-500 transition group-open:rotate-45" aria-hidden="true">+</span>
            </summary>
            <div class="mt-3"><?= App\Core\View::partial('markdown', ['html' => App\Services\Content\Markdown::toHtml(tr($item['a']))]) ?></div>
        </details>
    <?php endforeach; ?>
</div>
<?php
echo App\Core\View::render('public/blocks/_section', ['id' => 'faq', 'heading' => t('event.faq'), 'body' => (string) ob_get_clean()]);
