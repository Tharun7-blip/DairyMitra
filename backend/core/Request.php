<?php
declare(strict_types=1);

namespace DairyMitra\Core;

/**
 * HTTP Request Abstraction for Apache/XAMPP & CLI Testing
 */
class Request
{
    private string $method;
    private string $path;
    private array $query;
    private array $body;
    private array $files;
    private array $headers;
    private array $params = [];
    private ?string $rawBody;
    private ?array $user = null;
    private ?string $token = null;

    public function __construct(
        ?string $method = null,
        ?string $path = null,
        ?array $query = null,
        ?array $body = null,
        ?array $headers = null,
        ?array $files = null,
        ?string $rawBody = null
    ) {
        $this->method = strtoupper($method ?? (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $this->headers = $this->normalizeHeaders($headers ?? $this->extractServerHeaders());
        $this->query = $query ?? $_GET;
        $this->files = $files ?? $_FILES;
        $this->rawBody = $rawBody ?? (PHP_SAPI !== 'cli' ? (file_get_contents('php://input') ?: '') : '');
        $this->body = $body ?? $this->parseBody();
        $this->path = $path !== null ? $this->normalizePath($path) : $this->resolveRequestPath();
    }

    private function extractServerHeaders(): array
    {
        $headers = [];
        if (function_exists('getallheaders')) {
            $all = getallheaders();
            if (is_array($all)) {
                $headers = $all;
            }
        }

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                if (!isset($headers[$name])) {
                    $headers[$name] = (string) $value;
                }
            }
        }

        // Apache mod_rewrite fallback for Authorization header
        if (empty($headers['Authorization'])) {
            if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
                $headers['Authorization'] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
            } elseif (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
                $headers['Authorization'] = (string) $_SERVER['HTTP_AUTHORIZATION'];
            }
        }

        if (!empty($_SERVER['CONTENT_TYPE']) && empty($headers['Content-Type'])) {
            $headers['Content-Type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        return $headers;
    }

    private function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $k => $v) {
            $normalized[strtolower((string) $k)] = is_string($v) ? trim($v) : $v;
        }
        return $normalized;
    }

    private function parseBody(): array
    {
        $contentType = (string) ($this->headers['content-type'] ?? '');
        if (str_contains(strtolower($contentType), 'application/json') && $this->rawBody !== '') {
            $decoded = json_decode($this->rawBody, true);
            if (is_array($decoded)) {
                return $decoded;
            }
            return [];
        }

        if (!empty($_POST)) {
            return $_POST;
        }

        if ($this->rawBody !== '' && in_array($this->method, ['PUT', 'PATCH', 'DELETE'], true)) {
            $decoded = json_decode($this->rawBody, true);
            if (is_array($decoded)) {
                return $decoded;
            }
            $parsed = [];
            parse_str($this->rawBody, $parsed);
            return is_array($parsed) ? $parsed : [];
        }

        return [];
    }

    private function resolveRequestPath(): string
    {
        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $uriPath = (string) (parse_url($requestUri, PHP_URL_PATH) ?? '/');

        // Strip base directory (e.g., /DairyMitra/backend/public) when hosted under XAMPP
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $baseDir = rtrim(dirname($scriptName), '/');

        if ($baseDir !== '' && $baseDir !== '.' && str_starts_with($uriPath, $baseDir)) {
            $uriPath = substr($uriPath, strlen($baseDir));
        }

        // Also strip /index.php if accessed directly
        if (str_starts_with($uriPath, '/index.php')) {
            $uriPath = substr($uriPath, strlen('/index.php'));
        }

        return $this->normalizePath($uriPath);
    }

    private function normalizePath(string $path): string
    {
        $clean = '/' . trim($path, '/');
        return $clean === '/' ? '/' : rtrim($clean, '/');
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->query;
        }
        return $this->query[$key] ?? $default;
    }

    public function body(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->body;
        }
        return $this->body[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->body)) {
            return $this->body[$key];
        }
        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }
        return $default;
    }

    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    public function rawBody(): string
    {
        return $this->rawBody ?? '';
    }

    public function file(string $key): ?array
    {
        return isset($this->files[$key]) && is_array($this->files[$key]) ? $this->files[$key] : null;
    }

    public function header(string $key, mixed $default = null): mixed
    {
        return $this->headers[strtolower($key)] ?? $default;
    }

    public function bearerToken(): ?string
    {
        $auth = (string) ($this->header('authorization') ?? '');
        if (preg_match('/^Bearer\s+([A-Za-z0-9\-_.~+\/]+=*)$/i', $auth, $matches) === 1) {
            return $matches[1];
        }
        return null;
    }

    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public function userAgent(): string
    {
        return substr((string) ($this->header('user-agent') ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown')), 0, 255);
    }

    public function clientType(): string
    {
        $type = strtolower((string) ($this->header('x-client-type') ?? 'web'));
        return in_array($type, ['web', 'mobile', 'api'], true) ? $type : 'web';
    }

    public function setParams(array $params): void
    {
        $this->params = $params;
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    public function setUser(array $user, ?string $token = null): void
    {
        $this->user = $user;
        $this->token = $token;
    }

    public function user(): ?array
    {
        return $this->user;
    }

    public function userId(): ?int
    {
        return isset($this->user['id']) ? (int) $this->user['id'] : null;
    }

    public function farmerId(): ?int
    {
        return isset($this->user['farmer_id']) && $this->user['farmer_id'] !== null
            ? (int) $this->user['farmer_id']
            : null;
    }

    public function authToken(): ?string
    {
        return $this->token;
    }
}
