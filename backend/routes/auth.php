<?php
declare(strict_types=1);

use DairyMitra\Controllers\AuthController;
use DairyMitra\Core\Router;
use DairyMitra\Middleware\AuthMiddleware;
use DairyMitra\Middleware\DemoReadOnlyMiddleware;

/**
 * Authentication, Email OTP Verification, Password Recovery & Email Change Routes (/api/v1/auth/*)
 */
return static function (Router $router): void {
    $router->group('/auth', static function (Router $router): void {
        // Public auth & verification endpoints
        $router->post('/register', [AuthController::class, 'register']);
        $router->post('/verify-email', [AuthController::class, 'verifyEmail']);
        $router->post('/resend-email-otp', [AuthController::class, 'resendEmailOtp']);
        $router->post('/login', [AuthController::class, 'login']);
        $router->post('/farmer/login', [AuthController::class, 'farmerLogin']);
        $router->post('/demo-login', [AuthController::class, 'demoLogin']);

        // Public password recovery via email OTP
        $router->post('/forgot-password', [AuthController::class, 'forgotPassword']);
        $router->post('/verify-reset-otp', [AuthController::class, 'verifyResetOtp']);
        $router->post('/reset-password', [AuthController::class, 'resetPassword']);

        // Authenticated session & secure email change endpoints
        $router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);
        $router->get('/me', [AuthController::class, 'me'], [AuthMiddleware::class]);
        $router->post('/change-email', [AuthController::class, 'changeEmail'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
        $router->post('/verify-new-email', [AuthController::class, 'verifyNewEmail'], [
            AuthMiddleware::class,
            DemoReadOnlyMiddleware::class,
        ]);
    });
};
