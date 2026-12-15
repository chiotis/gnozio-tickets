<?php
/**
 * Packages and today's prices from the booking form; without a form, the "from" price.
 * While booking is open, each card opens the booking form with that package chosen.
 * @var array $event
 */
$form = App\Models\EventForm::tryLoad($event['slug']);
$at = App\Core\Clock::now();
$packages = $form ? $form->availablePackages($at) : [];
$bookable = App\Models\Event::bookingState($event) === 'open';
ob_start(); ?>
<?php if ($packages): ?>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <?php foreach ($packages as $id => $p): $tier = $form->tier((string) $id, $at); ?>
            <?php if ($bookable): ?>
            <a href="<?= e(url('/e/' . $event['slug'] . '/book?package=' . rawurlencode((string) $id))) ?>" data-package-link="<?= e((string) $id) ?>"
               class="group flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-(--accent) hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-(--accent)">
            <?php else: ?>
            <div class="flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <?php endif; ?>
                <div class="flex items-start justify-between gap-3">
                    <h3 class="text-base font-semibold text-gray-900"><?= e(tr($p['label'] ?? $id)) ?></h3>
                    <?php if (!empty($p['badge'])): ?><span class="shrink-0 rounded-full bg-(--accent) px-2 py-0.5 text-xs font-semibold text-white"><?= e(tr($p['badge'])) ?></span><?php endif; ?>
                </div>
                <p class="mt-2 text-2xl font-bold text-gray-900"><?= e(money((int) $tier['price'], $form->currency())) ?>
                    <?php if (($p['price_per'] ?? 'person') === 'person'): ?><span class="text-sm font-normal text-gray-500"><?= e(t('book.per_person')) ?></span><?php endif; ?></p>
                <?php if (!empty($tier['label'])): ?><p class="text-xs font-medium text-green-700"><?= e(tr($tier['label'])) ?></p><?php endif; ?>
                <?php if (!empty($p['includes'])): ?>
                    <ul class="mt-3 flex-1 space-y-1 text-sm text-gray-600">
                        <?php foreach ((array) $p['includes'] as $inc): ?><li class="flex gap-2"><span class="text-(--accent)" aria-hidden="true">✓</span><span><?= e(tr($inc)) ?></span></li><?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if (!empty($tier['next']) && !empty($tier['until'])): ?>
                    <p class="mt-3 text-xs text-gray-500"><?= e(t('book.price_rises', ['price' => money((int) $tier['next']['price'], $form->currency()), 'date' => format_day($form->date((string) $tier['until'], true)->modify('+1 second'))])) ?></p>
                <?php endif; ?>
                <?php if (isset($p['payment']['deposit'])): $d = $p['payment']['deposit']; ?>
                    <p class="mt-1 text-xs text-gray-500"><?= e(t(($d['per'] ?? 'person') === 'person' ? 'book.deposit_from_pp' : 'book.deposit_from', ['amount' => money((int) $d['amount'], $form->currency())])) ?></p>
                    <?php if (!empty($tier['next'])): ?><p class="mt-1 text-xs text-gray-500" data-deposit-fixed><?= e(t('book.deposit_fixed')) ?></p><?php endif; ?>
                <?php endif; ?>
            <?php if ($bookable): ?>
                <span class="mt-4 text-sm font-semibold text-(--accent) group-hover:underline"><?= e(t('event.book_package')) ?> →</span>
            </a>
            <?php else: ?>
            </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
<?php else: ?>
<div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-5 text-sm text-gray-600">
    <?php if ($event['from_price_cents'] !== null): ?>
        <p class="mb-1 text-lg font-semibold text-gray-900"><?= e(t('event.from_price', ['price' => money((int) $event['from_price_cents'], $event['currency'])])) ?></p>
    <?php endif; ?>
    <p><?= e(t('event.packages_soon')) ?></p>
</div>
<?php endif; ?>
<?php
echo App\Core\View::render('public/blocks/_section', ['id' => 'packages', 'heading' => t('event.packages'), 'body' => (string) ob_get_clean()]);
