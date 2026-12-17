<?php
/** @var array $booking @var string $name @var string $link */
$subject = mail_text('email.cancelled.subject', ['ref' => $booking['ref']]);
?>
<p style="margin:0 0 16px;"><?= mail_html('email.hello', ['name' => $name]) ?></p>
<p style="margin:0 0 20px;"><?= mail_html('email.cancelled.body', ['ref' => $booking['ref']]) ?></p>
<?php include SYSTEM_PATH . '/Views/emails/_booking.php'; ?>
<p style="margin:0;"><a href="<?= e($link) ?>" style="color:#111827;"><?= mail_html('email.booking.view') ?></a></p>
