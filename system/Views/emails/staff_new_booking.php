<?php
/** @var array $booking @var array|null $event @var string $name @var string $to */
$subject = mail_text('email.staff_new.subject', ['ref' => $booking['ref'], 'event' => $event ? tr($event['title']) : '']);
?>
<p style="margin:0 0 16px;"><?= mail_html('email.staff_new.body_' . ($booking['status'] === 'deposit_paid' ? 'deposit' : 'paid'), ['ref' => $booking['ref'], 'name' => $name, 'email' => $to]) ?></p>
<?php include SYSTEM_PATH . '/Views/emails/_booking.php'; ?>
<p style="margin:0 0 8px;"><a href="<?= e(absolute_url('/admin/bookings?open=' . (int) $booking['id'])) ?>" style="color:#111827;font-weight:600;"><?= mail_html('email.staff_new.open') ?></a></p>
