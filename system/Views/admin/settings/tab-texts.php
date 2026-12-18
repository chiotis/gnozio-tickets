<?php
/** Settings → Site texts: the groups. */
use App\Services\Content\SiteTexts;
?>
<p class="mb-4 text-sm text-gray-600"><?= e(t('site_texts.intro')) ?></p>
<div class="divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
    <?php foreach (array_keys(SiteTexts::GROUPS) as $name): $changed = SiteTexts::changedCount($name); ?>
        <a href="<?= e(url('/admin/settings/texts/' . $name)) ?>" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
            <span class="min-w-0 flex-1">
                <span class="font-medium text-gray-900"><?= e(t('site_texts.name.' . $name)) ?></span>
                <?php if ($changed > 0): ?>
                    <span class="ml-1 rounded bg-blue-50 px-1.5 py-0.5 text-xs font-medium text-blue-800"><?= e(t('site_texts.changed', ['n' => $changed])) ?></span>
                <?php endif; ?>
                <span class="block text-xs text-gray-500"><?= e(t('site_texts.where.' . $name)) ?></span>
            </span>
            <span class="shrink-0 text-gray-500" aria-hidden="true">✎</span>
        </a>
    <?php endforeach; ?>
</div>
