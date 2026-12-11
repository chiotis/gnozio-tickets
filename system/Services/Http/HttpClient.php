<?php

declare(strict_types=1);

namespace App\Services\Http;

/** Tiny cURL wrapper. Tests replace the network with HttpClient::fake(). */
final class HttpClient
{
    /** @var (callable(string $method, string $url, array $fields, array $headers): array{status:int, headers:array<string,string>, body:string})|null */
    private static $fake = null;

    public static function fake(?callable $handler): void
    {
        self::$fake = $handler;
    }

    /**
     * @param list<string> $headers extra request headers ("Name: value")
     * @param bool $follow follow redirects (HTTPS only), e.g. for GitHub release downloads
     * @return array{status:int, headers:array<string,string>, body:string}
     */
    public static function get(string $url, array $headers = [], bool $follow = false, int $timeout = 15): array
    {
        return self::request('GET', $url, [], $headers, $follow, $timeout);
    }

    /** POST application/x-www-form-urlencoded. */
    public static function postForm(string $url, array $fields): array
    {
        return self::request('POST', $url, $fields);
    }

    /** @return array{status:int, headers:array<string,string>, body:string} */
    private static function request(string $method, string $url, array $fields, array $requestHeaders = [], bool $follow = false, int $timeout = 15): array
    {
        if (self::$fake !== null) {
            return (self::$fake)($method, $url, $fields, $requestHeaders);
        }
        $headers = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_HTTPHEADER => $requestHeaders,
            CURLOPT_USERAGENT => 'GnozioTickets/' . APP_VERSION,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($follow) {
            // Redirects may only lead to HTTPS addresses.
            defined('CURLOPT_REDIR_PROTOCOLS_STR')
                ? curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS_STR, 'https')
                : curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        }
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
