<?php
/** Loaded only when the visitor presses play (no third-party request before that). @var array $event */
$embed = App\Services\Content\Embed::video((string) $event['video_url']);
if ($embed === null) {
    return;
}
$frame = App\Services\Content\Embed::isVertical((string) $event['video_url'])
    ? 'mx-auto aspect-[9/16] w-full max-w-xs'
    : 'aspect-video';
ob_start(); ?>
<div class="<?= $frame ?> overflow-hidden rounded-lg bg-gray-900" data-embed-container>
    <button type="button" data-embed="<?= e($embed) ?>" data-embed-title="<?= e(t('event.video')) ?>"
            class="flex h-full w-full flex-col items-center justify-center gap-3 text-white hover:bg-gray-800">
        <span class="flex h-16 w-16 items-center justify-center rounded-full bg-(--accent) text-2xl shadow-lg" aria-hidden="true">▶</span>
        <span class="text-sm font-medium"><?= e(t('event.play_video')) ?></span>
        <span class="px-6 text-center text-xs text-white/60"><?= e(t('event.video_privacy')) ?></span>
    </button>
</div>
<?php
echo App\Core\View::render('public/blocks/_section', ['id' => 'video', 'heading' => t('event.video'), 'body' => (string) ob_get_clean()]);
