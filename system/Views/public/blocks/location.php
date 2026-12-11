<?php
/** @var array $event */
use App\Services\Content\Embed;

if (!$event['locations']) {
    return;
}
ob_start(); ?>
<div class="space-y-6">
    <?php foreach ($event['locations'] as $loc):
        $hasPoint = is_numeric($loc['lat'] ?? null) && is_numeric($loc['lng'] ?? null);
        $address = tr($loc['address']); ?>
        <div>
            <p class="font-medium text-gray-900"><?= e(tr($loc['name'])) ?></p>
            <?php if ($address !== ''): ?>
                <p class="text-sm text-gray-600"><?= e($address) ?></p>
            <?php endif; ?>
            <?php if ($hasPoint): ?>
                <iframe src="<?= e(Embed::map((float) $loc['lat'], (float) $loc['lng'])) ?>" title="<?= e(t('event.map_of', ['place' => tr($loc['name'])])) ?>"
                        loading="lazy" referrerpolicy="no-referrer" class="mt-3 h-64 w-full rounded-lg border border-gray-200"></iframe>
            <?php endif; ?>
            <a href="<?= e(Embed::directions($hasPoint ? (float) $loc['lat'] : null, $hasPoint ? (float) $loc['lng'] : null, tr($loc['name']) . ' ' . $address)) ?>"
               target="_blank" rel="noopener" class="mt-2 inline-block text-sm font-medium text-gray-900 underline"><?= e(t('event.directions')) ?></a>
        </div>
    <?php endforeach; ?>
</div>
<?php
echo App\Core\View::render('public/blocks/_section', ['id' => 'location', 'heading' => t('event.location'), 'body' => (string) ob_get_clean()]);
