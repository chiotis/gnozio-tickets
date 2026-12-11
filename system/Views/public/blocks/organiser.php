<?php
/** @var array $event */
$org = $event['organiser'];
if ($org['name'] === '' && tr($org['text']) === '') {
    return;
}
ob_start(); ?>
<div class="flex flex-col gap-4 sm:flex-row">
    <?php if ($org['logo']): ?>
        <img src="<?= e(App\Models\Event::imageUrl($event['slug'], $org['logo'], '480')) ?>" alt="" class="h-16 w-16 shrink-0 rounded-full border border-gray-200 object-cover">
    <?php endif; ?>
    <div class="min-w-0">
        <p class="font-semibold text-gray-900"><?= e($org['name']) ?></p>
        <?php if (tr($org['text']) !== ''): ?>
            <div class="mt-2"><?= App\Core\View::partial('markdown', ['html' => App\Services\Content\Markdown::toHtml(tr($org['text']))]) ?></div>
        <?php endif; ?>
        <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
            <?php if ($org['email'] !== ''): ?><li><a href="mailto:<?= e($org['email']) ?>" class="font-medium text-gray-900 underline"><?= e($org['email']) ?></a></li><?php endif; ?>
            <?php if ($org['phone'] !== ''): ?><li><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $org['phone'])) ?>" class="font-medium text-gray-900 underline"><?= e($org['phone']) ?></a></li><?php endif; ?>
            <?php foreach ($org['links'] as $link): ?>
                <li><a href="<?= e($link) ?>" target="_blank" rel="noopener" class="font-medium text-gray-900 underline"><?= e(preg_replace('#^https?://(www\.)?#', '', rtrim($link, '/'))) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php
echo App\Core\View::render('public/blocks/_section', ['id' => 'organiser', 'heading' => t('event.organiser'), 'body' => (string) ob_get_clean()]);
