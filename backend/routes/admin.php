<?php
declare(strict_types=1);

use DairyMitra\Controllers\AdminController;
use DairyMitra\Controllers\AdminDemoController;
use DairyMitra\Controllers\AuthController;
use DairyMitra\Controllers\ManualPaymentController;
use DairyMitra\Core\Router;
use DairyMitra\Middleware\AdminDemoReadOnlyMiddleware;
use DairyMitra\Middleware\AdminMiddleware;
use DairyMitra\Middleware\AuthMiddleware;

/**
 * Administrator Routes (/api/v1/admin/*) & Isolated Read-Only Admin Demo Routes (/api/v1/admin/demo/*)
 *
 * Security Boundary:
 * - Real `/api/v1/admin/*` routes require AuthMiddleware + AdminMiddleware (never accessible to demo or farmer tokens).
 * - Public `POST /api/v1/admin/demo-login` issues a read-only `demo_scope = 'admin'` token (never `role = 'admin'`).
 * - `/api/v1/admin/demo/*` serves strictly isolated fictional platform data and blocks all non-GET mutations.
 */
return static function (Router $router): void {
    // Public rate-limited Administrator login & demo endpoints
    $router->post('/admin/login', [AuthController::class, 'adminLogin']);
    $router->post('/admin/demo-login', [AdminDemoController::class, 'demoLogin']);

    // Dedicated Read-Only Admin Demo APIs (isolated fictional sample dataset only)
    $router->group('/admin/demo', static function (Router $router): void {
        $router->get('/me', [AdminDemoController::class, 'me']);
        $router->get('/dashboard', [AdminDemoController::class, 'dashboard']);
        $router->get('/farmers', [AdminDemoController::class, 'farmers']);
        $router->get('/farmers/{id}', [AdminDemoController::class, 'farmerDetail']);
        $router->get('/subscriptions', [AdminDemoController::class, 'subscriptions']);
        $router->get('/reports', [AdminDemoController::class, 'reports']);
        $router->get('/notifications', [AdminDemoController::class, 'notifications']);
        $router->get('/settings', [AdminDemoController::class, 'settings']);
        $router->get('/payment-requests', [AdminDemoController::class, 'paymentRequests']);
        $router->get('/payment-settings', [AdminDemoController::class, 'paymentSettings']);

        // Explicitly reject any attempted mutations on demo admin routes (403 via AdminDemoReadOnlyMiddleware)
        $router->put('/farmers/{id}/status', [AdminDemoController::class, 'rejectMutation']);
        $router->post('/subscriptions/assign', [AdminDemoController::class, 'rejectMutation']);
        $router->post('/notifications/broadcast', [AdminDemoController::class, 'rejectMutation']);
        $router->put('/settings/demo-login', [AdminDemoController::class, 'rejectMutation']);
        $router->post('/payment-requests/{id}/approve', [AdminDemoController::class, 'rejectMutation']);
        $router->post('/payment-requests/{id}/reject', [AdminDemoController::class, 'rejectMutation']);
        $router->post('/payment-settings', [AdminDemoController::class, 'rejectMutation']);
    }, [AdminDemoReadOnlyMiddleware::class]);

    // Real Administrator APIs (strictly guarded by AuthMiddleware + AdminMiddleware)
    $router->group('/admin', static function (Router $router): void {
        $router->get('/me', [AdminController::class, 'me']);
        $router->get('/dashboard', [AdminController::class, 'dashboard']);

        $router->get('/farmers', [AdminController::class, 'listFarmers']);
        $router->get('/farmers/{id}', [AdminController::class, 'showFarmer']);
        $router->put('/farmers/{id}/status', [AdminController::class, 'updateFarmerStatus']);

        $router->get('/subscriptions', [AdminController::class, 'subscriptions']);
        $router->post('/subscriptions/assign', [AdminController::class, 'assignSubscription']);

        $router->get('/reports', [AdminController::class, 'reports']);
        $router->post('/notifications/broadcast', [AdminController::class, 'broadcastNotification']);

        $router->get('/settings/demo-login', [AdminController::class, 'getDemoSetting']);
        $router->put('/settings/demo-login', [AdminController::class, 'updateDemoSetting']);

        // Manual UPI / Bank Transfer Payment Requests Verification & Management
        $router->get('/payment-requests', [ManualPaymentController::class, 'adminList']);
        $router->get('/payment-requests/{id}', [ManualPaymentController::class, 'adminShow']);
        $router->post('/payment-requests/{id}/approve', [ManualPaymentController::class, 'adminApprove']);
        $router->post('/payment-requests/{id}/reject', [ManualPaymentController::class, 'adminReject']);

        // Manual Payment Configuration (UPI QR, UPI ID, Bank Accounts)
        $router->get('/payment-settings', [ManualPaymentController::class, 'adminGetSettings']);
        $router->post('/payment-settings', [ManualPaymentController::class, 'adminUpdateSettings']);
    }, [AuthMiddleware::class, AdminMiddleware::class]);
};
