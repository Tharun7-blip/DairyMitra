<?php
declare(strict_types=1);

/**
 * DairyMitra PHP 8.2+ REST API Front Controller
 * Entry point: http://localhost/DairyMitra/backend/public/api/v1/
 */

$backendRoot = dirname(__DIR__);

// Load Composer autoloader if present; always register PSR-4 fallback for zero-friction XAMPP setup
$composerAutoload = $backendRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

spl_autoload_register(static function (string $class) use ($backendRoot): void {
    $prefix = 'DairyMitra\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $segments = explode('\\', $relativeClass);
    if (count($segments) < 2) {
        return;
    }

    $namespaceDirMap = [
        'Core' => 'core',
        'Middleware' => 'middleware',
        'Controllers' => 'controllers',
        'Models' => 'models',
        'Services' => 'services',
    ];

    $topNamespace = array_shift($segments);
    if (!isset($namespaceDirMap[$topNamespace])) {
        return;
    }

    $file = $backendRoot
        . DIRECTORY_SEPARATOR . $namespaceDirMap[$topNamespace]
        . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $segments) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

// Load configuration and helpers
$appConfig = require $backendRoot . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
require_once $backendRoot . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'cors.php';
require_once $backendRoot . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'response_helper.php';
require_once $backendRoot . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'security_helper.php';
require_once $backendRoot . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'upload_helper.php';

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Router;

// Global error and exception handling to guarantee JSON responses
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $e) use ($appConfig): void {
    app_log('error', 'Unhandled API exception', [
        'exception' => get_class($e),
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ]);

    $message = $appConfig['debug']
        ? $e->getMessage()
        : 'An internal server error occurred. Please try again later.';

    Response::error($message, 500);
});

// Apply security headers and handle CORS preflight
dm_apply_cors_and_security_headers();

// Build router and register all v1 API routes
$router = new Router();
$registerRoutes = require $backendRoot . DIRECTORY_SEPARATOR . 'routes' . DIRECTORY_SEPARATOR . 'api.php';
if (is_callable($registerRoutes)) {
    $registerRoutes($router);
}

// Dispatch incoming request
$request = new Request();
$router->dispatch($request);
