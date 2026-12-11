<?php
/**
 * One account: details, bookings, actions. @var array $user @var array $bookings
 * @var bool $canManage @var array $roles @var array $history
 */
use App\Core\Auth;
use App\Core\Lang;
use App\Core\View;

$input = 'block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200';
$lbl = 'mb-1 block text-sm font-medium text-gray-700';
$card = 'rounded-lg border border-gray-200 bg-white p-5 shadow-sm';
$btn = 'rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50';
$deleted = $user['deleted_at'] !== null;
$self = (int) $user['id'] === (int) Auth::user()['id'];
$signIn = array_filter([$user['password_hash'] !== null ? t('users.signin.password') : null, $user['google_sub'] !== null ? 'Google' : null]);
$paid = array_sum(array_map(static fn ($b) => (int) $b['paid_cents'], $bookings));
$dl = static function (string $label, string $value): string {
    return '<div class="py-2 sm:grid sm:grid-cols-3 sm:gap-4"><dt class="text-sm text-gray-500">' . e($label) . '</dt><dd class="mt-1 text-sm text-gray-900 sm:col-span-2 sm:mt-0 break-words">' . $value . '</dd></div>';
};
?>
<div class="max-w-5xl space-y-6">
    <a href="<?= e(url('/admin/users')) ?>" class="text-sm text-gray-600 hover:text-gray-900">← <?= e(t('users.back')) ?></a>

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-lg font-semibold text-gray-900"><?= e($user['name']) ?> <?= View::partial('role-badge', ['role' => $user['role'], 'status' => $user['status']]) ?></p>
            <p class="break-words text-sm text-gray-600"><?= e($user['email']) ?></p>
        </div>
        <?php if ($canManage): ?>
            <div class="flex flex-wrap gap-2">
                <?php if ($user['status'] === 'active'): ?>
                    <form method="post" action="<?= e(url('/admin/users/' . $user['id'] . '/password-link')) ?>">
                        <?= csrf_field() ?><button type="submit" class="<?= $btn ?>"><?= e(t($signIn ? 'users.send_reset' : 'users.resend_invite')) ?></button>
                    </form>
                <?php endif; ?>
                <form method="post" action="<?= e(url('/admin/users/' . $user['id'] . '/status')) ?>"
                      <?= $user['status'] === 'active' ? 'data-confirm="' . e(t('users.confirm_disable', ['name' => $user['name']])) . '"' : '' ?>>
                    <?= csrf_field() ?>
                    <input type="hidden" name="status" value="<?= $user['status'] === 'active' ? 'disabled' : 'active' ?>">
                    <button type="submit" class="<?= $user['status'] === 'active' ? 'rounded-md border border-red-200 bg-white px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50' : $btn ?>">
                        <?= e(t($user['status'] === 'active' ? 'users.disable' : 'users.enable')) ?></button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($deleted): ?>
        <p class="rounded-md bg-gray-100 p-4 text-sm text-gray-700"><?= e(t('users.deleted_note', ['time' => format_datetime($user['deleted_at'])])) ?></p>
    <?php elseif ($self): ?>
        <p class="rounded-md bg-gray-100 p-4 text-sm text-gray-700"><?= e(t('users.self_note')) ?></p>
    <?php elseif (!$canManage): ?>
        <p class="rounded-md bg-gray-100 p-4 text-sm text-gray-700"><?= e(t('users.superadmin_only')) ?></p>
    <?php endif; ?>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="<?= $card ?>">
            <h2 class="mb-2 text-base font-semibold text-gray-900"><?= e(t('users.details')) ?></h2>
            <dl class="divide-y divide-gray-100">
                <?= $dl(t('users.phone'), e((string) ($user['phone'] ?? '')) ?: '—') ?>
                <?= $dl(t('users.locale'), e(Lang::AVAILABLE[$user['locale']] ?? $user['locale'])) ?>
                <?= $dl(t('users.signin'), e($signIn ? implode(', ', $signIn) : t('users.signin.none'))) ?>
                <?= $dl(t('users.email_status'), e($user['email_verified_at'] ? t('users.verified', ['time' => format_datetime($user['email_verified_at'], 'd/m/Y')]) : t('users.unverified'))) ?>
                <?= $dl(t('users.created'), e(format_datetime($user['created_at']))) ?>
                <?= $dl(t('users.last_login'), e($user['last_login_at'] ? format_datetime($user['last_login_at']) : '—')) ?>
                <?php if ($user['role'] === 'buyer'): ?>
                    <?= $dl(t('users.terms'), e($user['terms_accepted_at'] ? format_datetime($user['terms_accepted_at']) : '—')) ?>
                <?php endif; ?>
            </dl>
        </section>

        <?php if ($canManage): ?>
            <section class="<?= $card ?>">
                <h2 class="mb-3 text-base font-semibold text-gray-900"><?= e(t('users.edit')) ?></h2>
                <form method="post" action="<?= e(url('/admin/users/' . $user['id'])) ?>" class="space-y-4">
                    <?= csrf_field() ?>
                    <div><label class="<?= $lbl ?>" for="u-name"><?= e(t('users.name')) ?></label><input id="u-name" name="name" value="<?= e($user['name']) ?>" required class="<?= $input ?>"></div>
                    <div><label class="<?= $lbl ?>" for="u-phone"><?= e(t('users.phone')) ?></label><input id="u-phone" name="phone" type="tel" value="<?= e((string) ($user['phone'] ?? '')) ?>" class="<?= $input ?>"></div>
                    <div class="grid grid-cols-2 gap-4">
                        <div><label class="<?= $lbl ?>" for="u-role"><?= e(t('users.role')) ?></label>
                            <select id="u-role" name="role" class="<?= $input ?>">
                                <?php foreach ($roles as $r): ?><option value="<?= e($r) ?>"<?= $r === $user['role'] ? ' selected' : '' ?>><?= e(t('users.role.' . $r)) ?></option><?php endforeach; ?>
                            </select></div>
                        <div><label class="<?= $lbl ?>" for="u-locale"><?= e(t('users.locale')) ?></label>
                            <select id="u-locale" name="locale" class="<?= $input ?>">
                                <?php foreach (Lang::AVAILABLE as $code => $name): ?><option value="<?= e($code) ?>"<?= $code === $user['locale'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                            </select></div>
                    </div>
                    <p class="text-xs text-gray-500"><?= e(t('users.roles_help')) ?></p>
                    <div class="flex justify-end"><button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700"><?= e(t('app.save')) ?></button></div>
                </form>
            </section>
        <?php endif; ?>
    </div>

    <section class="<?= $card ?>">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-base font-semibold text-gray-900"><?= e(t('users.bookings')) ?> (<?= count($bookings) ?>)</h2>
            <?php if ($bookings): ?><span class="text-sm text-gray-600"><?= e(t('users.paid_total', ['amount' => money($paid)])) ?></span><?php endif; ?>
        </div>
        <?php if (!$bookings): ?>
            <p class="text-sm text-gray-600"><?= e(t('users.no_bookings')) ?></p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="py-2 pr-4"><?= e(t('users.ref')) ?></th><th class="py-2 pr-4"><?= e(t('users.event')) ?></th><th class="py-2 pr-4"><?= e(t('users.status')) ?></th>
                            <th class="py-2 pr-4 text-right"><?= e(t('users.total')) ?></th><th class="hidden py-2 text-right sm:table-cell"><?= e(t('users.paid')) ?></th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($bookings as $b): ?>
                            <tr>
                                <td class="py-2 pr-4"><a href="<?= e(url('/admin/bookings?open=' . $b['id'])) ?>" class="font-mono font-semibold text-gray-900 hover:underline"><?= e($b['ref']) ?></a>
                                    <div class="text-xs text-gray-500"><?= e(format_datetime($b['created_at'], 'd/m/Y')) ?></div></td>
                                <td class="py-2 pr-4"><?= e((string) ($b['event_title'] ?? '—')) ?></td>
                                <td class="py-2 pr-4"><?= View::partial('status-badge', ['status' => $b['status']]) ?></td>
                                <td class="whitespace-nowrap py-2 pr-4 text-right tabular-nums"><?= e(money((int) $b['total_cents'])) ?></td>
                                <td class="hidden whitespace-nowrap py-2 text-right tabular-nums sm:table-cell"><?= e(money((int) $b['paid_cents'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($user['role'] === 'buyer' && !$deleted): ?>
        <section class="<?= $card ?> flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-gray-900"><?= e(t('users.privacy')) ?></h2>
                <p class="text-sm text-gray-600"><?= e(t('users.privacy_help')) ?></p>
            </div>
            <a href="<?= e(url('/admin/settings?tab=privacy&email=' . rawurlencode($user['email']))) ?>" class="<?= $btn ?>"><?= e(t('users.privacy_open')) ?></a>
        </section>
    <?php endif; ?>

    <?php if ($history): ?>
        <section class="<?= $card ?>">
            <h2 class="mb-2 text-base font-semibold text-gray-900"><?= e(t('users.history')) ?></h2>
            <ul class="divide-y divide-gray-100 text-sm">
                <?php foreach ($history as $h): ?>
                    <li class="flex justify-between gap-4 py-2"><span><?= e(t('users.action.' . $h['action'])) ?><?= $h['author'] ? ' · ' . e($h['author']) : '' ?></span>
                        <span class="whitespace-nowrap text-gray-500"><?= e(format_datetime($h['created_at'])) ?></span></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
