<?php
/**
 * Off-canvas panel (right side). Open with a button that has data-canvas-open="<id>".
 * @var string $id  @var string $title  @var string $body (already escaped HTML)
 * Optional: $width (max-width class), $bodyClass (classes of the scrolling body).
 */
$width ??= 'max-w-lg';
$bodyClass ??= 'flex-1 overflow-y-auto px-6 py-6';
?>
<div id="<?= e($id) ?>" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true" aria-labelledby="<?= e($id) ?>-title" data-canvas>
    <div class="absolute inset-0 bg-black/40 opacity-0 transition-opacity duration-200" data-canvas-close data-canvas-overlay></div>
    <div class="absolute right-0 top-0 flex h-full w-full <?= e($width) ?> translate-x-full flex-col bg-white shadow-xl transition-transform duration-300 ease-in-out" data-canvas-panel>
        <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4">
            <h2 id="<?= e($id) ?>-title" class="truncate text-lg font-semibold text-gray-900"><?= e($title) ?></h2>
            <button type="button" class="rounded p-1 text-gray-500 hover:text-gray-700" data-canvas-close aria-label="<?= e(t('app.close')) ?>">✕</button>
        </div>
        <div class="<?= e($bodyClass) ?>"><?= $body ?></div>
    </div>
</div>
