<?php
/** @var array $event @var array $errors */
use App\Models\Event;
use App\Models\SheetFeed;
use App\Services\Export\SheetFeedBuilder;

include __DIR__ . '/_form.php';
$feed = SheetFeed::forEvent(Event::id($event['slug']));
$action = url('/admin/events/' . $event['slug'] . '/sheet');
$button = 'rounded-md px-4 py-2 text-sm font-semibold';
$copyButton = 'whitespace-nowrap rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50';
?>
<div class="space-y-6">
    <div class="<?= $card ?>">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-semibold text-gray-900"><?= e(t('sheet.title')) ?></h2>
            <span class="rounded-full px-2 py-0.5 text-xs font-medium <?= $feed ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' ?>"><?= e(t($feed ? 'sheet.on' : 'sheet.off')) ?></span>
        </div>
        <p class="text-sm text-gray-600"><?= e(t('sheet.intro')) ?></p>

        <?php if (!$feed): ?>
            <form method="post" action="<?= e($action) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="enable">
                <button type="submit" class="<?= $button ?> bg-gray-900 text-white hover:bg-gray-700"><?= e(t('sheet.enable')) ?></button>
            </form>
        <?php else: $feedUrl = SheetFeed::url((string) $feed['token']); ?>
            <div>
                <label for="sheet-url" class="mb-1 block text-sm font-medium text-gray-700"><?= e(t('sheet.url')) ?></label>
                <div class="flex gap-2">
                    <input id="sheet-url" type="text" readonly value="<?= e($feedUrl) ?>" data-select-on-focus class="block w-full min-w-0 rounded-md border border-gray-300 bg-gray-50 px-3 py-2 font-mono text-xs text-gray-900">
                    <button type="button" data-copy="sheet-url" data-copied="<?= e(t('sheet.copied')) ?>" class="<?= $copyButton ?>"><?= e(t('sheet.copy')) ?></button>
                </div>
                <p class="mt-1 text-xs text-amber-800"><?= e(t('sheet.secret_warning')) ?></p>
            </div>
            <p class="text-sm text-gray-600">
                <?= $feed['last_fetch_at']
                    ? e(t('sheet.last_fetch', ['when' => format_datetime((string) $feed['last_fetch_at']), 'count' => (int) $feed['fetch_count']]))
                    : e(t('sheet.never_fetched')) ?>
            </p>
            <div class="flex flex-wrap gap-2">
                <form method="post" action="<?= e($action) ?>" data-confirm="<?= e(t('sheet.rotate_confirm')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="rotate">
                    <button type="submit" class="<?= $button ?> border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"><?= e(t('sheet.rotate')) ?></button>
                </form>
                <form method="post" action="<?= e($action) ?>" data-confirm="<?= e(t('sheet.disable_confirm')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="disable">
                    <button type="submit" class="<?= $button ?> border border-red-200 bg-white text-red-700 hover:bg-red-50"><?= e(t('sheet.disable')) ?></button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($feed): ?>
        <div class="<?= $card ?>">
            <h2 class="<?= $h2 ?>"><?= e(t('sheet.steps_title')) ?></h2>
            <ol class="list-decimal space-y-1 pl-5 text-sm text-gray-700">
                <?php foreach (['1', '2', '3', '4', '5'] as $n): ?>
                    <li><?= e(t('sheet.step' . $n)) ?></li>
                <?php endforeach; ?>
            </ol>
            <p class="text-sm text-gray-600"><?= e(t('sheet.overwrite_note')) ?></p>
            <div>
                <div class="mb-1 flex items-center justify-between gap-2">
                    <label for="sheet-script" class="block text-sm font-medium text-gray-700"><?= e(t('sheet.script')) ?></label>
                    <button type="button" data-copy="sheet-script" data-copied="<?= e(t('sheet.copied')) ?>" class="<?= $copyButton ?>"><?= e(t('sheet.copy_script')) ?></button>
                </div>
                <textarea id="sheet-script" readonly rows="14" spellcheck="false" class="block w-full rounded-md border border-gray-300 bg-gray-50 px-3 py-2 font-mono text-xs text-gray-900"><?= e(SheetFeedBuilder::script($feedUrl)) ?></textarea>
            </div>
        </div>
    <?php endif; ?>
</div>
