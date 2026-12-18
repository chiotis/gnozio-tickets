<?php
/** Edit the texts of one notification email. @var string $template @var array $texts @var array $errors */
use App\Core\Lang;
use App\Core\View;
use App\Services\Mail\EmailTexts;

$card = 'space-y-5 rounded-lg border border-gray-200 bg-white p-5 shadow-sm';
$base = '/admin/settings/emails/' . $template;
?>
<div class="max-w-5xl space-y-4">
    <a href="<?= e(url('/admin/settings?tab=templates')) ?>" class="text-sm text-gray-600 hover:text-gray-900">← <?= e(t('settings.tab.templates')) ?></a>
    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
        <p class="text-sm text-gray-600"><?= e(t('email_templates.when.' . $template)) ?></p>
        <div class="flex shrink-0 flex-wrap gap-2">
            <?php foreach (Lang::AVAILABLE as $code => $langName): ?>
                <button type="button" class="rounded-md border border-gray-300 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50"
                    data-email-preview="<?= e(url($base . '/preview?lang=' . $code)) ?>" data-email-subject="<?= e(t('email_templates.name.' . $template) . ' · ' . $langName) ?>"><?= e(t('emails.preview')) ?> <?= e(strtoupper($code)) ?></button>
            <?php endforeach; ?>
            <?php if ($template === 'booking_confirmed'): ?>
                <?php foreach (Lang::AVAILABLE as $code => $langName): ?>
                    <button type="button" class="rounded-md border border-gray-300 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50"
                        data-email-preview="<?= e(url($base . '/preview?deposit=1&lang=' . $code)) ?>" data-email-subject="<?= e(t('email_templates.name.' . $template) . ' · ' . t('email_templates.with_deposit') . ' · ' . $langName) ?>"><?= e(t('email_templates.preview_deposit')) ?> <?= e(strtoupper($code)) ?></button>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    <form method="post" action="<?= e(url($base)) ?>" novalidate class="space-y-4">
        <?= csrf_field() ?>
        <section class="<?= $card ?>">
            <p class="text-sm text-gray-600"><?= e(t('email_templates.edit_help')) ?></p>
            <?php foreach (EmailTexts::TEMPLATES[$template] as $key => $params):
                $field = EmailTexts::fieldName($key);
                $multi = EmailTexts::isMultiline($key);
                $help = $params === [] ? t('email_templates.no_placeholders')
                    : t('email_templates.placeholders', ['list' => implode('  ', array_map(static fn ($p) => ':' . $p, $params))]);
                $error = $errors[$field] ?? null;
                $inputClass = 'block w-full rounded-md border bg-white px-3 py-2 text-sm text-gray-900 shadow-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 pr-10 '
                    . ($error ? 'border-red-400 focus:ring-red-200' : 'border-gray-300 focus:border-gray-500 focus:ring-gray-200');
            ?>
                <fieldset>
                    <legend class="mb-1 block text-sm font-medium text-gray-700"><?= e(t('email_templates.key.' . $key)) ?></legend>
                    <div class="grid grid-cols-1 gap-2 <?= $multi ? 'lg:grid-cols-2' : 'sm:grid-cols-2' ?>">
                        <?php foreach (Lang::AVAILABLE as $code => $_): $id = 'f-' . $field . '-' . $code; $default = Lang::get($key, [], $code); ?>
                            <div class="relative">
                                <label for="<?= e($id) ?>" class="pointer-events-none absolute right-2 top-2 rounded bg-gray-100 px-1.5 text-[10px] font-semibold uppercase text-gray-500"><?= e($code) ?></label>
                                <?php if ($multi): ?>
                                    <textarea id="<?= e($id) ?>" name="texts[<?= e($field) ?>][<?= e($code) ?>]" rows="4" lang="<?= e($code) ?>" placeholder="<?= e($default) ?>" class="<?= e($inputClass) ?>"><?= e($texts[$key][$code] ?? '') ?></textarea>
                                <?php else: ?>
                                    <input id="<?= e($id) ?>" name="texts[<?= e($field) ?>][<?= e($code) ?>]" type="text" lang="<?= e($code) ?>" placeholder="<?= e($default) ?>" value="<?= e($texts[$key][$code] ?? '') ?>" class="<?= e($inputClass) ?>">
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($error): ?>
                        <p class="mt-1 text-sm text-red-600"><?= e(t($error)) ?></p>
                    <?php else: ?>
                        <p class="mt-1 text-xs text-gray-500"><?= e($help) ?></p>
                    <?php endif; ?>
                </fieldset>
            <?php endforeach; ?>
        </section>
        <div class="sticky bottom-0 -mx-1 flex items-center justify-end gap-2 bg-gray-50/90 px-1 py-3 backdrop-blur">
            <?php if (EmailTexts::changedCount($template) > 0): ?>
                <button type="submit" form="template-reset" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('email_templates.reset')) ?></button>
            <?php endif; ?>
            <button type="submit" class="rounded-md bg-gray-900 px-5 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
        </div>
    </form>
    <form id="template-reset" method="post" action="<?= e(url($base)) ?>" data-confirm="<?= e(t('email_templates.reset_confirm')) ?>" class="hidden">
        <?= csrf_field() ?><input type="hidden" name="reset" value="1">
    </form>
</div>
