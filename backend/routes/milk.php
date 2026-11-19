<?php
declare(strict_types=1);

use DairyMitra\Controllers\MilkController;
use DairyMitra\Core\Router;
use DairyMitra\Middleware\AuthMiddleware;
use DairyMitra\Middleware\DemoReadOnlyMiddleware;

/**
 * Milk Records Management Routes (/api/v1/milk/*)
 */
return static function (Router $router): void {
    $router->group('/milk', static function (Router $router): void {
        $router->get('', [MilkController::class, 'index'], [AuthMiddleware::class]);
        $router->get('/summary', [MilkController::class, 'summary'], [AuthMiddleware::class]);
        $router->get('/{id}', [MilkController::class, 'show'], [AuthMiddleware::class]);

        $router->post('', [MilkController::class, 'store'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
        $router->put('/{id}', [MilkController::class, 'update'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
        $router->delete('/{id}', [MilkController::class, 'destroy'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
    });
};
