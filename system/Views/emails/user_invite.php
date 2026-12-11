<?php
/** @var string $name @var string $link @var string $site */
$subject = t('email.invite.subject', ['site' => $site]);
$button = 'display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:600;';
?>
<p style="margin:0 0 16px;"><?= e(t('email.hello', ['name' => $name])) ?></p>
<p style="margin:0 0 24px;"><?= e(t('email.invite.body', ['site' => $site])) ?></p>
<p style="margin:0 0 24px;"><a href="<?= e($link) ?>" style="<?= $button ?>"><?= e(t('email.invite.button')) ?></a></p>
<p style="margin:0;font-size:13px;color:#6b7280;"><?= e(t('email.invite.note')) ?></p>
