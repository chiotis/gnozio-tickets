<?php

declare(strict_types=1);

namespace App\Services\Mail;

use RuntimeException;

/**
 * A minimal SMTP client: plain, STARTTLS ("tls") or implicit TLS ("ssl"), AUTH LOGIN.
 * Enough for transactional mail through any provider; no attachments yet.
 */
final class SmtpTransport
{
    /** @var resource|null */
    private $socket = null;

    public function __construct(
        private string $host,
        private int $port,
        private string $encryption,   // '', 'tls' or 'ssl'
        private string $username = '',
        private string $password = '',
        private int $timeout = 15,
    ) {
    }

    /** Send a complete MIME message. Throws RuntimeException with the server's answer on failure. */
    public function send(string $from, string $to, string $mime): void
    {
        $remote = ($this->encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $socket = @stream_socket_client($remote, $errno, $errstr, $this->timeout);
        if ($socket === false) {
            throw new RuntimeException("Cannot connect to {$this->host}:{$this->port} ({$errstr})");
        }
        $this->socket = $socket;
        stream_set_timeout($socket, $this->timeout);
        try {
            $this->expect(220);
            $helo = gethostname() ?: 'localhost';
            $this->command('EHLO ' . $helo, 250);
            if ($this->encryption === 'tls') {
                $this->command('STARTTLS', 220);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('STARTTLS failed');
                }
                $this->command('EHLO ' . $helo, 250);
            }
            if ($this->username !== '') {
                $this->command('AUTH LOGIN', 334);
                $this->command(base64_encode($this->username), 334);
                $this->command(base64_encode($this->password), 235, 'AUTH (password hidden)');
            }
            $this->command('MAIL FROM:<' . $from . '>', 250);
            $this->command('RCPT TO:<' . $to . '>', [250, 251]);
            $this->command('DATA', 354);
            // Normalise line endings and dot-stuff lines that start with a dot.
            $body = preg_replace('/\r?\n/', "\r\n", $mime);
            $body = preg_replace('/^\./m', '..', (string) $body);
            $this->command($body . "\r\n.", 250, 'message body');
            $this->command('QUIT', 221);
        } finally {
            fclose($socket);
            $this->socket = null;
        }
    }

    /** @param int|list<int> $expected */
    private function command(string $line, int|array $expected, ?string $label = null): void
    {
        fwrite($this->socket, $line . "\r\n");
        $this->expect($expected, $label ?? strtok($line, ' '));
    }

    /** @param int|list<int> $expected */
    private function expect(int|array $expected, string $after = 'connect'): void
    {
        $reply = '';
        while (($line = fgets($this->socket, 515)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, (array) $expected, true)) {
            throw new RuntimeException("SMTP {$after}: " . trim($reply ?: 'no answer'));
        }
    }
}
