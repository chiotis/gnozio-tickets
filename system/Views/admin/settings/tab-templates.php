<?php
/** Settings → Email templates: the list. */
use App\Services\Mail\EmailTexts;

$groups = [];
foreach (array_keys(EmailTexts::TEMPLATES) as $name) {
    $groups[EmailTexts::AUDIENCE[$name]][] = $name;
}
?>
<p class="mb-4 text-sm text-gray-600"><?= e(t('email_templates.intro')) ?></p>
<?php foreach (['buyer', 'staff', 'account'] as $audience): ?>
    <h2 class="mb-2 mt-6 text-sm font-semibold uppercase tracking-wide text-gray-500 first:mt-0"><?= e(t('email_templates.group.' . $audience)) ?></h2>
    <div class="divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
        <?php foreach ($groups[$audience] ?? [] as $name): $changed = EmailTexts::changedCount($name); $href = url('/admin/settings/emails/' . $name); ?>
            <div class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                <a href="<?= e($href) ?>" class="min-w-0 flex-1">
                    <span class="font-medium text-gray-900"><?= e(t('email_templates.name.' . $name)) ?></span>
                    <?php if ($changed > 0): ?>
                        <span class="ml-1 rounded bg-blue-50 px-1.5 py-0.5 text-xs font-medium text-blue-800"><?= e(t('email_templates.changed')) ?></span>
                    <?php endif; ?>
                    <span class="block text-xs text-gray-500"><?= e(t('email_templates.when.' . $name)) ?></span>
                </a>
                <div class="flex shrink-0 items-center gap-1">
                    <button type="button" class="rounded-md border border-gray-300 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50"
                        data-email-preview="<?= e($href . '/preview?lang=' . App\Core\Lang::locale()) ?>" data-email-subject="<?= e(t('email_templates.name.' . $name)) ?>"><?= e(t('emails.preview')) ?></button>
                    <a href="<?= e($href) ?>" class="inline-flex rounded p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-900" title="<?= e(t('app.edit')) ?>" aria-label="<?= e(t('app.edit')) ?>">✎</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
