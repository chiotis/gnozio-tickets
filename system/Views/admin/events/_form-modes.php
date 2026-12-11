<?php /** Switch between the visual builder and the YAML editor. @var array $event @var string $tab */ ?>
<div class="mb-4 flex flex-wrap items-center gap-3">
    <nav class="inline-flex rounded-lg border border-gray-200 bg-white p-0.5 text-sm" aria-label="<?= e(t('fb.mode')) ?>">
        <?php foreach (['builder' => '', 'form' => '?mode=yaml'] as $mode => $query): ?>
            <a href="<?= e(url('/admin/events/' . $event['slug'] . '/form' . $query)) ?>"
               class="rounded-md px-3 py-1.5 font-medium <?= $tab === $mode ? 'bg-gray-900 text-white' : 'text-gray-600 hover:text-gray-900' ?>"
               <?= $tab === $mode ? 'aria-current="page"' : '' ?>><?= e(t($mode === 'builder' ? 'fb.mode_visual' : 'fb.mode_yaml')) ?></a>
        <?php endforeach; ?>
    </nav>
    <p class="text-xs text-gray-500"><?= e(t($tab === 'builder' ? 'fb.mode_visual_help' : 'fb.mode_yaml_help')) ?></p>
</div>
