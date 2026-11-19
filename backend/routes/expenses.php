<?php
declare(strict_types=1);

use DairyMitra\Controllers\ExpenseController;
use DairyMitra\Core\Router;
use DairyMitra\Middleware\AuthMiddleware;
use DairyMitra\Middleware\DemoReadOnlyMiddleware;

/**
 * Expense Management Routes (/api/v1/expenses/*)
 */
return static function (Router $router): void {
    $router->group('/expenses', static function (Router $router): void {
        $router->get('/categories', [ExpenseController::class, 'categories'], [AuthMiddleware::class]);
        $router->get('', [ExpenseController::class, 'index'], [AuthMiddleware::class]);
        $router->get('/{id}', [ExpenseController::class, 'show'], [AuthMiddleware::class]);

        $router->post('', [ExpenseController::class, 'store'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
        $router->put('/{id}', [ExpenseController::class, 'update'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
        $router->delete('/{id}', [ExpenseController::class, 'destroy'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
    });
};
