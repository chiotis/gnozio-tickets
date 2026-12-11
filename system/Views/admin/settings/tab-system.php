<?php
use App\Core\View;
use App\Services\Install\Installer;

$rows = [
    t('settings.version') => APP_VERSION,
    t('settings.php_version') => PHP_VERSION,
    t('settings.database') => 'SQLite ' . App\Core\Database::pdo()->getAttribute(PDO::ATTR_SERVER_VERSION),
    t('settings.timezone') => (string) config('app.timezone'),
    t('settings.installed_at') => format_datetime((string) setting('installed.at', '')),
];
$extensions = array_merge(Installer::REQUIRED_EXTENSIONS, ['gd', 'imagick', 'intl', 'sodium']);
$extHtml = '<ul class="space-y-1 text-sm">';
foreach ($extensions as $ext) {
    $loaded = extension_loaded($ext);
    $extHtml .= '<li class="flex items-center justify-between border-b border-gray-100 py-1.5"><span>' . e($ext) . '</span>'
        . '<span class="rounded px-2 py-0.5 text-xs font-medium ' . ($loaded ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600') . '">'
        . ($loaded ? '✓' : '–') . '</span></li>';
}
$extHtml .= '</ul>';
?>
<?php include __DIR__ . '/_updates.php'; ?>
<div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <tbody class="divide-y divide-gray-100">
            <?php foreach ($rows as $label => $value): ?>
                <tr>
                    <th scope="row" class="w-1/3 px-4 py-3 text-left font-medium text-gray-500"><?= e($label) ?></th>
                    <td class="px-4 py-3 text-gray-900"><?= e($value) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr>
                <th scope="row" class="px-4 py-3 text-left font-medium text-gray-500"><?= e(t('settings.extensions')) ?></th>
                <td class="px-4 py-3">
                    <button type="button" class="text-sm font-medium text-gray-900 underline hover:text-gray-600" data-canvas-open="ext-canvas"><?= e(t('settings.show_extensions')) ?></button>
                </td>
            </tr>
        </tbody>
    </table>
</div>
<?= View::partial('offcanvas', ['id' => 'ext-canvas', 'title' => t('settings.extensions'), 'body' => $extHtml]) ?>
