<?php

declare(strict_types=1);

use App\Core\Config;
use App\Models\Setting;
use App\Services\Http\HttpClient;

/**
 * An in-memory Viva for tests (docs/PAYMENTS_VIVA.md §8). It answers the calls VivaClient
 * makes when viva.fake_base points at it: OAuth token, create/cancel order, transaction by id,
 * transactions by order code and the webhook key. Amounts come back in euros, like Viva.
 */
final class FakeViva
{
    public const BASE = 'https://viva.fake';

    /** @var array<string, array{amount:int, merchantTrns:string, customerTrns:string, cancelled:bool, request:array}> */
    public array $orders = [];
    /** @var array<string, array{order:string, amount:int, status:string}> */
    public array $transactions = [];
    /** @var list<string> "METHOD path" of every call */
    public array $calls = [];
    public bool $down = false;
    public int $tokensIssued = 0;
    /** Answer the next N API calls with 401 (a revoked token). */
    public int $unauthorized = 0;
    private int $nextOrder = 1234567890123400;

    /** Configure the app for Viva and route all HTTP to this fake. */
    public static function install(): self
    {
        $fake = new self();
        Config::set(array_replace_recursive(Config::all(), ['viva' => ['fake_base' => self::BASE]]));
        Setting::setMany([
            'viva.env' => 'demo', 'viva.merchant_id' => 'merchant-1', 'viva.api_key' => \App\Core\Crypto::encrypt('api-key'),
            'viva.client_id' => 'client-1', 'viva.client_secret' => \App\Core\Crypto::encrypt('client-secret'), 'viva.source_code' => '1234',
        ]);
        HttpClient::fake([$fake, 'handle']);
        return $fake;
    }

    /** The buyer pays an order on Viva's page: a finished transaction appears. */
    public function pay(string $orderCode, ?int $amountCents = null, string $status = 'F'): string
    {
        $id = sprintf('%08x-aaaa-bbbb-cccc-%012d', count($this->transactions) + 1, count($this->transactions) + 1);
        $this->transactions[$id] = ['order' => $orderCode, 'amount' => $amountCents ?? $this->orders[$orderCode]['amount'], 'status' => $status];
        return $id;
    }

    public function lastOrderCode(): string
    {
        return (string) array_key_last($this->orders);
    }

    public function handle(string $method, string $url, array $fields = [], array $headers = [], ?string $body = null): array
    {
        $parts = parse_url($url);
        $path = $parts['path'] ?? '/';
        parse_str($parts['query'] ?? '', $query);
        $this->calls[] = $method . ' ' . $path;
        if (!str_starts_with($url, self::BASE)) {
            throw new RuntimeException('Unexpected host in tests: ' . $url);
        }
        if ($this->down) {
            throw new RuntimeException('Connection timed out');
        }
        $auth = implode("\n", array_filter($headers, static fn ($h) => str_starts_with($h, 'Authorization:')));

        if ($method === 'POST' && $path === '/connect/token') {
            if ($auth !== 'Authorization: Basic ' . base64_encode('client-1:client-secret')) {
                return self::json(['error' => 'invalid_client'], 400);
            }
            $this->tokensIssued++;
            return self::json(['access_token' => 'token-' . $this->tokensIssued, 'expires_in' => 3600, 'token_type' => 'Bearer']);
        }
        if (str_starts_with($path, '/checkout/v2/')) {
            if (!str_starts_with($auth, 'Authorization: Bearer token-')) {
                return self::json(['message' => 'unauthorized'], 401);
            }
            if ($this->unauthorized > 0) {
                $this->unauthorized--;
                return self::json(['message' => 'token revoked'], 401);
            }
        }
        if ($method === 'POST' && $path === '/checkout/v2/orders') {
            $req = json_decode((string) $body, true);
            $code = (string) ++$this->nextOrder;
            $this->orders[$code] = ['amount' => (int) $req['amount'], 'merchantTrns' => (string) $req['merchantTrns'],
                'customerTrns' => (string) $req['customerTrns'], 'cancelled' => false, 'request' => $req];
            return ['status' => 200, 'headers' => [], 'body' => '{"orderCode":' . $code . '}']; // a JSON number, like Viva
        }
        if ($method === 'DELETE' && preg_match('#^/checkout/v2/orders/(\d+)$#', $path, $m)) {
            if (!isset($this->orders[$m[1]])) {
                return self::json([], 404);
            }
            foreach ($this->transactions as $t) {
                if ($t['order'] === $m[1] && $t['status'] === 'F') {
                    return self::json(['message' => 'paid'], 409);
                }
            }
            $this->orders[$m[1]]['cancelled'] = true;
            return self::json(['orderCode' => (int) $m[1]]);
        }
        if ($method === 'GET' && preg_match('#^/checkout/v2/transactions/([A-Za-z0-9-]+)$#', $path, $m)) {
            $t = $this->transactions[$m[1]] ?? null;
            if ($t === null) {
                return self::json(['message' => 'not found'], 404);
            }
            return self::json(['transactionId' => $m[1], 'orderCode' => (int) $t['order'], 'amount' => $t['amount'] / 100,
                'statusId' => $t['status'], 'merchantTrns' => $this->orders[$t['order']]['merchantTrns'] ?? '']);
        }
        if (str_starts_with($path, '/api/') && $auth !== 'Authorization: Basic ' . base64_encode('merchant-1:api-key')) {
            return self::json(['message' => 'unauthorized'], 401);
        }
        if ($method === 'GET' && $path === '/api/transactions') {
            $list = [];
            foreach ($this->transactions as $id => $t) {
                if ($t['order'] === (string) ($query['ordercode'] ?? '')) {
                    $list[] = ['TransactionId' => $id, 'OrderCode' => (int) $t['order'], 'Amount' => $t['amount'] / 100, 'StatusId' => $t['status']];
                }
            }
            return self::json(['Transactions' => $list, 'ErrorCode' => 0]);
        }
        if ($method === 'GET' && $path === '/api/messages/config/token') {
            return self::json(['Key' => 'WEBHOOK-KEY-123']);
        }
        return self::json(['message' => 'no route ' . $method . ' ' . $path], 404);
    }

    private static function json(array $data, int $status = 200): array
    {
        return ['status' => $status, 'headers' => ['content-type' => 'application/json'], 'body' => (string) json_encode($data)];
    }
}
