<?php
/**
 * Visual booking form builder (ADR 0013). form-builder.js draws the outline from the JSON below
 * and edits it in the off-canvas panel; saving posts the JSON, which the server writes as YAML.
 * @var array $event @var array $formData @var array $formErrors @var bool $isStarter
 */
use App\Core\Lang;
use App\Services\Forms\FormBuilder;

App\Core\View::share('meta', ['scripts' => ['conditions.js', 'booking.js', 'form-builder.js'], 'accent' => $event['accent']]);
$now = local_time(now_utc(), $event['timezone'])->format('Y-m-d\TH:i');
$strings = [];
foreach (Lang::lines('en') + Lang::lines(Lang::locale()) as $key => $unused) {
    if (str_starts_with($key, 'fb.')) {
        $strings[substr($key, 3)] = t($key);
    }
}
$payload = [
    'form' => $formData === [] ? new stdClass() : $formData,
    'templates' => FormBuilder::templates(),
    'strings' => $strings,
    'locale' => Lang::locale(),
];
?>
<?php include __DIR__ . '/_form-modes.php'; ?>
<div class="grid gap-6 xl:grid-cols-5" data-form-builder data-preview-url="<?= e(url('/admin/events/' . $event['slug'] . '/form/preview')) ?>">
    <form method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/form')) ?>" class="min-w-0 space-y-4 xl:col-span-3" data-fb-form>
        <?= csrf_field() ?>
        <input type="hidden" name="json" value="" data-fb-json>
        <?php if ($isStarter): ?>
            <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"><?= e(t('fb.starter_notice')) ?></p>
        <?php endif; ?>
        <div class="<?= $formErrors ? '' : 'hidden ' ?>rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" data-form-errors role="alert">
            <p class="font-semibold"><?= e(t('form.has_errors')) ?></p>
            <ul class="mt-1 list-disc space-y-0.5 pl-5 font-mono text-xs" data-form-error-list>
                <?php foreach ($formErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('form.save')) ?></button>
            <button type="button" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" data-fb-settings>⚙ <?= e(t('fb.settings')) ?></button>
            <span class="hidden text-xs font-medium text-amber-700" data-fb-dirty><?= e(t('fb.unsaved')) ?></span>
            <div class="flex w-full items-center gap-2 sm:ml-auto sm:w-auto">
                <label for="fb-template" class="sr-only"><?= e(t('fb.template')) ?></label>
                <select id="fb-template" class="min-w-0 flex-1 rounded-md border border-gray-300 bg-white px-2 py-2 text-sm" data-fb-template>
                    <option value=""><?= e(t('fb.template')) ?>…</option>
                    <?php foreach (FormBuilder::TEMPLATES as $name): ?>
                        <option value="<?= e($name) ?>"><?= e(t('fb.template.' . $name)) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" data-fb-apply-template><?= e(t('fb.template_apply')) ?></button>
            </div>
        </div>
        <div class="space-y-4" data-fb-outline>
            <p class="text-sm text-gray-500"><?= e(t('form.preview_loading')) ?></p>
        </div>
        <a href="<?= e(url('/e/' . $event['slug'] . '/book')) ?>" target="_blank" class="inline-block text-sm font-medium text-gray-600 underline hover:text-gray-900"><?= e(t('form.open_live')) ?> ↗</a>
    </form>
    <div class="min-w-0 xl:col-span-2">
        <div class="xl:sticky xl:top-4">
            <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
                <h2 class="text-sm font-semibold text-gray-900"><?= e(t('form.preview')) ?></h2>
                <label class="text-xs text-gray-600"><?= e(t('form.preview_at')) ?>
                    <input type="datetime-local" value="<?= e($now) ?>" data-preview-at class="ml-1 rounded-md border border-gray-300 px-2 py-1 text-xs">
                </label>
            </div>
            <div class="max-h-screen overflow-y-auto rounded-xl border border-gray-200 bg-white p-4 sm:p-6" data-form-preview>
                <p class="text-sm text-gray-500"><?= e(t('form.preview_loading')) ?></p>
            </div>
        </div>
    </div>
</div>
<?= App\Core\View::render('partials/offcanvas', ['id' => 'fb-panel', 'title' => t('fb.edit'), 'body' => '<div data-fb-panel-body></div>']) ?>
<button type="button" class="hidden" data-canvas-open="fb-panel" data-fb-open-panel></button>
<script type="application/json" id="fb-data"><?= json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
