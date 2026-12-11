<?php
/** @var array $event @var string $state @var string $canonical */
use App\Core\View;
use App\Models\Event;

$slug = $event['slug'];
$title = tr($event['title']);
$tz = (string) $event['timezone'];
$dates = format_date_range($event['starts_at'], $event['ends_at'], $tz);
$venue = $event['locations'][0] ?? null;
$venueText = $venue ? trim(tr($venue['name']) . ($venue['address'] && tr($venue['address']) ? ', ' . tr($venue['address']) : ''), ', ') : '';
$price = $event['from_price_cents'] !== null ? t('event.from_price', ['price' => money((int) $event['from_price_cents'], $event['currency'])]) : '';
$heroUrl = Event::imageUrl($slug, $event['hero']['image'], '1600');
$enabled = array_column(array_filter($event['blocks'], static fn ($b) => $b['enabled']), 'type');
$showHero = in_array('hero', $enabled, true) && $heroUrl;
$overlay = $showHero && $event['hero']['overlay'];
$subtitle = tr($event['hero']['subtitle']);

// Open Graph image: the chosen one, else the hero (1200×630 crop).
$ogFile = $event['og_image'] ?: $event['hero']['image'];
$ogImage = $ogFile ? absolute_url(substr((string) Event::imageUrl($slug, $ogFile, 'og'), strlen(url('/')))) : null;

$jsonld = [
    '@context' => 'https://schema.org',
    '@type' => 'Event',
    'name' => $title,
    'url' => $canonical,
    'eventStatus' => 'https://schema.org/EventScheduled',
    'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
];
if ($event['starts_at']) {
    $jsonld['startDate'] = local_time($event['starts_at'], $tz)->format(DATE_ATOM);
}
if ($event['ends_at']) {
    $jsonld['endDate'] = local_time($event['ends_at'], $tz)->format(DATE_ATOM);
}
if (tr($event['summary']) !== '') {
    $jsonld['description'] = tr($event['summary']);
}
if ($ogImage) {
    $jsonld['image'] = [$ogImage];
}
if ($venue) {
    $jsonld['location'] = ['@type' => 'Place', 'name' => tr($venue['name']) ?: tr($venue['address']), 'address' => tr($venue['address']) ?: tr($venue['name'])];
}
if ($event['organiser']['name'] !== '') {
    $jsonld['organizer'] = ['@type' => 'Organization', 'name' => $event['organiser']['name'], 'url' => absolute_url('/')];
}
if ($event['from_price_cents'] !== null) {
    $jsonld['offers'] = [
        '@type' => 'Offer',
        'url' => $canonical,
        'price' => number_format($event['from_price_cents'] / 100, 2, '.', ''),
        'priceCurrency' => $event['currency'],
        'availability' => $state === 'open' ? 'https://schema.org/InStock' : ($state === 'not_yet' ? 'https://schema.org/PreOrder' : 'https://schema.org/SoldOut'),
    ];
    if ($event['booking_opens_at']) {
        $jsonld['offers']['validFrom'] = local_time($event['booking_opens_at'], $tz)->format(DATE_ATOM);
    }
}
$meta = [
    'description' => tr($event['summary']),
    'canonical' => $canonical,
    'image' => $ogImage,
    'type' => 'website',
    'jsonld' => $jsonld,
    'accent' => $event['accent'],
    'noindex' => $event['status'] !== 'published',
];

App\Core\View::share('meta', $meta);
$cta = View::partial('event-cta', ['event' => $event, 'state' => $state, 'full' => true]);
$gcal = $event['starts_at'] ? 'https://calendar.google.com/calendar/render?' . http_build_query([
    'action' => 'TEMPLATE',
    'text' => $title,
    'dates' => gmdate('Ymd\THis\Z', strtotime($event['starts_at'])) . '/' . gmdate('Ymd\THis\Z', strtotime($event['ends_at'] ?: $event['starts_at'])),
    'details' => absolute_url('/e/' . $slug),
    'location' => $venueText,
]) : null;
?>
<div class="pb-24 lg:pb-0">
    <?php if ($event['status'] !== 'published'): ?>
        <div class="bg-amber-100 px-4 py-2 text-center text-sm font-medium text-amber-900"><?= e(t('event.preview_' . $event['status'])) ?></div>
    <?php endif; ?>

    <?php if ($showHero): ?>
        <div class="relative bg-gray-900">
            <img src="<?= e($heroUrl) ?>"
                 srcset="<?= e(Event::imageUrl($slug, $event['hero']['image'], '960')) ?> 960w, <?= e($heroUrl) ?> 1600w, <?= e(Event::imageUrl($slug, $event['hero']['image'])) ?> 2400w"
                 sizes="100vw" alt="<?= e(tr(Event::image($event, $event['hero']['image'])['alt'] ?? '')) ?>"
                 class="aspect-video w-full object-cover sm:aspect-[5/2] lg:aspect-[3/1]" fetchpriority="high">
            <?php if ($overlay): ?>
                <div class="absolute inset-0 flex items-end bg-gradient-to-t from-black/75 via-black/25 to-transparent">
                    <div class="mx-auto w-full max-w-6xl px-4 pb-5 sm:px-6 sm:pb-8">
                        <?php if ($event['hero']['logo']): ?>
                            <img src="<?= e(Event::imageUrl($slug, $event['hero']['logo'], '480')) ?>" alt="" class="mb-3 h-12 w-auto sm:h-16">
                        <?php endif; ?>
                        <h1 class="text-2xl font-bold leading-tight text-white sm:text-4xl"><?= e($title) ?></h1>
                        <?php if ($subtitle !== ''): ?>
                            <p class="mt-1 text-sm text-white/90 sm:text-lg"><?= e($subtitle) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <div class="lg:grid lg:grid-cols-3 lg:gap-10">
            <div class="lg:col-span-2">
                <section class="border-b border-gray-100 py-6 sm:py-8">
                    <?php if (!$overlay): ?>
                        <h1 class="text-2xl font-bold leading-tight text-gray-900 sm:text-4xl"><?= e($title) ?></h1>
                        <?php if ($subtitle !== ''): ?>
                            <p class="mt-1 text-base text-gray-600 sm:text-lg"><?= e($subtitle) ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if (in_array('key_facts', $enabled, true)): ?>
                        <dl class="<?= $overlay ? '' : 'mt-4 ' ?>flex flex-col gap-2 text-sm text-gray-700 sm:flex-row sm:flex-wrap sm:gap-x-6">
                            <?php if ($dates !== ''): ?>
                                <div class="flex items-center gap-2"><dt class="sr-only"><?= e(t('event.dates')) ?></dt><span aria-hidden="true">📅</span><dd class="font-medium text-gray-900"><?= e($dates) ?></dd></div>
                            <?php endif; ?>
                            <?php if ($venueText !== ''): ?>
                                <div class="flex items-center gap-2"><dt class="sr-only"><?= e(t('event.venue')) ?></dt><span aria-hidden="true">📍</span><dd><?= e($venueText) ?></dd></div>
                            <?php endif; ?>
                            <?php if ($price !== ''): ?>
                                <div class="flex items-center gap-2"><dt class="sr-only"><?= e(t('event.price')) ?></dt><span aria-hidden="true">🎟️</span><dd class="font-semibold text-gray-900"><?= e($price) ?></dd></div>
                            <?php endif; ?>
                        </dl>
                        <?php if ($gcal): ?>
                            <div class="mt-4 flex flex-wrap gap-2 text-xs">
                                <a href="<?= e(url('/e/' . $slug . '/calendar.ics')) ?>" class="rounded-full border border-gray-300 px-3 py-1 font-medium text-gray-700 hover:bg-gray-50"><?= e(t('event.add_calendar')) ?></a>
                                <a href="<?= e($gcal) ?>" target="_blank" rel="noopener" class="rounded-full border border-gray-300 px-3 py-1 font-medium text-gray-700 hover:bg-gray-50">Google Calendar</a>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>

                <?php foreach ($event['blocks'] as $block): ?>
                    <?php if ($block['enabled'] && !in_array($block['type'], ['hero', 'key_facts'], true)): ?>
                        <?= View::render('public/blocks/' . $block['type'], ['event' => $event, 'state' => $state]) ?>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <aside class="hidden lg:block">
                <div class="sticky top-6 mt-8 rounded-xl border border-gray-200 p-6 shadow-sm">
                    <?php if ($price !== ''): ?>
                        <p class="text-2xl font-bold text-gray-900"><?= e($price) ?></p>
                    <?php endif; ?>
                    <?php if ($dates !== ''): ?>
                        <p class="mt-1 text-sm text-gray-600"><?= e($dates) ?></p>
                    <?php endif; ?>
                    <div class="mt-5"><?= $cta ?></div>
                    <?php if ($event['booking_closes_at'] && $state === 'open'): ?>
                        <p class="mt-3 text-center text-xs text-gray-500"><?= e(t('event.closes_on', ['date' => format_day(local_time($event['booking_closes_at'], $tz))])) ?></p>
                    <?php endif; ?>
                </div>
            </aside>
        </div>
    </div>

    <div class="fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white/95 px-4 py-3 shadow-lg backdrop-blur lg:hidden">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4">
            <div class="min-w-0">
                <?php if ($price !== ''): ?>
                    <p class="truncate text-base font-bold text-gray-900"><?= e($price) ?></p>
                <?php endif; ?>
                <p class="truncate text-xs text-gray-600"><?= e($dates) ?></p>
            </div>
            <div class="shrink-0"><?= View::partial('event-cta', ['event' => $event, 'state' => $state, 'full' => false]) ?></div>
        </div>
    </div>
</div>
<?= View::partial('lightbox') ?>
