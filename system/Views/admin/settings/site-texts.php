<?php
/** Edit the texts of one group of the public site. @var string $group @var array $texts @var array $errors */
use App\Core\Lang;
use App\Services\Content\SiteTexts;

$base = '/admin/settings/texts/' . $group;
?>
<div class="max-w-5xl space-y-4">
    <a href="<?= e(url('/admin/settings?tab=texts')) ?>" class="text-sm text-gray-600 hover:text-gray-900">← <?= e(t('settings.tab.texts')) ?></a>
    <p class="text-sm text-gray-600"><?= e(t('site_texts.where.' . $group)) ?></p>
    <form method="post" action="<?= e(url($base)) ?>" novalidate class="space-y-4">
        <?= csrf_field() ?>
        <section class="space-y-5 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm text-gray-600"><?= e(t('site_texts.edit_help')) ?></p>
            <?php foreach (SiteTexts::keys($group) as $key):
                $field = SiteTexts::fieldName($key);
                $params = SiteTexts::placeholders($key);
                $error = $errors[$field] ?? null;
                $inputClass = 'block w-full rounded-md border bg-white px-3 py-2 pr-10 text-sm text-gray-900 shadow-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 '
                    . ($error ? 'border-red-400 focus:ring-red-200' : 'border-gray-300 focus:border-gray-500 focus:ring-gray-200');
            ?>
                <fieldset>
                    <legend class="mb-1 block text-sm font-medium text-gray-700"><?= e(Lang::builtin($key)) ?></legend>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <?php foreach (Lang::AVAILABLE as $code => $_): $id = 'f-' . $field . '-' . $code; ?>
                            <div class="relative">
                                <label for="<?= e($id) ?>" class="pointer-events-none absolute right-2 top-2 rounded bg-gray-100 px-1.5 text-[10px] font-semibold uppercase text-gray-500"><?= e($code) ?></label>
                                <input id="<?= e($id) ?>" name="texts[<?= e($field) ?>][<?= e($code) ?>]" type="text" lang="<?= e($code) ?>" placeholder="<?= e(Lang::builtin($key, $code)) ?>" value="<?= e($texts[$key][$code] ?? '') ?>" class="<?= e($inputClass) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($error): ?>
                        <p class="mt-1 text-sm text-red-600"><?= e(t($error)) ?></p>
                    <?php elseif ($params): ?>
                        <p class="mt-1 text-xs text-gray-500"><?= e(t('email_templates.placeholders', ['list' => implode('  ', array_map(static fn ($p) => ':' . $p, $params))])) ?></p>
                    <?php endif; ?>
                </fieldset>
            <?php endforeach; ?>
        </section>
        <div class="sticky bottom-0 -mx-1 flex items-center justify-end gap-2 bg-gray-50/90 px-1 py-3 backdrop-blur">
            <?php if (SiteTexts::changedCount($group) > 0): ?>
                <button type="submit" form="texts-reset" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('email_templates.reset')) ?></button>
            <?php endif; ?>
            <button type="submit" class="rounded-md bg-gray-900 px-5 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
        </div>
    </form>
    <form id="texts-reset" method="post" action="<?= e(url($base)) ?>" data-confirm="<?= e(t('site_texts.reset_confirm')) ?>" class="hidden">
        <?= csrf_field() ?><input type="hidden" name="reset" value="1">
    </form>
</div>
