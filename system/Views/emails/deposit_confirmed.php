<?php
/** @var array $booking @var array|null $event @var string $name @var string $link @var string|null $calendar @var array $notices */
$subject = mail_text('email.deposit.subject', ['ref' => $booking['ref']]);
$button = 'display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:600;';
$cur = (string) $booking['currency'];
$balance = (int) $booking['total_cents'] - (int) $booking['paid_cents'];
?>
<p style="margin:0 0 16px;"><?= mail_html('email.hello', ['name' => $name]) ?></p>
<p style="margin:0 0 20px;"><?= mail_html('email.deposit.body', ['amount' => money((int) $booking['paid_cents'], $cur), 'balance' => money($balance, $cur)]) ?></p>
<?php foreach ($notices as $notice): ?>
    <p style="margin:0 0 20px;padding:12px 14px;border-radius:6px;background:#fef3c7;color:#78350f;font-weight:700;"><?= nl2br(e(tr($notice))) ?></p>
<?php endforeach; ?>
<?php include SYSTEM_PATH . '/Views/emails/_booking.php'; ?>
<?php if ($event && tr($event['balance_instructions'] ?? '') !== ''): ?>
    <p style="margin:0 0 6px;font-weight:600;"><?= mail_html('email.deposit.how_to_pay') ?></p>
    <p style="margin:0 0 20px;padding:12px 14px;border-radius:6px;background:#f3f4f6;"><?= nl2br(e(tr($event['balance_instructions']))) ?></p>
<?php endif; ?>
<p style="margin:0 0 12px;"><a href="<?= e($link) ?>" style="<?= $button ?>"><?= mail_html('email.booking.view') ?></a></p>
<?php if ($calendar): ?>
    <p style="margin:0;font-size:13px;"><a href="<?= e($calendar) ?>" style="color:#111827;"><?= e(t('event.add_calendar')) ?></a></p>
<?php endif; ?>
