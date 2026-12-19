<?php
/**
 * The booking summary shared by booking emails: reference, event, line items, amounts, attendees.
 * @var array $booking @var array|null $event @var array $items @var array $attendees @var array $tickets
 * @var array|null $package the booked pass (includes / excludes) @var string $dates
 */
$tickets ??= [];
$package ??= null;
$dates ??= App\Models\Booking::dates($package, $event);
$includes = array_values(array_filter(array_map(static fn ($l) => tr($l), (array) ($package['includes'] ?? [])), static fn ($l) => trim((string) $l) !== ''));
$excludes = array_values(array_filter(array_map(static fn ($l) => tr($l), (array) ($package['excludes'] ?? [])), static fn ($l) => trim((string) $l) !== ''));
$cur = (string) $booking['currency'];
$amount = static fn (int $c): string => $c < 0 ? '−' . money(-$c, $cur) : ($c === 0 ? t('book.free') : money($c, $cur));
$cell = 'padding:6px 0;border-bottom:1px solid #f3f4f6;';
$balance = (int) $booking['total_cents'] - (int) $booking['paid_cents'];
?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px;font-size:14px;">
    <tr><td style="color:#6b7280;padding:2px 0;"><?= e(t('book.reference')) ?></td><td align="right" style="font-family:monospace;font-weight:600;"><?= e($booking['ref']) ?></td></tr>
    <?php if ($event): ?>
        <tr><td style="color:#6b7280;padding:2px 0;"><?= mail_html('email.booking.event') ?></td><td align="right"><?= e(tr($event['title'])) ?></td></tr>
        <tr><td style="color:#6b7280;padding:2px 0;"><?= mail_html('email.booking.dates') ?></td><td align="right"><?= e($dates) ?></td></tr>
    <?php endif; ?>
</table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px;font-size:14px;">
    <?php foreach ($items as $item): ?>
        <tr>
            <td style="<?= $cell ?>"><?= e($item['kind'] === 'code' ? t('book.code_line', ['code' => $item['label']]) : $item['label']) ?><?= (int) $item['quantity'] > 1 ? ' × ' . (int) $item['quantity'] : '' ?></td>
            <td align="right" style="<?= $cell ?>white-space:nowrap;"><?= e($amount((int) $item['total_cents'])) ?></td>
        </tr>
    <?php endforeach; ?>
    <tr><td style="padding:8px 0 2px;font-weight:700;"><?= e(t('book.total')) ?></td><td align="right" style="padding:8px 0 2px;font-weight:700;"><?= e(money((int) $booking['total_cents'], $cur)) ?></td></tr>
    <?php if ((int) $booking['paid_cents'] > 0): ?>
        <tr><td style="padding:2px 0;"><?= e(t('bookings.paid')) ?></td><td align="right"><?= e(money((int) $booking['paid_cents'], $cur)) ?></td></tr>
    <?php endif; ?>
    <?php if ($balance > 0 && in_array($booking['status'], ['deposit_paid', 'paid', 'confirmed', 'conflict'], true)): ?>
        <tr><td style="padding:2px 0;font-weight:700;"><?= e(t('book.balance_offline')) ?></td><td align="right" style="font-weight:700;"><?= e(money($balance, $cur)) ?></td></tr>
    <?php endif; ?>
</table>
<?php if ($includes || $excludes): ?>
    <p style="margin:0 0 6px;font-weight:600;"><?= e(t('email.booking.your_pass', ['pass' => tr($package['label'] ?? '')])) ?></p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px;font-size:14px;">
        <?php foreach ($includes as $line): ?>
            <tr><td width="22" valign="top" style="padding:2px 0;color:#15803d;">✓</td><td style="padding:2px 0;"><?= e($line) ?></td></tr>
        <?php endforeach; ?>
        <?php foreach ($excludes as $line): ?>
            <tr><td width="22" valign="top" style="padding:2px 0;color:#9ca3af;">✗</td><td style="padding:2px 0;color:#6b7280;"><?= e(t('email.booking.not_included', ['item' => $line])) ?></td></tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>
<?php if ($attendees): ?>
    <p style="margin:0 0 6px;font-weight:600;"><?= e(t('book.attendees')) ?></p>
    <ul style="margin:0 0 20px;padding-left:18px;font-size:14px;">
        <?php foreach ($attendees as $a): ?>
            <li><?= e((string) $a['name']) ?><?= $a['email'] ? ' <span style="color:#6b7280;">' . e((string) $a['email']) . '</span>' : '' ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($tickets && in_array($booking['status'], ['deposit_paid', 'paid', 'confirmed'], true)): ?>
    <p style="margin:0 0 6px;font-weight:600;"><?= e(t('tickets.your_tickets')) ?></p>
    <ul style="margin:0 0 8px;padding-left:18px;font-size:14px;">
        <?php foreach ($tickets as $tk): ?>
            <li><a href="<?= e(absolute_url('/t/' . $tk['code'])) ?>" style="color:#111827;"><?= e(trim((string) $tk['holder_name']) !== '' ? $tk['holder_name'] . ' · ' . $tk['type_label'] : $tk['type_label']) ?></a> <span style="color:#6b7280;font-family:monospace;"><?= e($tk['short_code']) ?></span></li>
        <?php endforeach; ?>
    </ul>
    <p style="margin:0 0 20px;font-size:13px;color:#6b7280;"><?= e(t('tickets.email_note')) ?></p>
<?php endif; ?>
