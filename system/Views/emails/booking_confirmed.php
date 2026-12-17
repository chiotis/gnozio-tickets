<?php
/** @var array $booking @var array|null $event @var string $name @var string $link @var string|null $calendar */
$subject = mail_text('email.confirmed.subject', ['ref' => $booking['ref']]);
$button = 'display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:600;';
?>
<p style="margin:0 0 16px;"><?= mail_html('email.hello', ['name' => $name]) ?></p>
<p style="margin:0 0 20px;"><?= mail_html((int) $booking['due_now_cents'] === 0 ? 'email.confirmed.body_free' : 'email.confirmed.body', ['amount' => money((int) $booking['paid_cents'], (string) $booking['currency'])]) ?></p>
<?php include SYSTEM_PATH . '/Views/emails/_booking.php'; ?>
<p style="margin:0 0 12px;"><a href="<?= e($link) ?>" style="<?= $button ?>"><?= mail_html('email.booking.view') ?></a></p>
<?php if ($calendar): ?>
    <p style="margin:0;font-size:13px;"><a href="<?= e($calendar) ?>" style="color:#111827;"><?= e(t('event.add_calendar')) ?></a></p>
<?php endif; ?>
