<?php /** @var string $content @var string $subject */ ?>
<!DOCTYPE html>
<html lang="<?= e(App\Core\Lang::locale()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($subject) ?></title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#111827;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px;padding:32px 28px;font-size:15px;line-height:1.6;">
            <tr><td>
                <p style="margin:0 0 24px;font-size:13px;font-weight:600;color:#6b7280;"><?= e((string) setting('site.name', config('app.name'))) ?></p>
                <?= $content ?>
            </td></tr>
        </table>
        <p style="margin:16px 0 0;font-size:12px;color:#9ca3af;"><?= e(t('app.powered_by')) ?></p>
    </td></tr>
</table>
</body>
</html>
