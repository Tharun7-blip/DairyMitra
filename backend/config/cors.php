<?php
declare(strict_types=1);

/**
 * DairyMitra CORS & Security Headers Handler
 */

require_once __DIR__ . '/app.php';

if (!function_exists('dm_apply_cors_and_security_headers')) {
    function dm_apply_cors_and_security_headers(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        // Security headers
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-XSS-Protection: 0');
        header('X-Permitted-Cross-Domain-Policies: none');
        header('Permissions-Policy: geolocation=(), microphone=()');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        $rawOrigins = (string) dm_env(
            'CORS_ALLOWED_ORIGINS',
            'http://localhost,http://127.0.0.1,http://localhost:8081,http://localhost:19006'
        );
        $allowedOrigins = array_values(array_filter(array_map(
            static fn(string $o): string => rtrim(trim($o), '/'),
            explode(',', $rawOrigins)
        )));

        $origin = isset($_SERVER['HTTP_ORIGIN']) ? rtrim(trim((string) $_SERVER['HTTP_ORIGIN']), '/') : '';

        if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
            header("Access-Control-Allow-Origin: {$origin}");
            header('Vary: Origin');
            header('Access-Control-Allow-Credentials: true');
        }

        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-CSRF-Token, X-Client-Type, X-Device-Id');
        header('Access-Control-Max-Age: 86400');

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }
}
