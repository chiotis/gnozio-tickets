<?php
use App\Core\Auth;
use App\Core\Lang;

$user = Auth::user();
$siteName = (string) setting('site.name', config('app.name'));
?>
<!DOCTYPE html>
<html lang="<?= e(Lang::locale()) ?>" class="h-full bg-white">
<head>
<?= App\Core\View::partial('head', ['pageTitle' => $pageTitle ?? null, 'meta' => $meta ?? []]) ?>
</head>
<body class="flex min-h-full flex-col text-gray-900 antialiased">
    <header class="border-b border-gray-100 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
            <a href="<?= e(url('/')) ?>" class="truncate text-base font-semibold text-gray-900"><?= e($siteName) ?></a>
            <nav class="flex items-center gap-2 text-sm sm:gap-4">
                <?= App\Core\View::partial('lang-switch') ?>
                <?php if ($user): ?>
                    <?php if (Auth::isStaff($user)): ?>
                        <a href="<?= e(url('/admin')) ?>" class="hidden font-medium text-gray-600 hover:text-gray-900 sm:inline"><?= e(t('home.staff_area')) ?></a>
                    <?php endif; ?>
                    <a href="<?= e(url('/account')) ?>" class="rounded-md px-2 py-1.5 font-medium text-gray-700 hover:bg-gray-100"><?= e(t('account.title')) ?></a>
                <?php else: ?>
                    <a href="<?= e(url('/login')) ?>" class="rounded-md px-2 py-1.5 font-medium text-gray-700 hover:bg-gray-100"><?= e(t('auth.login')) ?></a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    <main class="flex-1"><?= $content ?></main>
    <footer class="border-t border-gray-100 px-4 py-8 text-center text-xs text-gray-500">
        <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2">
            <span>© <?= e(gmdate('Y')) ?> <?= e($siteName) ?></span>
            <?php foreach (App\Models\Page::footer() as $footerPage): ?>
                <a href="<?= e(url(App\Models\Page::url($footerPage['slug']))) ?>" class="hover:text-gray-900"><?= e(App\Models\Page::title($footerPage)) ?></a>
            <?php endforeach; ?>
            <span class="text-gray-500"><?= e(t('app.powered_by')) ?></span>
        </div>
    </footer>
    <?= App\Core\View::partial('toasts') ?>
</body>
</html>
