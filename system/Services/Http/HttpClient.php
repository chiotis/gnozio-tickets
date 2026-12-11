<?php

declare(strict_types=1);

namespace App\Services\Http;

/** Tiny cURL wrapper. Tests replace the network with HttpClient::fake(). */
final class HttpClient
{
    /** @var (callable(string $method, string $url, array $fields): array{status:int, headers:array<string,string>, body:string})|null */
    private static $fake = null;

    public static function fake(?callable $handler): void
    {
        self::$fake = $handler;
    }

    /** @return array{status:int, headers:array<string,string>, body:string} */
    public static function get(string $url): array
    {
        return self::request('GET', $url, []);
    }

    /** POST application/x-www-form-urlencoded. */
    public static function postForm(string $url, array $fields): array
    {
        return self::request('POST', $url, $fields);
    }

    /** @return array{status:int, headers:array<string,string>, body:string} */
    private static function request(string $method, string $url, array $fields): array
    {
        if (self::$fake !== null) {
            return (self::$fake)($method, $url, $fields);
        }
        $headers = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'GnozioTickets/' . APP_VERSION,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
        $body = curl_exec($ch);
        if ($body === false) {
            $error = curl_error($ch);
            throw new \RuntimeException('HTTP request failed: ' . $error);
        }
        return ['status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'headers' => $headers, 'body' => (string) $body];
    }
}
