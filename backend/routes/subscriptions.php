<?php
declare(strict_types=1);

use DairyMitra\Controllers\ManualPaymentController;
use DairyMitra\Controllers\SubscriptionController;
use DairyMitra\Core\Router;
use DairyMitra\Middleware\AuthMiddleware;
use DairyMitra\Middleware\DemoReadOnlyMiddleware;

/**
 * Subscription & Payment Routes (/api/v1/subscriptions/*)
 */
return static function (Router $router): void {
    $router->group('/subscriptions', static function (Router $router): void {
        $router->get('/plans', [SubscriptionController::class, 'plans']);
        $router->get('/status', [SubscriptionController::class, 'status'], [AuthMiddleware::class]);
        $router->get('/payments', [SubscriptionController::class, 'payments'], [AuthMiddleware::class]);

        // Configured manual UPI & Bank transfer details (Public or Farmer)
        $router->get('/payment-details', [ManualPaymentController::class, 'paymentDetails']);

        // Farmer manual payment submission (Guarded by Auth + Demo Read-Only)
        $router->post('/manual-payment', [ManualPaymentController::class, 'submit'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);

        // Farmer manual payment request history
        $router->get('/my-payment-requests', [ManualPaymentController::class, 'myRequests'], [
            AuthMiddleware::class,
        ]);

        // Razorpay / Gateway routes
        $router->post('/orders', [SubscriptionController::class, 'createOrder'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
        $router->post('/verify-payment', [SubscriptionController::class, 'verifyPayment'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
        $router->post('/webhook', [SubscriptionController::class, 'webhook']);
    });
};
