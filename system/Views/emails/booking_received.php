<?php
/** @var array $booking @var string $name @var string $link */
$subject = mail_text('email.received.subject', ['ref' => $booking['ref']]);
$button = 'display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:600;';
?>
<p style="margin:0 0 16px;"><?= mail_html('email.hello', ['name' => $name]) ?></p>
<p style="margin:0 0 20px;"><?= mail_html('email.received.body', ['amount' => money((int) $booking['due_now_cents'], (string) $booking['currency']), 'time' => format_datetime((string) $booking['hold_expires_at'], 'H:i')]) ?></p>
<p style="margin:0 0 24px;"><a href="<?= e($link) ?>" style="<?= $button ?>"><?= mail_html('email.received.button') ?></a></p>
<?php include SYSTEM_PATH . '/Views/emails/_booking.php'; ?>
<p style="margin:0;font-size:13px;color:#6b7280;"><?= mail_html('email.received.note') ?></p>
