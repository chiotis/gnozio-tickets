<?php /** Admin → Pages. @var array $pages */
use App\Models\Page;
?>
<div class="max-w-5xl space-y-4">
    <div class="flex items-center justify-between gap-3">
        <p class="text-sm text-gray-600"><?= e(t('pages.intro')) ?></p>
        <a href="<?= e(url('/admin/pages/new')) ?>" class="shrink-0 rounded-md bg-gray-900 px-3 py-2 text-sm font-semibold text-white hover:bg-gray-700">+ <?= e(t('pages.new')) ?></a>
    </div>
    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3"><?= e(t('pages.page')) ?></th>
                    <th class="hidden px-4 py-3 sm:table-cell"><?= e(t('pages.languages')) ?></th>
                    <th class="hidden px-4 py-3 sm:table-cell"><?= e(t('pages.footer')) ?></th>
                    <th class="px-4 py-3 text-right"><span class="sr-only"><?= e(t('app.actions')) ?></span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($pages as $p): $href = url('/admin/pages/' . $p['slug']); ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <a href="<?= e($href) ?>" class="font-medium text-gray-900 hover:underline"><?= e(Page::title($p)) ?></a>
                            <?php if ($p['builtin']): ?><span class="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-600"><?= e(t('pages.builtin')) ?></span><?php endif; ?>
                            <p class="text-xs text-gray-500"><?= e(Page::url($p['slug'])) ?></p>
                        </td>
                        <td class="hidden px-4 py-3 sm:table-cell">
                            <?php foreach (App\Core\Lang::AVAILABLE as $code => $_): $has = trim($p['body'][$code] ?? '') !== ''; ?>
                                <span class="mr-1 rounded px-1.5 py-0.5 text-xs font-semibold uppercase <?= $has ? 'bg-green-50 text-green-800' : 'bg-amber-50 text-amber-800' ?>" title="<?= e(t($has ? 'pages.has_text' : 'pages.no_text')) ?>"><?= e($code) ?><?= $has ? '' : ' –' ?></span>
                            <?php endforeach; ?>
                        </td>
                        <td class="hidden px-4 py-3 text-gray-700 sm:table-cell"><?= e(t($p['footer'] ? 'app.yes' : 'app.no')) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <a href="<?= e($href) ?>" class="inline-flex rounded p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-900" title="<?= e(t('app.edit')) ?>" aria-label="<?= e(t('app.edit')) ?>">✎</a>
                            <?php if ($p['exists']): ?>
                                <a href="<?= e(url(Page::url($p['slug']))) ?>" target="_blank" class="inline-flex rounded p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-900" title="<?= e(t('pages.view')) ?>" aria-label="<?= e(t('pages.view')) ?>">↗</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
