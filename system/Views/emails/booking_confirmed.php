<?php
/**
 * The one confirmation email: paid in full, nothing to pay, or a deposit. A deposit adds the
 * balance, the cancellation notice and the event's balance payment instructions.
 * @var array $booking @var array|null $event @var string $name @var string $link @var string|null $calendar @var array $notices
 */
$subject = mail_text('email.confirmed.subject', ['ref' => $booking['ref']]);
$button = 'display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:600;';
$cur = (string) $booking['currency'];
$deposit = $booking['status'] === 'deposit_paid';
$balance = max(0, (int) $booking['total_cents'] - (int) $booking['paid_cents']);
?>
<p style="margin:0 0 16px;"><?= mail_html('email.hello', ['name' => $name]) ?></p>
<p style="margin:0 0 20px;"><?= mail_html((int) $booking['due_now_cents'] === 0 ? 'email.confirmed.body_free' : 'email.confirmed.body', ['amount' => money((int) $booking['paid_cents'], $cur)]) ?></p>
<?php if ($deposit): ?>
    <p style="margin:0 0 20px;"><?= mail_html('email.confirmed.deposit', ['balance' => money($balance, $cur)]) ?></p>
    <?php foreach ($notices ?? [] as $notice): ?>
        <p style="margin:0 0 20px;padding:12px 14px;border-radius:6px;background:#fef3c7;color:#78350f;font-weight:700;"><?= nl2br(e(tr($notice))) ?></p>
    <?php endforeach; ?>
<?php endif; ?>
<?php include SYSTEM_PATH . '/Views/emails/_booking.php'; ?>
<?php if ($deposit && $event && tr($event['balance_instructions'] ?? '') !== ''): ?>
    <p style="margin:0 0 6px;font-weight:600;"><?= mail_html('email.deposit.how_to_pay') ?></p>
    <p style="margin:0 0 20px;padding:12px 14px;border-radius:6px;background:#f3f4f6;"><?= nl2br(e(tr($event['balance_instructions']))) ?></p>
<?php endif; ?>
<p style="margin:0 0 12px;"><a href="<?= e($link) ?>" style="<?= $button ?>"><?= mail_html('email.booking.view') ?></a></p>
<?php if ($calendar): ?>
    <p style="margin:0;font-size:13px;"><a href="<?= e($calendar) ?>" style="color:#111827;"><?= e(t('event.add_calendar')) ?></a></p>
<?php endif; ?>
