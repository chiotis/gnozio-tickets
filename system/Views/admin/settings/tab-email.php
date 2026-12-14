<?php
use App\Core\View;
/** @var array $errors */
$field = fn (array $args) => View::partial('field', $args + ['errors' => $errors]);
?>
<form method="post" action="<?= e(url('/admin/settings/email')) ?>" novalidate class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
    <?= csrf_field() ?>
    <p class="text-sm text-gray-600"><?= e(t('settings.email_help')) ?></p>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?= $field(['name' => 'from_name', 'label' => t('settings.from_name'), 'value' => old('from_name', (string) setting('mail.from_name', ''))]) ?>
        <?= $field(['name' => 'from_email', 'label' => t('settings.from_email'), 'type' => 'email', 'value' => old('from_email', (string) setting('mail.from_email', ''))]) ?>
    </div>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="sm:col-span-2"><?= $field(['name' => 'smtp_host', 'label' => t('settings.smtp_host'), 'value' => old('smtp_host', (string) setting('mail.smtp_host', ''))]) ?></div>
        <?= $field(['name' => 'smtp_port', 'label' => t('settings.smtp_port'), 'type' => 'text', 'value' => old('smtp_port', (string) setting('mail.smtp_port', '587'))]) ?>
    </div>
    <?= $field(['name' => 'smtp_encryption', 'label' => t('settings.smtp_encryption'), 'value' => old('smtp_encryption', (string) setting('mail.smtp_encryption', 'tls')),
        'options' => ['tls' => 'STARTTLS', 'ssl' => 'SSL/TLS', '' => t('settings.smtp_encryption_none')]]) ?>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?= $field(['name' => 'smtp_username', 'label' => t('settings.smtp_username'), 'value' => old('smtp_username', (string) setting('mail.smtp_username', '')), 'autocomplete' => 'off']) ?>
        <?= $field(['name' => 'smtp_password', 'label' => t('settings.smtp_password'), 'type' => 'password', 'autocomplete' => 'new-password', 'help' => t('settings.smtp_password_help')]) ?>
    </div>
    <div class="flex justify-end">
        <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button>
    </div>
</form>

<form method="post" action="<?= e(url('/admin/settings/email/test')) ?>" class="mt-4 flex flex-col gap-3 rounded-lg border border-gray-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
    <?= csrf_field() ?>
    <p class="text-sm text-gray-600"><?= e(t('settings.test_help')) ?></p>
    <button type="submit" class="whitespace-nowrap rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('settings.test_button')) ?></button>
</form>

<?php $log = App\Models\EmailLog::recent(); ?>
<h2 class="mb-2 mt-8 text-sm font-semibold uppercase tracking-wide text-gray-500"><?= e(t('settings.email_log')) ?></h2>
<?php if (!$log): ?>
    <p class="text-sm text-gray-500"><?= e(t('settings.email_log_empty')) ?></p>
<?php else: ?>
    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr><th class="px-4 py-2"><?= e(t('settings.email_when')) ?></th><th class="px-4 py-2"><?= e(t('settings.email_to')) ?></th><th class="px-4 py-2"><?= e(t('settings.email_subject')) ?></th><th class="px-4 py-2"><?= e(t('admin.status')) ?></th><th class="px-4 py-2"><span class="sr-only"><?= e(t('emails.preview')) ?></span></th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($log as $row): ?>
                    <tr>
                        <td class="whitespace-nowrap px-4 py-2 text-gray-600"><?= e(format_datetime($row['created_at'])) ?></td>
                        <td class="px-4 py-2 text-gray-900"><?= e($row['to']) ?></td>
                        <td class="px-4 py-2 text-gray-700"><?= e($row['subject']) ?></td>
                        <td class="px-4 py-2">
                            <?php if ($row['status'] === 'sent'): ?>
                                <span class="rounded bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800"><?= e(t('settings.email_sent')) ?></span>
                            <?php else: ?>
                                <span class="rounded bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800" title="<?= e((string) $row['error']) ?>"><?= e(t('settings.email_failed')) ?></span>
                                <p class="mt-1 max-w-xs truncate text-xs text-red-700" title="<?= e((string) $row['error']) ?>"><?= e((string) $row['error']) ?></p>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-2 text-right">
                            <?php if ($row['has_html']): ?>
                                <button type="button" class="whitespace-nowrap rounded-md border border-gray-300 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50"
                                    data-email-preview="<?= e(url('/admin/emails/' . (int) $row['id'] . '/preview')) ?>" data-email-subject="<?= e($row['subject']) ?>"><?= e(t('emails.preview')) ?></button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
