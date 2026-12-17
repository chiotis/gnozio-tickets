<?php
/** A free-text email from the admin; merge fields are already filled in. @var string $custom_subject @var string $custom_body @var string $link */
$subject = $custom_subject;
?>
<div style="margin:0 0 20px;"><?= nl2br(e($custom_body)) ?></div>
<p style="margin:0;font-size:13px;"><a href="<?= e($link) ?>" style="color:#111827;"><?= mail_html('email.booking.view') ?></a></p>
