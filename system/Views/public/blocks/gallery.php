<?php
/** @var array $event */
use App\Models\Event;

$images = array_values(array_filter($event['images'], static fn ($i) => !empty($i['gallery']) && $i['file'] !== $event['hero']['logo'] && $i['file'] !== $event['organiser']['logo']));
if (!$images) {
    return;
}
ob_start(); ?>
<div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
    <?php foreach ($images as $image): ?>
        <button type="button" data-lightbox="<?= e(Event::imageUrl($event['slug'], $image['file'], '1600')) ?>" data-lightbox-alt="<?= e(tr($image['alt'])) ?>"
                class="group overflow-hidden rounded-lg bg-gray-100 focus:outline-none focus:ring-2 focus:ring-(--accent)">
            <img src="<?= e(Event::imageUrl($event['slug'], $image['file'], '480')) ?>" alt="<?= e(tr($image['alt'])) ?>" loading="lazy"
                 class="aspect-square w-full object-cover transition duration-300 group-hover:scale-105">
        </button>
    <?php endforeach; ?>
</div>
<?php
echo App\Core\View::render('public/blocks/_section', ['id' => 'gallery', 'heading' => t('event.gallery'), 'body' => (string) ob_get_clean()]);
