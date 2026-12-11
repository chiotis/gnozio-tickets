<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Services\Http\HttpClient;

/**
 * Google Sign-In with the OpenID Connect authorization code flow, state + nonce + PKCE,
 * and ID token validation (signature against Google's JWKS, issuer, audience, expiry, nonce).
 */
final class GoogleOAuth
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    public const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';
    public const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    public function __construct(
        private string $clientId,
        private string $clientSecret,
        private string $redirectUri,
        private string $cacheDir,
    ) {
    }

    public static function fromSettings(): ?self
    {
        $id = trim((string) setting('google.client_id', ''));
        $secret = (string) setting('google.client_secret', '');
        if ($id === '' || $secret === '') {
            return null;
        }
        return new self($id, $secret, self::redirectUri(), STORAGE_PATH . '/cache');
    }

    public static function redirectUri(): string
    {
        return absolute_url('/auth/google/callback');
    }

    /**
     * Start: returns the URL to send the browser to, and the values to keep in the session.
     * @return array{url:string, state:string, nonce:string, verifier:string}
     */
    public function begin(): array
    {
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        $verifier = Jwt::b64encode(random_bytes(48));
        $url = self::AUTH_URL . '?' . http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => Jwt::b64encode(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);
        return compact('url', 'state', 'nonce', 'verifier');
    }

    /**
     * Exchange the code and validate the ID token.
     * @return array{sub:string, email:string, email_verified:bool, name:string}
     */
    public function finish(string $code, string $verifier, string $nonce): array
    {
        $res = HttpClient::postForm(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
            'grant_type' => 'authorization_code',
            'code_verifier' => $verifier,
        ]);
        $data = json_decode($res['body'], true);
        if ($res['status'] !== 200 || !is_array($data) || !is_string($data['id_token'] ?? null)) {
            throw new \RuntimeException('Token exchange failed (' . $res['status'] . ': ' . (is_array($data) ? ($data['error'] ?? '') : '') . ')');
        }
        $claims = $this->verifyIdToken($data['id_token'], $nonce);
        return [
            'sub' => (string) $claims['sub'],
            'email' => mb_strtolower((string) ($claims['email'] ?? '')),
            'email_verified' => ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? '') === 'true',
            'name' => (string) ($claims['name'] ?? ''),
        ];
    }

    public function verifyIdToken(string $idToken, string $nonce, ?int $now = null): array
    {
        $now ??= time();
        try {
            $claims = Jwt::decodeRs256($idToken, $this->keys(false));
        } catch (UnknownKeyException) {
            $claims = Jwt::decodeRs256($idToken, $this->keys(true)); // Google rotated its keys
        }
        $aud = (array) ($claims['aud'] ?? []);
        $checks = [
            'issuer' => in_array($claims['iss'] ?? '', self::ISSUERS, true),
            'audience' => in_array($this->clientId, $aud, true),
            'expiry' => (int) ($claims['exp'] ?? 0) > $now - 60,
            'issued' => (int) ($claims['iat'] ?? 0) < $now + 300,
            'nonce' => is_string($claims['nonce'] ?? null) && hash_equals($nonce, $claims['nonce']),
            'subject' => is_string($claims['sub'] ?? null) && $claims['sub'] !== '',
        ];
        foreach ($checks as $name => $ok) {
            if (!$ok) {
                throw new \RuntimeException('ID token failed the ' . $name . ' check');
            }
        }
        return $claims;
    }

    /** Google's signing keys, cached on disk for as long as Google says (max-age). */
    private function keys(bool $refresh): array
    {
        $file = $this->cacheDir . '/google-jwks.json';
        if (!$refresh && is_file($file)) {
            $cached = json_decode((string) file_get_contents($file), true);
            if (is_array($cached) && ($cached['expires'] ?? 0) > time()) {
                return $cached['keys'];
            }
        }
        $res = HttpClient::get(self::JWKS_URL);
        $jwks = json_decode($res['body'], true);
        if ($res['status'] !== 200 || !is_array($jwks['keys'] ?? null)) {
            throw new \RuntimeException('Cannot load Google signing keys');
        }
        preg_match('/max-age=(\d+)/', $res['headers']['cache-control'] ?? '', $m);
        $ttl = min(max((int) ($m[1] ?? 3600), 300), 86400);
        if (is_dir($this->cacheDir) || @mkdir($this->cacheDir, 0775, true)) {
            @file_put_contents($file, json_encode(['expires' => time() + $ttl, 'keys' => $jwks['keys']]), LOCK_EX);
        }
        return $jwks['keys'];
    }
}
