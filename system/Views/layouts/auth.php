<?php use App\Core\Lang; ?>
<!DOCTYPE html>
<html lang="<?= e(Lang::locale()) ?>" class="h-full bg-gray-50">
<head>
<?= App\Core\View::partial('head', ['pageTitle' => $pageTitle ?? null, 'meta' => ($meta ?? []) + ['noindex' => true]]) ?>
</head>
<body class="flex min-h-full flex-col text-gray-900 antialiased">
    <header class="flex items-center justify-between px-4 py-4 sm:px-6">
        <a href="<?= e(url('/')) ?>" class="text-sm font-semibold text-gray-900"><?= e((string) setting('site.name', config('app.name'))) ?></a>
        <?= App\Core\View::partial('lang-switch') ?>
    </header>
    <main class="flex flex-1 items-start justify-center px-4 py-6 sm:items-center sm:py-12">
        <div class="w-full <?= e($width ?? 'max-w-md') ?>"><?= $content ?></div>
    </main>
    <footer class="px-4 py-6 text-center text-xs text-gray-400"><?= e(t('app.powered_by')) ?></footer>
    <?= App\Core\View::partial('toasts') ?>
</body>
</html>
