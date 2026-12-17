<?php
/** @var string $name @var string $link @var string $site */
$subject = mail_text('email.invite.subject', ['site' => $site]);
$button = 'display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:600;';
?>
<p style="margin:0 0 16px;"><?= mail_html('email.hello', ['name' => $name]) ?></p>
<p style="margin:0 0 24px;"><?= mail_html('email.invite.body', ['site' => $site]) ?></p>
<p style="margin:0 0 24px;"><a href="<?= e($link) ?>" style="<?= $button ?>"><?= mail_html('email.invite.button') ?></a></p>
<p style="margin:0;font-size:13px;color:#6b7280;"><?= mail_html('email.invite.note') ?></p>
