<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Maps METHOD + path to a handler. Paths can hold {name} parameters (one segment each).
 * Each route has an ordered list of middleware names, e.g. ['auth', 'role:admin', 'csrf'].
 */
final class Router
{
    /** @var list<array{method:string, pattern:string, regex:string, handler:mixed, middleware:list<string>}> */
    private array $routes = [];

    public function get(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, array_merge(['csrf'], $middleware));
    }

    public function add(string $method, string $path, mixed $handler, array $middleware = []): void
    {
        $regex = '#^' . preg_replace('#\{([a-z_][a-z0-9_]*)\}#i', '(?P<$1>[^/]+)', Request::normalise($path)) . '$#';
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $path,
            'regex' => $regex,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    /**
     * @return array{status:int, route?:array, params?:array<string,string>}
     *         status 200 with the route, 404 if no path matches, 405 if only the method differs.
     */
    public function match(string $method, string $path): array
    {
        $path = Request::normalise($path);
        $method = strtoupper($method);
        $pathMatched = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] === $method || ($method === 'HEAD' && $route['method'] === 'GET')) {
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                return ['status' => 200, 'route' => $route, 'params' => $params];
            }
        }
        return ['status' => $pathMatched ? 405 : 404];
    }
}
