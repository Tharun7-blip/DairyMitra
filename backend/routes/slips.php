<?php
declare(strict_types=1);

use DairyMitra\Controllers\SlipController;
use DairyMitra\Core\Router;
use DairyMitra\Middleware\AuthMiddleware;
use DairyMitra\Middleware\DemoReadOnlyMiddleware;
use DairyMitra\Middleware\SubscriptionMiddleware;

/**
 * Milk Slips Routes (/api/v1/slips/*)
 * IMPORTANT: Manual slip entry is FREE; OCR slip scanning is PREMIUM-ONLY.
 */
return static function (Router $router): void {
    $router->group('/slips', static function (Router $router): void {
        $router->get('', [SlipController::class, 'index'], [AuthMiddleware::class]);
        $router->get('/{id}', [SlipController::class, 'show'], [AuthMiddleware::class]);

        // FREE manual slip entry for all registered farmers (read-only blocked for demo)
        $router->post('/manual', [SlipController::class, 'storeManual'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);

        // PREMIUM-ONLY OCR slip scanning (enforced server-side)
        $router->post('/ocr', [SlipController::class, 'scanOcr'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
            SubscriptionMiddleware::class,
        ]);

        $router->put('/{id}', [SlipController::class, 'update'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
        $router->delete('/{id}', [SlipController::class, 'destroy'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
    });
};
