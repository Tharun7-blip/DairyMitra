<?php
declare(strict_types=1);

use DairyMitra\Controllers\FarmerController;
use DairyMitra\Controllers\NotificationController;
use DairyMitra\Core\Router;
use DairyMitra\Middleware\AuthMiddleware;
use DairyMitra\Middleware\DemoReadOnlyMiddleware;

/**
 * Farmer Profile, Dashboard & Notifications Routes (/api/v1/farmers/*, /api/v1/notifications/*)
 */
return static function (Router $router): void {
    $router->group('/farmers', static function (Router $router): void {
        $router->get('/dashboard', [FarmerController::class, 'dashboard'], [AuthMiddleware::class]);
        $router->get('/profile', [FarmerController::class, 'getProfile'], [AuthMiddleware::class]);
        $router->put('/profile', [FarmerController::class, 'updateProfile'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
    });

    $router->group('/notifications', static function (Router $router): void {
        $router->get('', [NotificationController::class, 'index'], [AuthMiddleware::class]);
        $router->patch('/read-all', [NotificationController::class, 'markAllRead'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
        $router->patch('/{id}/read', [NotificationController::class, 'markRead'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
    });
};
