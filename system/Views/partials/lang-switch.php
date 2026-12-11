<?php
use App\Core\Lang;
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
?>
<div class="flex items-center gap-1 text-xs" aria-label="<?= e(t('app.language')) ?>">
    <?php foreach (Lang::AVAILABLE as $code => $label): ?>
        <a href="<?= e($path . '?lang=' . $code) ?>" lang="<?= e($code) ?>"
           class="rounded px-2 py-1 font-medium uppercase <?= Lang::locale() === $code ? 'bg-gray-900 text-white' : 'text-gray-500 hover:bg-gray-100 hover:text-gray-900' ?>"><?= e($code) ?></a>
    <?php endforeach; ?>
</div>
