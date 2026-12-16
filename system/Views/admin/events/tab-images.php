<?php
/** @var array $event @var array $errors */
use App\Models\Event;
include __DIR__ . '/_form.php';
$roles = ['hero_image' => $event['hero']['image'], 'hero_logo' => $event['hero']['logo'], 'organiser_logo' => $event['organiser']['logo'], 'og_image' => $event['og_image']];
$langs = array_keys(App\Core\Lang::AVAILABLE);
$input = 'block w-full rounded-md border border-gray-300 bg-white px-2 py-1.5 text-sm shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200';
?>
<div class="space-y-6">
    <form method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/images/upload')) ?>" enctype="multipart/form-data" class="<?= $card ?>">
        <?= csrf_field() ?>
        <h2 class="<?= $h2 ?>"><?= e(t('image.upload')) ?></h2>
        <p class="text-sm text-gray-600"><?= e(t('image.upload_help', ['max' => (int) (App\Services\Media\ImageService::MAX_BYTES / 1048576)])) ?></p>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple required
                   class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-gray-200">
            <button type="submit" class="whitespace-nowrap rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('image.upload_button')) ?></button>
        </div>
    </form>

    <?php if (!$event['images']): ?>
        <div class="rounded-lg border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-600"><?= e(t('image.none')) ?></div>
    <?php else: ?>
        <form id="images-form" method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/images')) ?>" class="space-y-4">
            <?= csrf_field() ?>
            <p class="text-sm text-gray-600"><?= e(t('image.roles_help')) ?> <?= e(t('image.order_help')) ?></p>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" data-sortable="<?= e(t('image.order_changed')) ?>">
                <?php foreach ($event['images'] as $image): $file = $image['file']; ?>
                    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm" data-sort-item>
                        <input type="hidden" name="order[]" value="<?= e($file) ?>">
                        <div class="relative">
                            <img src="<?= e(Event::imageUrl($event['slug'], $file, '480')) ?>" alt="" draggable="false" class="aspect-video w-full bg-gray-100 object-cover">
                            <div class="absolute inset-x-2 top-2 flex items-center justify-between">
                                <span data-sort-handle title="<?= e(t('image.drag')) ?>" aria-hidden="true"
                                      class="flex h-9 w-9 cursor-grab touch-none select-none items-center justify-center rounded-md bg-white/90 text-lg text-gray-700 shadow hover:bg-white active:cursor-grabbing">⠿</span>
                                <span class="flex gap-1">
                                    <button type="button" data-sort-move="prev" title="<?= e(t('image.move_earlier')) ?>" aria-label="<?= e(t('image.move_earlier')) ?>"
                                            class="flex h-9 w-9 items-center justify-center rounded-md bg-white/90 text-gray-700 shadow hover:bg-white">←</button>
                                    <button type="button" data-sort-move="next" title="<?= e(t('image.move_later')) ?>" aria-label="<?= e(t('image.move_later')) ?>"
                                            class="flex h-9 w-9 items-center justify-center rounded-md bg-white/90 text-gray-700 shadow hover:bg-white">→</button>
                                </span>
                            </div>
                        </div>
                        <div class="space-y-3 p-3 text-sm">
                            <div class="grid grid-cols-2 gap-x-3 gap-y-1">
                                <?php foreach ($roles as $role => $current): ?>
                                    <label class="flex items-center gap-1.5 text-gray-700">
                                        <input type="radio" name="<?= e($role) ?>" value="<?= e($file) ?>" <?= $current === $file ? 'checked' : '' ?> class="h-4 w-4 border-gray-300">
                                        <?= e(t('image.role.' . $role)) ?>
                                    </label>
                                <?php endforeach; ?>
                                <label class="flex items-center gap-1.5 text-gray-700">
                                    <input type="checkbox" name="gallery[<?= e($file) ?>]" value="1" <?= !empty($image['gallery']) ? 'checked' : '' ?> class="h-4 w-4 rounded border-gray-300">
                                    <?= e(t('image.role.gallery')) ?>
                                </label>
                            </div>
                            <?php foreach ($langs as $code): ?>
                                <input type="text" name="alt[<?= e($file) ?>][<?= e($code) ?>]" value="<?= e($image['alt'][$code] ?? '') ?>" lang="<?= e($code) ?>"
                                       placeholder="<?= e(t('image.alt') . ' (' . strtoupper($code) . ')') ?>" aria-label="<?= e(t('image.alt') . ' (' . strtoupper($code) . ')') ?>" class="<?= $input ?>">
                            <?php endforeach; ?>
                            <div class="flex justify-end">
                                <button type="submit" form="delete-<?= e(substr($file, 4, 10)) ?>" class="rounded p-1.5 text-gray-500 hover:bg-red-50 hover:text-red-600" title="<?= e(t('image.delete')) ?>" aria-label="<?= e(t('image.delete')) ?>">🗑</button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-3 text-xs text-gray-600">
                    <?php foreach (array_keys($roles) as $role): ?>
                        <label class="flex items-center gap-1"><input type="radio" name="<?= e($role) ?>" value="" <?= $roles[$role] === null ? 'checked' : '' ?> class="h-3.5 w-3.5 border-gray-300"> <?= e(t('image.no_role', ['role' => t('image.role.' . $role)])) ?></label>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="rounded-md bg-gray-900 px-5 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
            </div>
        </form>
        <?php foreach ($event['images'] as $image): ?>
            <form id="delete-<?= e(substr($image['file'], 4, 10)) ?>" method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/images/delete')) ?>" data-confirm="<?= e(t('image.delete_confirm')) ?>" class="hidden">
                <?= csrf_field() ?>
                <input type="hidden" name="file" value="<?= e($image['file']) ?>">
            </form>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
