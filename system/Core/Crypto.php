<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Encryption of sensitive columns (ID/passport numbers) with AES-256-GCM through openssl,
 * keyed from app.key. Uses only required extensions (sodium is not guaranteed on shared hosting).
 */
final class Crypto
{
    private const PREFIX = 'v1:';

    public static function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '') {
            return $plain;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed');
        }
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $stored): ?string
    {
        if ($stored === null || !str_starts_with($stored, self::PREFIX)) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 28) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }

    /** "AB12••••" for lists and exports. */
    public static function mask(?string $plain): string
    {
        $plain = (string) $plain;
        return $plain === '' ? '' : mb_substr($plain, 0, min(2, mb_strlen($plain))) . str_repeat('•', max(3, mb_strlen($plain) - 2));
    }

    private static function key(): string
    {
        $secret = base64_decode((string) Config::get('app.key', ''), true) ?: (string) Config::get('app.key', '');
        if ($secret === '') {
            throw new \RuntimeException('app.key is missing from storage/config.local.php');
        }
        return hash_hkdf('sha256', $secret, 32, 'gnozio-tickets field encryption v1');
    }
}
