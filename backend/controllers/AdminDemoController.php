<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Middleware\AdminDemoReadOnlyMiddleware;
use DairyMitra\Services\AdminDemoService;
use DairyMitra\Services\AuthService;

/**
 * AdminDemoController: Handles Dedicated Read-Only Admin Demo Login & Sample Data Endpoints
 * Base path: /api/v1/admin/demo-login and /api/v1/admin/demo/*
 */
class AdminDemoController
{
    private AuthService $authService;
    private AdminDemoService $demoService;

    public function __construct(?AuthService $authService = null, ?AdminDemoService $demoService = null)
    {
        $this->authService = $authService ?? new AuthService();
        $this->demoService = $demoService ?? new AdminDemoService();
    }

    /**
     * POST /api/v1/admin/demo-login
     */
    public function demoLogin(Request $request): void
    {
        $deviceName = $request->body('device_name');
        $result = $this->authService->adminDemoLogin(
            $request->clientType(),
            is_string($deviceName) && trim($deviceName) !== '' ? trim($deviceName) : null,
            $request->ip(),
            $request->userAgent()
        );

        if (!$result['success']) {
            Response::error($result['message'], (int) $result['status'], $result['errors'] ?? []);
            return;
        }
        Response::success($result['message'], $result['data'] ?? [], (int) $result['status']);
    }

    public function me(Request $request): void
    {
        $u = $request->user();
        Response::success('Admin Demo session active (read-only).', [
            'is_demo' => true,
            'demo_scope' => 'admin',
            'read_only' => true,
            'demo_admin' => [
                'full_name' => $u['full_name'] ?? 'Demo Platform Admin (Read-Only)',
                'email' => $u['email'] ?? 'demo.admin@dairymitra.local',
                'session_type' => 'admin_demo',
            ],
        ]);
    }

    public function dashboard(Request $request): void
    {
        Response::success('Demo admin dashboard loaded.', $this->demoService->getDashboard());
    }

    public function farmers(Request $request): void
    {
        $data = $this->demoService->getFarmers([
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'verified' => $request->query('verified'),
        ]);
        Response::success('Sample demo farmers loaded.', $data);
    }

    public function farmerDetail(Request $request): void
    {
        $id = (int) $request->param('id', 0);
        $detail = $this->demoService->getFarmerDetail($id);
        if (!$detail) {
            Response::error('Sample farmer not found.', 404);
            return;
        }
        Response::success('Sample farmer profile loaded.', $detail);
    }

    public function subscriptions(Request $request): void
    {
        Response::success('Sample subscriptions and payments loaded.', $this->demoService->getSubscriptionsAndPayments());
    }

    public function reports(Request $request): void
    {
        Response::success('Sample platform reports loaded.', $this->demoService->getReports());
    }

    public function notifications(Request $request): void
    {
        Response::success('Sample platform announcements loaded.', $this->demoService->getNotifications());
    }

    public function settings(Request $request): void
    {
        Response::success('Sample platform settings preview loaded.', $this->demoService->getSettingsPreview());
    }

    public function paymentRequests(Request $request): void
    {
        Response::success('Sample payment requests loaded.', $this->demoService->getPaymentRequests());
    }

    public function paymentSettings(Request $request): void
    {
        Response::success('Sample payment settings loaded.', $this->demoService->getPaymentSettings());
    }

    public function rejectMutation(Request $request): void
    {
        Response::error(AdminDemoReadOnlyMiddleware::ADMIN_DEMO_READONLY_MESSAGE, 403, [
            'admin_demo' => 'read_only',
        ]);
    }
}
