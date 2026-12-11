<?php
/** Packages come from the booking form in M2; until then a short placeholder with the "from" price. @var array $event */
ob_start(); ?>
<div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-5 text-sm text-gray-600">
    <?php if ($event['from_price_cents'] !== null): ?>
        <p class="mb-1 text-lg font-semibold text-gray-900"><?= e(t('event.from_price', ['price' => money((int) $event['from_price_cents'], $event['currency'])])) ?></p>
    <?php endif; ?>
    <p><?= e(t('event.packages_soon')) ?></p>
</div>
<?php
echo App\Core\View::render('public/blocks/_section', ['id' => 'packages', 'heading' => t('event.packages'), 'body' => (string) ob_get_clean()]);
