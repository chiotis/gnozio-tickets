<?php
/** Shows which event the buyer is signing in for (docs/AUTH.md §3). @var array|null $event */
if (empty($event)) {
    return;
}
$thumb = App\Models\Event::imageUrl($event['slug'], $event['hero']['image'], '480');
?>
<div class="mb-4 flex items-center gap-3 rounded-lg border border-gray-200 bg-white p-3 shadow-sm">
    <?php if ($thumb): ?>
        <img src="<?= e($thumb) ?>" alt="" class="h-14 w-20 shrink-0 rounded-md object-cover">
    <?php endif; ?>
    <div class="min-w-0">
        <p class="text-xs text-gray-500"><?= e(t('auth.signin_to_book')) ?></p>
        <p class="truncate text-sm font-semibold text-gray-900"><?= e(tr($event['title'])) ?></p>
    </div>
</div>
