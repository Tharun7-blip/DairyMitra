<?php
declare(strict_types=1);

use DairyMitra\Core\Database;
use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Router;

/**
 * Main Versioned REST API Route Registry (/api/v1)
 */
return static function (Router $router): void {
    $appConfig = require dirname(__DIR__) . '/config/app.php';

    // Root welcome endpoint
    $router->get('/', static function () use ($appConfig): void {
        Response::success('DairyMitra API is running', [
            'name' => $appConfig['name'],
            'version' => $appConfig['version'],
            'api_base' => '/api/v1',
            'health_endpoint' => '/api/v1/health',
        ]);
    });

    $router->group('/api/v1', static function (Router $router) use ($appConfig): void {
        // System health check verifying PHP runtime and MySQL database connectivity
        $router->get('/health', static function (Request $request) use ($appConfig): void {
            $dbOk = false;
            $dbError = null;
            try {
                $dbOk = Database::getInstance()->ping();
            } catch (\Throwable $e) {
                $dbError = $appConfig['debug'] ? $e->getMessage() : 'Database unavailable';
            }

            if (!$dbOk) {
                Response::error('Service degraded: database connection failed', 503, [
                    'database' => $dbError ?? 'disconnected',
                ]);
                return;
            }

            Response::success('DairyMitra API is healthy', [
                'service' => $appConfig['name'],
                'version' => $appConfig['version'],
                'environment' => $appConfig['env'],
                'timezone' => $appConfig['timezone'],
                'server_time' => date('Y-m-d H:i:s'),
                'database' => 'connected',
            ]);
        });

        // Modular route groups
        $routeFiles = [
            __DIR__ . '/auth.php',
            __DIR__ . '/farmers.php',
            __DIR__ . '/milk.php',
            __DIR__ . '/expenses.php',
            __DIR__ . '/slips.php',
            __DIR__ . '/reports.php',
            __DIR__ . '/subscriptions.php',
            __DIR__ . '/admin.php',
        ];

        foreach ($routeFiles as $routeFile) {
            if (is_file($routeFile)) {
                $loader = require $routeFile;
                if (is_callable($loader)) {
                    $loader($router);
                }
            }
        }
    });
};
