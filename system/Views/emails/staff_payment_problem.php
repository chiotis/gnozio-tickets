<?php
/** @var array $booking @var string $problem @var string $detail @var string $name @var string $to */
$subject = mail_text('email.staff_problem.subject_' . $problem, ['ref' => $booking['ref']]);
?>
<p style="margin:0 0 16px;"><?= mail_html('email.staff_problem.body_' . $problem, ['ref' => $booking['ref'], 'name' => $name, 'email' => $to]) ?></p>
<?php if ($detail !== ''): ?>
    <p style="margin:0 0 20px;font-family:monospace;font-size:13px;"><?= e($detail) ?></p>
<?php endif; ?>
<?php include SYSTEM_PATH . '/Views/emails/_booking.php'; ?>
