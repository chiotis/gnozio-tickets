<?php
/**
 * Admin → Users. @var array $users @var int $total @var int $page @var int $pages
 * @var array{q:string,type:string,status:string} $filters @var array $counts @var array $roles
 */
use App\Core\Lang;
use App\Core\View;

$input = 'block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200';
$lbl = 'mb-1 block text-sm font-medium text-gray-700';
$filtered = $filters['q'] !== '' || $filters['type'] !== 'all' || $filters['status'] !== 'all';
$pageUrl = static fn (int $p): string => url('/admin/users?' . http_build_query(array_filter($filters + ['page' => $p], static fn ($v) => $v !== '' && $v !== 'all' && $v !== 1)));
$tabs = ['all' => t('users.type.all'), 'buyers' => t('users.type.buyers') . ' (' . $counts['buyers'] . ')', 'staff' => t('users.type.staff') . ' (' . $counts['staff'] . ')'];
ob_start(); ?>
<form method="post" action="<?= e(url('/admin/users')) ?>" class="space-y-4">
    <?= csrf_field() ?>
    <p class="text-sm text-gray-600"><?= e(t('users.invite_help')) ?></p>
    <div><label class="<?= $lbl ?>" for="inv-name"><?= e(t('users.name')) ?></label><input id="inv-name" name="name" required class="<?= $input ?>"></div>
    <div><label class="<?= $lbl ?>" for="inv-email"><?= e(t('users.email')) ?></label><input id="inv-email" type="email" name="email" required autocomplete="off" class="<?= $input ?>"></div>
    <div class="grid grid-cols-2 gap-4">
        <div><label class="<?= $lbl ?>" for="inv-role"><?= e(t('users.role')) ?></label>
            <select id="inv-role" name="role" class="<?= $input ?>">
                <?php foreach ($roles as $r): ?><option value="<?= e($r) ?>"<?= $r === 'staff' ? ' selected' : '' ?>><?= e(t('users.role.' . $r)) ?></option><?php endforeach; ?>
            </select></div>
        <div><label class="<?= $lbl ?>" for="inv-locale"><?= e(t('users.locale')) ?></label>
            <select id="inv-locale" name="locale" class="<?= $input ?>">
                <?php foreach (Lang::AVAILABLE as $code => $name): ?><option value="<?= e($code) ?>"<?= $code === Lang::locale() ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
            </select></div>
    </div>
    <p class="text-xs text-gray-500"><?= e(t('users.roles_help')) ?></p>
    <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
        <button type="button" data-canvas-close class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?= e(t('app.cancel')) ?></button>
        <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('users.invite_send')) ?></button>
    </div>
</form>
<?php $inviteForm = (string) ob_get_clean(); ?>
<div class="max-w-6xl space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <nav class="flex gap-1 rounded-lg bg-gray-100 p-1 text-sm" aria-label="<?= e(t('users.type')) ?>">
            <?php foreach ($tabs as $key => $label): ?>
                <a href="<?= e(url('/admin/users' . ($key === 'all' ? '' : '?type=' . $key))) ?>"
                   class="rounded-md px-3 py-1.5 font-medium <?= $filters['type'] === $key ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-900' ?>"<?= $filters['type'] === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="flex shrink-0 items-center gap-2">
            <button type="button" data-toggle="user-filters" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 <?= $filtered ? 'ring-2 ring-gray-900' : '' ?>"><?= e(t('app.filter')) ?></button>
            <button type="button" data-canvas-open="user-new" class="rounded-md bg-gray-900 px-3 py-2 text-sm font-semibold text-white hover:bg-gray-700">+ <?= e(t('users.invite')) ?></button>
        </div>
    </div>
    <form id="user-filters" method="get" action="<?= e(url('/admin/users')) ?>" class="<?= $filtered ? '' : 'hidden ' ?>grid gap-3 rounded-lg border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-[1fr_auto_auto_auto] sm:items-end">
        <div><label class="<?= $lbl ?>" for="f-q"><?= e(t('app.search')) ?></label><input id="f-q" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(t('users.search_placeholder')) ?>" class="<?= $input ?>"></div>
        <div><label class="<?= $lbl ?>" for="f-type"><?= e(t('users.type')) ?></label>
            <select id="f-type" name="type" class="<?= $input ?>"><?php foreach (['all', 'buyers', 'staff'] as $v): ?><option value="<?= $v ?>"<?= $filters['type'] === $v ? ' selected' : '' ?>><?= e(t('users.type.' . $v)) ?></option><?php endforeach; ?></select></div>
        <div><label class="<?= $lbl ?>" for="f-status"><?= e(t('users.status')) ?></label>
            <select id="f-status" name="status" class="<?= $input ?>"><?php foreach (['all', 'active', 'disabled'] as $v): ?><option value="<?= $v ?>"<?= $filters['status'] === $v ? ' selected' : '' ?>><?= e(t('users.status.' . $v)) ?></option><?php endforeach; ?></select></div>
        <div class="flex gap-2">
            <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white"><?= e(t('app.apply')) ?></button>
            <?php if ($filtered): ?><a href="<?= e(url('/admin/users')) ?>" class="rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50"><?= e(t('users.clear')) ?></a><?php endif; ?>
        </div>
    </form>
    <p class="text-sm text-gray-600"><?= e(t('users.count', ['count' => $total])) ?></p>
    <?php if (!$users): ?>
        <div class="rounded-lg border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-600"><?= e(t($filtered ? 'users.none_found' : 'users.empty')) ?></div>
    <?php else: ?>
        <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-3"><?= e(t('users.name')) ?></th><th class="hidden px-4 py-3 sm:table-cell"><?= e(t('users.role')) ?></th>
                        <th class="px-4 py-3 text-right"><?= e(t('users.bookings')) ?></th><th class="hidden px-4 py-3 text-right md:table-cell"><?= e(t('users.paid')) ?></th>
                        <th class="hidden px-4 py-3 lg:table-cell"><?= e(t('users.created')) ?></th><th class="hidden px-4 py-3 lg:table-cell"><?= e(t('users.last_login')) ?></th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($users as $u): ?>
                        <tr class="<?= $u['status'] === 'disabled' ? 'text-gray-500' : '' ?> hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <a href="<?= e(url('/admin/users/' . $u['id'])) ?>" class="font-medium text-gray-900 hover:underline"><?= e($u['name']) ?></a>
                                <div class="break-words text-xs text-gray-500"><?= e($u['email']) ?></div>
                                <?php if ($u['email_verified_at'] === null): ?><div class="text-xs text-amber-700"><?= e(t('users.unverified')) ?></div><?php endif; ?>
                                <div class="mt-1 sm:hidden"><?= View::partial('role-badge', ['role' => $u['role'], 'status' => $u['status']]) ?></div>
                            </td>
                            <td class="hidden px-4 py-3 sm:table-cell"><?= View::partial('role-badge', ['role' => $u['role'], 'status' => $u['status']]) ?></td>
                            <td class="px-4 py-3 text-right tabular-nums"><?= (int) $u['bookings'] ?></td>
                            <td class="hidden whitespace-nowrap px-4 py-3 text-right tabular-nums md:table-cell"><?= e(money((int) $u['paid_cents'])) ?></td>
                            <td class="hidden whitespace-nowrap px-4 py-3 lg:table-cell"><?= e(format_datetime($u['created_at'], 'd/m/Y')) ?></td>
                            <td class="hidden whitespace-nowrap px-4 py-3 lg:table-cell"><?= e($u['last_login_at'] ? format_datetime($u['last_login_at']) : '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($pages > 1): ?>
            <nav class="flex items-center justify-between text-sm" aria-label="<?= e(t('users.pages')) ?>">
                <span class="text-gray-600"><?= e(t('users.page', ['page' => $page, 'pages' => $pages])) ?></span>
                <span class="flex gap-2">
                    <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 hover:bg-gray-50">← <?= e(t('users.prev')) ?></a><?php endif; ?>
                    <?php if ($page < $pages): ?><a href="<?= e($pageUrl($page + 1)) ?>" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 hover:bg-gray-50"><?= e(t('users.next')) ?> →</a><?php endif; ?>
                </span>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?= View::partial('offcanvas', ['id' => 'user-new', 'title' => t('users.invite'), 'body' => $inviteForm]) ?>
