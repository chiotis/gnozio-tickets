<?php

declare(strict_types=1);

namespace App\Services\Auth;

/** Just enough JWT for Google ID tokens: RS256 signatures checked against a JWK set. */
final class Jwt
{
    /**
     * Verify the signature and return the claims. Throws on any problem.
     * @param list<array<string,mixed>> $keys JWKs (kty RSA, kid, n, e)
     */
    public static function decodeRs256(string $jwt, array $keys): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new \RuntimeException('Malformed token');
        }
        $header = json_decode(self::b64($parts[0]), true);
        $claims = json_decode(self::b64($parts[1]), true);
        if (!is_array($header) || !is_array($claims) || ($header['alg'] ?? '') !== 'RS256') {
            throw new \RuntimeException('Unsupported token');
        }
        $key = null;
        foreach ($keys as $jwk) {
            if (($jwk['kid'] ?? null) === ($header['kid'] ?? null) && ($jwk['kty'] ?? '') === 'RSA') {
                $key = $jwk;
                break;
            }
        }
        if ($key === null) {
            throw new UnknownKeyException('Unknown signing key');
        }
        $ok = openssl_verify($parts[0] . '.' . $parts[1], self::b64($parts[2]), self::pem((string) $key['n'], (string) $key['e']), OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new \RuntimeException('Bad signature');
        }
        return $claims;
    }

    public static function b64(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4), true);
    }

    public static function b64encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** Build a PEM public key from an RSA modulus and exponent (base64url). */
    public static function pem(string $n, string $e): string
    {
        $int = static function (string $bytes): string {
            if (ord($bytes[0]) > 0x7f) {
                $bytes = "\x00" . $bytes;
            }
            return "\x02" . self::length(strlen($bytes)) . $bytes;
        };
        $rsaKey = "\x30" . self::length(strlen($seq = $int(self::b64($n)) . $int(self::b64($e)))) . $seq;
        $algo = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00"; // rsaEncryption OID + NULL
        $bitString = "\x03" . self::length(strlen($rsaKey) + 1) . "\x00" . $rsaKey;
        $der = "\x30" . self::length(strlen($algo . $bitString)) . $algo . $bitString;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function length(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        $bytes = ltrim(pack('N', $len), "\x00");
        return chr(0x80 | strlen($bytes)) . $bytes;
    }
}
