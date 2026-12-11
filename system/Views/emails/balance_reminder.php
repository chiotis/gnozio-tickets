<?php
/** @var array $booking @var array|null $event @var string $name @var string $link */
$subject = t('email.balance_reminder.subject', ['ref' => $booking['ref']]);
$balance = max(0, (int) $booking['total_cents'] - (int) $booking['paid_cents']);
?>
<p style="margin:0 0 16px;"><?= e(t('email.hello', ['name' => $name])) ?></p>
<p style="margin:0 0 20px;"><?= e(t('email.balance_reminder.body', ['balance' => money($balance, (string) $booking['currency'])])) ?></p>
<?php if ($event && tr($event['balance_instructions'] ?? '') !== ''): ?>
    <p style="margin:0 0 6px;font-weight:600;"><?= e(t('email.deposit.how_to_pay')) ?></p>
    <p style="margin:0 0 20px;padding:12px 14px;border-radius:6px;background:#f3f4f6;"><?= nl2br(e(tr($event['balance_instructions']))) ?></p>
<?php endif; ?>
<?php include SYSTEM_PATH . '/Views/emails/_booking.php'; ?>
<p style="margin:0;"><a href="<?= e($link) ?>" style="color:#111827;"><?= e(t('email.booking.view')) ?></a></p>
