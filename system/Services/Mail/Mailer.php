<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Core\Database;
use App\Core\Lang;
use App\Core\Logger;
use App\Core\View;

/**
 * Renders an email template in the recipient's language, sends it through SMTP and writes
 * email_log. Templates: system/Views/emails/<name>.php, overridable per installation in
 * content/templates/emails/<name>.php. Each template sets $subject and outputs the HTML body.
 */
final class Mailer
{
    /** Templates whose `link` signs the recipient in: the stored copy never keeps it. */
    public const SECRET_LINK_TEMPLATES = ['account_verify', 'password_reset', 'user_invite'];

    /** @var list<array{to:string, subject:string, template:string, html:string, text:string, attachments:list<array>}>|null */
    private static ?array $fake = null;

    /** Capture messages instead of sending them (tests and local development). */
    public static function fake(): void
    {
        self::$fake = [];
    }

    /** @return list<array{to:string, subject:string, template:string, html:string, text:string}> */
    public static function sent(): array
    {
        return self::$fake ?? [];
    }

    public static function stopFaking(): void
    {
        self::$fake = null;
    }

    /**
     * Send a template. Returns true on success; failures are logged, never thrown.
     * @param list<array{name:string, type:string, content:string}> $attachments
     */
    public static function send(string $to, string $template, array $data = [], ?string $locale = null, ?int $bookingId = null, array $attachments = []): bool
    {
        $previous = Lang::locale();
        if ($locale !== null) {
            Lang::setLocale($locale);
        }
        try {
            [$subject, $html] = self::render($template, $data);
        } finally {
            Lang::setLocale($previous);
        }
        $text = self::toText($html);

        $error = null;
        if (self::$fake !== null) {
            self::$fake[] = compact('to', 'subject', 'template', 'html', 'text', 'attachments');
        } else {
            try {
                self::transport()->send(self::fromEmail(), $to, self::mime($to, $subject, $html, $text, $attachments));
            } catch (\Throwable $e) {
                $error = $e->getMessage();
                Logger::error('Email failed', ['template' => $template, 'error' => $error]);
            }
        }
        Database::query(
            'INSERT INTO email_log (booking_id, "to", subject, template, status, error, html, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$bookingId, $to, $subject, $template, $error === null ? 'sent' : 'failed', $error, self::storedCopy($template, $html, $data), now_utc()]
        );
        return $error === null;
    }

    /** The HTML kept in email_log for previews, without one-time sign-in links. */
    public static function storedCopy(string $template, string $html, array $data): string
    {
        $link = $data['link'] ?? null;
        if (in_array($template, self::SECRET_LINK_TEMPLATES, true) && is_string($link) && $link !== '') {
            $html = str_replace([e($link), $link], '#link-removed', $html);
        }
        return $html;
    }

    /** @return array{0:string, 1:string} subject and full HTML */
    public static function render(string $template, array $data): array
    {
        if (!preg_match('/^[a-z0-9_]+$/', $template)) {
            throw new \InvalidArgumentException('Bad template name');
        }
        $override = CONTENT_PATH . '/templates/emails/' . $template . '.php';
        $file = is_file($override) ? $override : SYSTEM_PATH . '/Views/emails/' . $template . '.php';
        $subject = '';
        $body = (static function (string $__file, array $__data) use (&$subject): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            include $__file;
            return (string) ob_get_clean();
        })($file, $data);
        $html = View::render('emails/layout', ['content' => $body, 'subject' => $subject]);
        return [$subject, $html];
    }

    public static function toText(string $html): string
    {
        $html = preg_replace('#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#si', '$2 ($1)', $html) ?? $html;
        $html = preg_replace('#<(br|/p|/h[1-6]|/li|/tr|/div)[^>]*>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags(preg_replace('#<(style|title)[^>]*>.*?</\1>#si', '', $html) ?? $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        return trim(preg_replace("/\n\s*\n\s*\n+/", "\n\n", $text) ?? $text);
    }

    /** @param list<array{name:string, type:string, content:string}> $attachments */
    public static function mime(string $to, string $subject, string $html, string $text, array $attachments = []): string
    {
        $boundary = 'gt-' . bin2hex(random_bytes(8));
        $mixed = 'gtm-' . bin2hex(random_bytes(8));
        $fromName = (string) setting('mail.from_name', setting('site.name', config('app.name')));
        $domain = substr(strrchr(self::fromEmail(), '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . mb_encode_mimeheader($fromName, 'UTF-8', 'B') . ' <' . self::fromEmail() . '>',
            'To: <' . $to . '>',
            'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'B'),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            $attachments === [] ? 'Content-Type: multipart/alternative; boundary="' . $boundary . '"' : 'Content-Type: multipart/mixed; boundary="' . $mixed . '"',
        ];
        $replyTo = (string) setting('site.contact_email', '');
        if ($replyTo !== '') {
            $headers[] = 'Reply-To: <' . $replyTo . '>';
        }
        $part = static fn (string $type, string $content): string => "--{$boundary}\r\nContent-Type: {$type}; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($content));
        $alternative = $part('text/plain', $text) . $part('text/html', $html) . "--{$boundary}--\r\n";
        if ($attachments === []) {
            return implode("\r\n", $headers) . "\r\n\r\n" . $alternative;
        }
        $body = "--{$mixed}\r\nContent-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n\r\n" . $alternative;
        foreach ($attachments as $a) {
            $name = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $a['name']) ?: 'attachment';
            $body .= "--{$mixed}\r\nContent-Type: {$a['type']}; name=\"{$name}\"\r\nContent-Disposition: attachment; filename=\"{$name}\"\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode((string) $a['content']));
        }
        return implode("\r\n", $headers) . "\r\n\r\n" . $body . "--{$mixed}--\r\n";
    }

    private static function fromEmail(): string
    {
        return (string) setting('mail.from_email', '') ?: (string) setting('site.contact_email', '') ?: 'no-reply@localhost';
    }

    private static function transport(): SmtpTransport
    {
        $host = (string) setting('mail.smtp_host', '');
        if ($host === '') {
            throw new \RuntimeException('SMTP is not configured (Settings → Email)');
        }
        return new SmtpTransport(
            $host,
            (int) (setting('mail.smtp_port', '') ?: 587),
            (string) setting('mail.smtp_encryption', 'tls'),
            (string) setting('mail.smtp_username', ''),
            (string) setting('mail.smtp_password', ''),
        );
    }
}
