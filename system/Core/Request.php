<?php

declare(strict_types=1);

namespace App\Core;

/** The current HTTP request, read once from the PHP globals. */
final class Request
{
    private static string $basePath = '';

    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $server = [],
        public readonly array $cookies = [],
        public readonly array $files = [],
        private ?string $body = null,
    ) {
        self::$current = $this;
    }

    /** The request being handled, for helpers that build absolute URLs. */
    public static ?self $current = null;

    public static function fromGlobals(): self
    {
        $server = $_SERVER;
        $uriPath = rawurldecode((string) parse_url((string) ($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
        self::$basePath = self::detectBasePath((string) ($server['SCRIPT_NAME'] ?? ''), $uriPath);

        $path = substr($uriPath, strlen(self::$basePath)) ?: '/';
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST' && isset($_POST['_method'])) {
            $override = strtoupper((string) $_POST['_method']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }
        return new self($method, self::normalise($path), $_GET, $_POST, $server, $_COOKIE, $_FILES);
    }

    /**
     * The URL prefix of the installation: '' at the domain root, '/tickets' in a sub-folder.
     * When the root .htaccess forwards into public/, the '/public' part is hidden from URLs.
     */
    public static function detectBasePath(string $scriptName, string $uriPath): string
    {
        $base = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
        if ($base !== '' && !str_starts_with($uriPath, $base) && str_ends_with($base, '/public')) {
            $base = substr($base, 0, -strlen('/public'));
        }
        if ($base !== '' && !str_starts_with($uriPath, $base)) {
            $base = '';
        }
        return $base;
    }

    public static function normalise(string $path): string
    {
        $path = '/' . trim($path, '/');
        return preg_replace('#/+#', '/', $path) ?? '/';
    }

    public static function basePath(): string
    {
        return self::$basePath;
    }

    public static function setBasePath(string $base): void
    {
        self::$basePath = rtrim($base, '/');
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $this->query[$key] ?? $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->input($key, $default);
        return is_string($value) ? trim($value) : $default;
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function isSecure(): bool
    {
        return ($this->server['HTTPS'] ?? '') === 'on'
            || ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
            || (int) ($this->server['SERVER_PORT'] ?? 0) === 443;
    }

    /** scheme://host of this request, e.g. https://tickets.example.com */
    public function origin(): string
    {
        return ($this->isSecure() ? 'https' : 'http') . '://' . (string) ($this->server['HTTP_HOST'] ?? 'localhost');
    }

    public function cookie(string $name): ?string
    {
        $value = $this->cookies[$name] ?? null;
        return is_string($value) ? $value : null;
    }

    /** The raw request body, read at most once and capped (webhooks). */
    public function body(int $max = 65536): string
    {
        if ($this->body === null) {
            $this->body = (string) (@file_get_contents('php://input', false, null, 0, $max) ?: '');
        }
        return substr($this->body, 0, $max);
    }

    public function wantsJson(): bool
    {
        return str_contains((string) ($this->server['HTTP_ACCEPT'] ?? ''), 'application/json');
    }
}
