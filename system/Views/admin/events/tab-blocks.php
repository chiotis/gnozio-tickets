<?php
/** Turn page blocks on and off and set their order. @var array $event @var array $errors */
include __DIR__ . '/_form.php';
?>
<form method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/blocks')) ?>" class="space-y-4">
    <?= csrf_field() ?>
    <p class="text-sm text-gray-600"><?= e(t('events.blocks_help')) ?></p>
    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="w-20 px-4 py-3"><?= e(t('events.order')) ?></th><th class="px-4 py-3"><?= e(t('events.block')) ?></th><th class="w-24 px-4 py-3 text-center"><?= e(t('events.shown')) ?></th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($event['blocks'] as $i => $block): $type = $block['type']; $fixed = in_array($type, ['hero', 'key_facts'], true); ?>
                    <tr>
                        <td class="px-4 py-2">
                            <?php if ($fixed): ?>
                                <input type="hidden" name="order[<?= e($type) ?>]" value="<?= $i - 100 ?>"><span class="text-xs text-gray-500"><?= e(t('events.top')) ?></span>
                            <?php else: ?>
                                <input type="number" name="order[<?= e($type) ?>]" value="<?= $i + 1 ?>" min="1" max="99" aria-label="<?= e(t('events.order')) ?>" class="w-16 rounded-md border border-gray-300 px-2 py-1 text-sm">
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-2">
                            <p class="font-medium text-gray-900"><?= e(t('events.block.' . $type)) ?></p>
                            <p class="text-xs text-gray-500"><?= e(t('events.block_help.' . $type)) ?></p>
                        </td>
                        <td class="px-4 py-2 text-center"><input type="checkbox" name="enabled[<?= e($type) ?>]" value="1" <?= $block['enabled'] ? 'checked' : '' ?> aria-label="<?= e(t('events.shown')) ?>" class="h-4 w-4 rounded border-gray-300"></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $save ?>
</form>
