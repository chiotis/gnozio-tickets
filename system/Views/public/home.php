<?php
/** @var array $upcoming @var array $past @var string $canonical */
use App\Models\Event;

$meta = ['canonical' => $canonical, 'description' => (string) setting('site.name', config('app.name'))];
App\Core\View::share('meta', $meta);
$card = static function (array $event, bool $past = false): string {
    $img = Event::imageUrl($event['slug'], $event['hero']['image'], '960');
    $venue = $event['locations'][0] ?? null;
    ob_start(); ?>
    <a href="<?= e(url('/e/' . $event['slug'])) ?>" class="group flex flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm transition hover:shadow-md <?= $past ? 'opacity-75' : '' ?>">
        <div class="aspect-video bg-gray-100">
            <?php if ($img): ?>
                <img src="<?= e($img) ?>" alt="" loading="lazy" class="h-full w-full object-cover">
            <?php endif; ?>
        </div>
        <div class="flex flex-1 flex-col p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500"><?= e(format_date_range($event['starts_at'], $event['ends_at'], $event['timezone'])) ?></p>
            <h2 class="mt-1 text-lg font-semibold text-gray-900 group-hover:underline"><?= e(tr($event['title'])) ?></h2>
            <?php if ($venue): ?>
                <p class="mt-1 text-sm text-gray-600"><?= e(tr($venue['name']) ?: tr($venue['address'])) ?></p>
            <?php endif; ?>
            <?php if (tr($event['summary']) !== ''): ?>
                <p class="mt-2 line-clamp-2 text-sm text-gray-600"><?= e(tr($event['summary'])) ?></p>
            <?php endif; ?>
            <?php if (!$past && $event['from_price_cents'] !== null): ?>
                <p class="mt-auto pt-3 text-sm font-semibold text-gray-900"><?= e(t('event.from_price', ['price' => money((int) $event['from_price_cents'], $event['currency'])])) ?></p>
            <?php endif; ?>
        </div>
    </a>
    <?php return (string) ob_get_clean();
};
?>
<div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 sm:py-12">
    <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl"><?= e(t('home.title')) ?></h1>
    <?php if (!$upcoming): ?>
        <div class="mt-8 rounded-xl border border-dashed border-gray-300 p-10 text-center text-sm text-gray-600"><?= e(t('home.empty')) ?></div>
    <?php else: ?>
        <div class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($upcoming as $event): ?><?= $card($event) ?><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($past): ?>
        <h2 class="mt-12 text-lg font-semibold text-gray-900"><?= e(t('home.past')) ?></h2>
        <div class="mt-4 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach (array_slice($past, 0, 6) as $event): ?><?= $card($event, true) ?><?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
