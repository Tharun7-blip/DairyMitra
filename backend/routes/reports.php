<?php
declare(strict_types=1);

use DairyMitra\Controllers\ReportController;
use DairyMitra\Core\Router;
use DairyMitra\Middleware\AuthMiddleware;

/**
 * Reports & Analytics Routes (/api/v1/reports/*)
 */
return static function (Router $router): void {
    $router->group('/reports', static function (Router $router): void {
        $router->get('/summary', [ReportController::class, 'summary']);
        $router->get('/daily', [ReportController::class, 'daily']);
        $router->get('/weekly', [ReportController::class, 'weekly']);
        $router->get('/monthly', [ReportController::class, 'monthly']);
        $router->get('/export', [ReportController::class, 'exportCsv']);
    }, [AuthMiddleware::class]);
};
