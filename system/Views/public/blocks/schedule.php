<?php
/** @var array $event */
if (!$event['schedule']) {
    return;
}
$days = [];
foreach ($event['schedule'] as $item) {
    $days[$item['date'] ?? ''][] = $item;
}
ob_start(); ?>
<div class="space-y-6">
    <?php foreach ($days as $date => $items): ?>
        <div>
            <?php if ($date !== ''): ?>
                <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-(--accent)"><?= e(format_day(new DateTimeImmutable($date), true, false)) ?></h3>
            <?php endif; ?>
            <ol class="divide-y divide-gray-100 rounded-lg border border-gray-200">
                <?php foreach ($items as $item): ?>
                    <li class="flex gap-4 p-4">
                        <span class="w-12 shrink-0 text-sm font-semibold tabular-nums text-gray-900"><?= e($item['time'] ?? '') ?></span>
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900"><?= e(tr($item['title'])) ?></p>
                            <?php if (tr($item['location'] ?? '') !== ''): ?>
                                <p class="text-sm text-gray-500"><?= e(tr($item['location'])) ?></p>
                            <?php endif; ?>
                            <?php if (tr($item['description'] ?? '') !== ''): ?>
                                <p class="mt-1 whitespace-pre-line text-sm text-gray-600"><?= e(tr($item['description'])) ?></p>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    <?php endforeach; ?>
</div>
<?php
echo App\Core\View::render('public/blocks/_section', ['id' => 'schedule', 'heading' => t('event.schedule'), 'body' => (string) ob_get_clean()]);
