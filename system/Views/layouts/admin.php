<?php
use App\Core\Auth;
use App\Core\Lang;

$user = Auth::user();
$active ??= '';
$nav = [
    'dashboard' => ['href' => '/admin', 'label' => t('admin.dashboard'), 'role' => 'checkin'],
    'bookings' => ['href' => '/admin/bookings', 'label' => t('bookings.title'), 'role' => 'staff'],
    'reports' => ['href' => '/admin/reports/codes', 'label' => t('reports.nav'), 'role' => 'staff'],
    'events' => ['href' => '/admin/events', 'label' => t('events.title'), 'role' => 'admin'],
    'codes' => ['href' => '/admin/codes', 'label' => t('codes.title'), 'role' => 'admin'],
    'pages' => ['href' => '/admin/pages', 'label' => t('pages.title'), 'role' => 'admin'],
    'users' => ['href' => '/admin/users', 'label' => t('users.title'), 'role' => 'admin'],
    'settings' => ['href' => '/admin/settings', 'label' => t('settings.title'), 'role' => 'admin'],
];
$navHtml = '';
foreach ($nav as $key => $item) {
    if (!Auth::hasRole($item['role'])) {
        continue;
    }
    $cls = $active === $key ? 'bg-gray-800 text-white' : 'text-gray-300 hover:bg-gray-800 hover:text-white';
    $navHtml .= '<a href="' . e(url($item['href'])) . '" class="block rounded-md px-3 py-2 text-sm font-medium ' . $cls . '">' . e($item['label']) . '</a>';
}
?>
<!DOCTYPE html>
<html lang="<?= e(Lang::locale()) ?>" class="h-full bg-gray-50">
<head>
<?= App\Core\View::partial('head', ['pageTitle' => $pageTitle ?? null, 'meta' => ['noindex' => true] + ($meta ?? [])]) ?>
</head>
<body class="h-full text-gray-900 antialiased">
    <aside class="fixed inset-y-0 left-0 hidden w-64 flex-col bg-gray-900 lg:flex">
        <div class="px-6 py-5 text-sm font-semibold text-white"><?= e((string) setting('site.name', config('app.name'))) ?></div>
        <nav class="flex-1 space-y-1 px-3" aria-label="<?= e(t('admin.nav_main')) ?>"><?= $navHtml ?></nav>
        <div class="px-6 py-4 text-xs text-gray-400"><?= e(t('app.version', ['version' => APP_VERSION])) ?></div>
    </aside>

    <div class="lg:pl-64">
        <header class="sticky top-0 z-30 flex items-center justify-between gap-4 border-b border-gray-200 bg-white px-4 py-3 sm:px-6">
            <div class="flex items-center gap-3">
                <button type="button" class="rounded-md border border-gray-300 px-3 py-1.5 text-sm lg:hidden" data-canvas-open="nav-canvas"><?= e(t('app.menu')) ?></button>
                <h1 class="text-base font-semibold text-gray-900"><?= e($pageTitle ?? '') ?></h1>
            </div>
            <div class="flex items-center gap-3">
                <?= App\Core\View::partial('lang-switch') ?>
                <a href="<?= e(url('/')) ?>" class="hidden text-sm text-gray-500 hover:text-gray-900 sm:inline"><?= e(t('admin.view_site')) ?></a>
                <form method="post" action="<?= e(url('/logout')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="text-sm text-gray-500 hover:text-gray-900" title="<?= e(t('admin.signed_in_as', ['name' => $user['name'] ?? ''])) ?>"><?= e(t('auth.logout')) ?></button>
                </form>
            </div>
        </header>
        <main class="px-4 py-6 sm:px-6 sm:py-8"><?= $content ?></main>
    </div>

    <?= App\Core\View::partial('offcanvas', [
        'id' => 'nav-canvas',
        'title' => t('app.menu'),
        'body' => '<nav class="space-y-1 rounded-lg bg-gray-900 p-3" aria-label="' . e(t('admin.nav_menu')) . '">' . $navHtml . '</nav>',
    ]) ?>
    <?= App\Core\View::partial('offcanvas', [
        'id' => 'email-preview',
        'title' => t('emails.preview'),
        'width' => 'max-w-2xl',
        'bodyClass' => 'flex-1 bg-gray-100',
        'body' => '<iframe class="h-full w-full border-0" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" title="' . e(t('emails.preview')) . '" data-email-preview-frame></iframe>',
    ]) ?>
    <?= App\Core\View::partial('toasts') ?>
</body>
</html>
