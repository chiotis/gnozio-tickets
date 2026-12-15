<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\Config;
use App\Core\Crypto;
use App\Services\Http\HttpClient;

/**
 * Viva Smart Checkout over cURL, no SDK (docs/PAYMENTS_VIVA.md §3).
 *  - OAuth2 client credentials → Bearer token, cached on disk until a minute before it expires:
 *    POST /checkout/v2/orders, DELETE /checkout/v2/orders/{code}, GET /checkout/v2/transactions/{id}
 *  - Basic (Merchant ID + API key): GET /api/messages/config/token (webhook key),
 *    GET /api/transactions?ordercode= (the paid transaction of an order)
 * The config key viva.fake_base (tests and local development) points every host at one fake server.
 */
final class VivaClient
{
    public const HOSTS = [
        'demo' => ['accounts' => 'https://demo-accounts.vivapayments.com', 'api' => 'https://demo-api.vivapayments.com', 'www' => 'https://demo.vivapayments.com'],
        'live' => ['accounts' => 'https://accounts.vivapayments.com', 'api' => 'https://api.vivapayments.com', 'www' => 'https://www.vivapayments.com'],
    ];

    /** Setting keys that must be filled in before buyers can pay. */
    public const REQUIRED = ['viva.merchant_id', 'viva.api_key', 'viva.client_id', 'viva.client_secret', 'viva.source_code'];

    /** Secret settings, stored encrypted. */
    public const SECRETS = ['viva.api_key', 'viva.client_secret'];

    public static function configured(): bool
    {
        return self::missing() === [];
    }

    /** @return list<string> the setting keys still empty */
    public static function missing(): array
    {
        return array_values(array_filter(self::REQUIRED, static fn (string $k): bool => self::setting($k) === ''));
    }

    /** A Viva setting, decrypted when it is a secret. */
    public static function setting(string $key): string
    {
        $value = (string) setting($key, '');
        return in_array($key, self::SECRETS, true) ? (string) Crypto::decrypt($value) : $value;
    }

    public static function env(): string
    {
        return setting('viva.env', 'demo') === 'live' ? 'live' : 'demo';
    }

    private static function host(string $kind): string
    {
        $fake = (string) Config::get('viva.fake_base', '');
        return $fake !== '' ? rtrim($fake, '/') : self::HOSTS[self::env()][$kind];
    }

    /** Where to send the buyer to pay. */
    public static function checkoutUrl(string $orderCode, string $locale): string
    {
        return self::host('www') . '/web/checkout?' . http_build_query(['ref' => $orderCode, 'lang' => self::lang($locale)]);
    }

    private static function lang(string $locale): string
    {
        return $locale === 'en' ? 'en-US' : 'el-GR';
    }

    // ---------------------------------------------------------------- auth

    /** Do the OAuth client credentials work? @throws VivaException */
    public static function checkOAuth(): void
    {
        self::token();
    }

    private static function tokenFile(): string
    {
        return STORAGE_PATH . '/cache/viva-token-' . self::env() . '-' . substr(sha1(self::setting('viva.client_id') . self::host('accounts')), 0, 10) . '.json';
    }

    private static function token(): string
    {
        $file = self::tokenFile();
        $cached = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (is_array($cached) && (int) ($cached['exp'] ?? 0) > time() + 60) {
            return (string) $cached['token'];
        }
        $r = self::call('POST', self::host('accounts') . '/connect/token', [
            HttpClient::basicAuth(self::setting('viva.client_id'), self::setting('viva.client_secret')),
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query(['grant_type' => 'client_credentials']), 'token');
        $json = json_decode($r['body'], true);
        if ($r['status'] !== 200 || !is_array($json) || empty($json['access_token'])) {
            throw new VivaException('token', $r['status']);
        }
        is_dir(dirname($file)) || mkdir(dirname($file), 0775, true);
        file_put_contents($file, (string) json_encode(['token' => $json['access_token'], 'exp' => time() + (int) ($json['expires_in'] ?? 3600)]), LOCK_EX);
        function_exists('chmod') && @chmod($file, 0600);
        return (string) $json['access_token'];
    }

    public static function forgetToken(): void
    {
        $file = self::tokenFile();
        if (is_file($file)) {
            unlink($file);
        }
    }

    /** @return array{status:int, json:mixed, body:string} */
    private static function bearer(string $method, string $path, ?array $json = null, string $step = 'api'): array
    {
        $headers = static fn (): array => array_merge(['Authorization: Bearer ' . self::token(), 'Accept: application/json'],
            $json !== null ? ['Content-Type: application/json'] : []);
        $body = $json !== null ? (string) json_encode($json, JSON_UNESCAPED_UNICODE) : null;
        $r = self::call($method, self::host('api') . $path, $headers(), $body, $step);
        if ($r['status'] === 401) { // token revoked early: fetch a new one, once
            self::forgetToken();
            $r = self::call($method, self::host('api') . $path, $headers(), $body, $step);
        }
        return $r + ['json' => json_decode($r['body'], true)];
    }

    /** @return array{status:int, json:mixed, body:string} */
    private static function basic(string $path, string $step): array
    {
        $r = self::call('GET', self::host('www') . $path, [
            HttpClient::basicAuth(self::setting('viva.merchant_id'), self::setting('viva.api_key')), 'Accept: application/json',
        ], null, $step);
        return $r + ['json' => json_decode($r['body'], true)];
    }

    /** @return array{status:int, body:string} */
    private static function call(string $method, string $url, array $headers, ?string $body, string $step): array
    {
        try {
            $r = HttpClient::send($method, $url, $headers, $body);
        } catch (\Throwable $e) {
            throw new VivaException($step, 0, $e->getMessage());
        }
        if ($r['status'] >= 500) {
            throw new VivaException($step, $r['status']);
        }
        return ['status' => $r['status'], 'body' => $r['body']];
    }

    // ---------------------------------------------------------------- orders

    /**
     * @param array{name:string, email:string, phone?:?string} $customer
     * @return string the 16-digit Viva order code, as a string
     * @throws VivaException
     */
    public static function createOrder(int $amountCents, string $merchantRef, string $description, array $customer, int $timeoutSeconds, string $locale): string
    {
        $r = self::bearer('POST', '/checkout/v2/orders', [
            'amount' => $amountCents,
            'customerTrns' => mb_substr($description, 0, 2048),
            'customer' => [
                'email' => $customer['email'],
                'fullName' => mb_substr($customer['name'], 0, 100),
                'phone' => (string) ($customer['phone'] ?? ''),
                'countryCode' => 'GR',
                'requestLang' => self::lang($locale),
            ],
            'paymentTimeout' => $timeoutSeconds,
            'sourceCode' => self::setting('viva.source_code'),
            'merchantTrns' => $merchantRef,
            'allowRecurring' => false,
            'preauth' => false,
        ] + ((int) setting('viva.max_installments', 0) > 0 ? ['maxInstallments' => (int) setting('viva.max_installments', 0)] : []), 'create_order');
        $code = is_array($r['json']) ? ($r['json']['orderCode'] ?? null) : null;
        if (!in_array($r['status'], [200, 201], true) || $code === null || $code === '') {
            throw new VivaException('create_order', $r['status'], $r['body']);
        }
        return self::code($code);
    }

    /** Best effort: a cancelled order can no longer be paid. False when Viva refused (e.g. already paid). */
    public static function cancelOrder(string $orderCode): bool
    {
        try {
            return in_array(self::bearer('DELETE', '/checkout/v2/orders/' . rawurlencode($orderCode), null, 'cancel_order')['status'], [200, 204], true);
        } catch (\Throwable) {
            return false;
        }
    }

    // ---------------------------------------------------------------- transactions

    /**
     * One transaction, normalised; null when Viva does not know it.
     * @return null|array{id:string, order_code:string, amount_cents:int, status:string, merchant_trns:string}
     * @throws VivaException on transport or API trouble (retry later, do not reject)
     */
    public static function transaction(string $id): ?array
    {
        $r = self::bearer('GET', '/checkout/v2/transactions/' . rawurlencode($id), null, 'transaction');
        if ($r['status'] === 404 || $r['status'] === 400) {
            return null;
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            throw new VivaException('transaction', $r['status']);
        }
        return self::normalise($r['json'], $id);
    }

    /**
     * The finished (status F) transaction of an order, or null when there is none (yet).
     * @return null|array{id:string, order_code:string, amount_cents:int, status:string, merchant_trns:string}
     * @throws VivaException
     */
    public static function paidTransactionForOrder(string $orderCode): ?array
    {
        $r = self::basic('/api/transactions?' . http_build_query(['ordercode' => $orderCode]), 'transactions_by_order');
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            throw new VivaException('transactions_by_order', $r['status']);
        }
        foreach ((array) ($r['json']['Transactions'] ?? []) as $t) {
            if (!is_array($t)) {
                continue;
            }
            $n = self::normalise($t, (string) ($t['TransactionId'] ?? ''));
            if ($n['status'] === 'F' && $n['order_code'] === $orderCode) {
                return $n;
            }
        }
        return null;
    }

    /** Order codes have 16 digits: keep them as strings (a float would lose digits). */
    private static function code(mixed $code): string
    {
        return match (true) {
            is_string($code) => $code,
            is_int($code) => (string) $code,
            is_float($code) => number_format($code, 0, '', ''),
            default => '',
        };
    }

    /** Accepts both shapes (camelCase checkout v2, PascalCase legacy). Viva reports amounts in euros. */
    public static function normalise(array $t, string $fallbackId): array
    {
        $pick = static function (string ...$keys) use ($t): mixed {
            foreach ($keys as $k) {
                if (isset($t[$k])) {
                    return $t[$k];
                }
            }
            return null;
        };
        $code = $pick('orderCode', 'OrderCode') ?? ($t['Order']['OrderCode'] ?? '');
        return [
            'id' => (string) ($pick('transactionId', 'TransactionId', 'id') ?? $fallbackId),
            'order_code' => self::code($code),
            'amount_cents' => (int) round(((float) $pick('amount', 'Amount')) * 100),
            'status' => (string) ($pick('statusId', 'StatusId') ?? ''),
            'merchant_trns' => (string) ($pick('merchantTrns', 'MerchantTrns') ?? ($t['Order']['MerchantTrns'] ?? '')),
        ];
    }

    // ---------------------------------------------------------------- webhook

    /** The key Viva wants echoed back when it verifies the webhook URL. @throws VivaException */
    public static function webhookKey(): string
    {
        $r = self::basic('/api/messages/config/token', 'webhook_key');
        if ($r['status'] !== 200 || !is_array($r['json']) || empty($r['json']['Key'])) {
            throw new VivaException('webhook_key', $r['status']);
        }
        return (string) $r['json']['Key'];
    }
}
