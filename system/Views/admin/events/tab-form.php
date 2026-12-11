<?php
/** Booking form editor. @var array $event @var string $yaml @var array $formErrors @var bool $isStarter */
App\Core\View::share('meta', ['scripts' => ['conditions.js', 'booking.js', 'form-editor.js'], 'accent' => $event['accent']]);
$now = local_time(now_utc(), $event['timezone'])->format('Y-m-d\TH:i');
?>
<?php include __DIR__ . "/_form-modes.php"; ?>
<div class="grid gap-6 xl:grid-cols-2" data-form-editor data-preview-url="<?= e(url('/admin/events/' . $event['slug'] . '/form/preview')) ?>">
    <form method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/form')) ?>" class="space-y-4" data-form-source>
        <?= csrf_field() ?>
        <?php if ($isStarter): ?>
            <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"><?= e(t('form.starter_notice')) ?></p>
        <?php endif; ?>
        <div class="<?= $formErrors ? '' : 'hidden ' ?>rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" data-form-errors role="alert">
            <p class="font-semibold"><?= e(t('form.has_errors')) ?></p>
            <ul class="mt-1 list-disc space-y-0.5 pl-5 font-mono text-xs" data-form-error-list>
                <?php foreach ($formErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
        <label for="form-yaml" class="block text-sm font-medium text-gray-700"><?= e(t('form.yaml')) ?></label>
        <textarea id="form-yaml" name="yaml" rows="32" spellcheck="false" autocapitalize="off" autocomplete="off" wrap="off"
                  class="block w-full rounded-md border border-gray-300 bg-gray-950 p-3 font-mono text-xs leading-5 text-gray-100 shadow-sm focus:outline-none focus:ring-2 focus:ring-gray-400"><?= e($yaml) ?></textarea>
        <p class="text-xs text-gray-500"><?= e(t('form.help')) ?> <a href="https://github.com/chiotis/gnozio-tickets/blob/main/docs/BOOKING_FORM.md" target="_blank" rel="noopener" class="underline">docs/BOOKING_FORM.md ↗</a></p>
        <div class="flex items-center gap-3">
            <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('form.save')) ?></button>
            <a href="<?= e(url('/e/' . $event['slug'] . '/book')) ?>" target="_blank" class="text-sm font-medium text-gray-600 underline hover:text-gray-900"><?= e(t('form.open_live')) ?> ↗</a>
        </div>
    </form>
    <div>
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-sm font-semibold text-gray-900"><?= e(t('form.preview')) ?></h2>
            <label class="text-xs text-gray-600"><?= e(t('form.preview_at')) ?>
                <input type="datetime-local" value="<?= e($now) ?>" data-preview-at class="ml-1 rounded-md border border-gray-300 px-2 py-1 text-xs">
            </label>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 sm:p-6" data-form-preview>
            <p class="text-sm text-gray-500"><?= e(t('form.preview_loading')) ?></p>
        </div>
    </div>
</div>
