<?php

declare(strict_types=1);

namespace App\Core;

/** A response returned by controllers and sent by App. */
final class Response
{
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = ['Content-Type' => 'text/html; charset=UTF-8'],
        /** @var array<string, array{value:string, expires:int}> */
        public array $cookies = [],
    ) {
    }

    /** Queue a cookie (HttpOnly, SameSite=Lax, Secure on HTTPS). An empty value deletes it. */
    public function withCookie(string $name, string $value, int $expires = 0): self
    {
        $this->cookies[$name] = ['value' => $value, 'expires' => $value === '' ? time() - 3600 : $expires];
        return $this;
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        return new self($body, $status, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    /** Redirect to a path inside the installation (or a full URL). */
    public static function redirect(string $to, int $status = 302): self
    {
        $location = preg_match('#^https?://#', $to) ? $to : url($to);
        return new self('', $status, ['Location' => $location]);
    }

    public static function text(string $body, string $contentType = 'text/plain; charset=UTF-8', int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => $contentType]);
    }

    public static function view(string $template, array $data = [], ?string $layout = 'admin', int $status = 200): self
    {
        return new self(View::render($template, $data, $layout), $status);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        foreach ($this->cookies as $name => $cookie) {
            setcookie($name, $cookie['value'], [
                'expires' => $cookie['expires'],
                'path' => Request::basePath() === '' ? '/' : Request::basePath() . '/',
                'secure' => Request::$current?->isSecure() ?? false,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        echo $this->body;
    }
}
