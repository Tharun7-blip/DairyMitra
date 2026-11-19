<?php
declare(strict_types=1);

namespace DairyMitra\Core;

/**
 * Lightweight REST API Router with Parameter Matching & Middleware Support
 */
class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, params: array<int, string>, handler: callable|array, middleware: array}> */
    private array $routes = [];
    private string $groupPrefix = '';
    private array $groupMiddleware = [];

    public function group(string $prefix, callable $callback, array $middleware = []): void
    {
        $previousPrefix = $this->groupPrefix;
        $previousMiddleware = $this->groupMiddleware;

        $this->groupPrefix = rtrim($previousPrefix, '/') . '/' . trim($prefix, '/');
        $this->groupPrefix = '/' . trim($this->groupPrefix, '/');
        if ($this->groupPrefix === '/') {
            $this->groupPrefix = '';
        }

        $this->groupMiddleware = array_merge($previousMiddleware, $middleware);

        $callback($this);

        $this->groupPrefix = $previousPrefix;
        $this->groupMiddleware = $previousMiddleware;
    }

    public function get(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->addRoute('GET', $path, $handler, $middleware);
    }

    public function post(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->addRoute('POST', $path, $handler, $middleware);
    }

    public function put(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->addRoute('PUT', $path, $handler, $middleware);
    }

    public function patch(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->addRoute('PATCH', $path, $handler, $middleware);
    }

    public function delete(string $path, callable|array $handler, array $middleware = []): void
    {
        $this->addRoute('DELETE', $path, $handler, $middleware);
    }

    private function addRoute(string $method, string $path, callable|array $handler, array $middleware): void
    {
        $fullPath = rtrim($this->groupPrefix, '/') . '/' . ltrim($path, '/');
        $fullPath = '/' . trim($fullPath, '/');
        if ($fullPath !== '/') {
            $fullPath = rtrim($fullPath, '/');
        }

        $paramNames = [];
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static function (array $matches) use (&$paramNames): string {
                $paramNames[] = $matches[1];
                return '([^\/]+)';
            },
            $fullPath
        );
        $regex = '#^' . $regex . '$#';

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $fullPath,
            'regex' => $regex,
            'params' => $paramNames,
            'handler' => $handler,
            'middleware' => array_merge($this->groupMiddleware, $middleware),
        ];
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method();
        $path = $request->path();
        $matchedPathMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            if ($route['method'] !== $method) {
                $matchedPathMethods[] = $route['method'];
                continue;
            }

            array_shift($matches);
            $params = [];
            foreach ($route['params'] as $index => $name) {
                $params[$name] = isset($matches[$index]) ? urldecode($matches[$index]) : null;
            }
            $request->setParams($params);

            // Execute middleware chain
            foreach ($route['middleware'] as $middlewareEntry) {
                $continue = $this->runMiddleware($middlewareEntry, $request);
                if ($continue === false) {
                    return;
                }
            }

            $this->invokeHandler($route['handler'], $request);
            return;
        }

        if (!empty($matchedPathMethods)) {
            $allowed = implode(', ', array_unique($matchedPathMethods));
            Response::error("Method {$method} not allowed for {$path}. Allowed: {$allowed}", 405);
            return;
        }

        Response::error("API endpoint not found: {$method} {$path}", 404);
    }

    private function runMiddleware(mixed $middlewareEntry, Request $request): bool
    {
        if (is_callable($middlewareEntry)) {
            $result = $middlewareEntry($request);
            return $result !== false;
        }

        if (is_string($middlewareEntry) && class_exists($middlewareEntry)) {
            $instance = new $middlewareEntry();
            if (method_exists($instance, 'handle')) {
                $result = $instance->handle($request);
                return $result !== false;
            }
        }

        throw new \RuntimeException('Invalid middleware definition');
    }

    private function invokeHandler(callable|array $handler, Request $request): void
    {
        if (is_array($handler) && count($handler) === 2 && is_string($handler[0])) {
            $controllerClass = $handler[0];
            $methodName = $handler[1];
            $controller = new $controllerClass();
            $controller->{$methodName}($request);
            return;
        }

        if (is_callable($handler)) {
            $handler($request);
            return;
        }

        throw new \RuntimeException('Invalid route handler');
    }

    public function listRoutes(): array
    {
        return array_map(
            static fn(array $r): array => [
                'method' => $r['method'],
                'path' => $r['pattern'],
            ],
            $this->routes
        );
    }
}
