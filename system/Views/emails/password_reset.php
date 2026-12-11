<?php
/** @var string $name @var string $link */
$subject = t('email.reset.subject');
$button = 'display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:600;';
?>
<p style="margin:0 0 16px;"><?= e(t('email.hello', ['name' => $name])) ?></p>
<p style="margin:0 0 24px;"><?= e(t('email.reset.body')) ?></p>
<p style="margin:0 0 24px;"><a href="<?= e($link) ?>" style="<?= $button ?>"><?= e(t('email.reset.button')) ?></a></p>
<p style="margin:0;font-size:13px;color:#6b7280;"><?= e(t('email.reset.note')) ?></p>
