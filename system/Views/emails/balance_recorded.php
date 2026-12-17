<?php
/** @var array $booking @var string $name @var string $link */
$subject = mail_text('email.balance_recorded.subject', ['ref' => $booking['ref']]);
$button = 'display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:600;';
?>
<p style="margin:0 0 16px;"><?= mail_html('email.hello', ['name' => $name]) ?></p>
<p style="margin:0 0 20px;"><?= mail_html('email.balance_recorded.body', ['amount' => money((int) $booking['paid_cents'], (string) $booking['currency'])]) ?></p>
<?php include SYSTEM_PATH . '/Views/emails/_booking.php'; ?>
<p style="margin:0;"><a href="<?= e($link) ?>" style="<?= $button ?>"><?= mail_html('email.booking.view') ?></a></p>
