<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Validator;
use DairyMitra\Models\User;
use DairyMitra\Services\AdminService;
use DairyMitra\Services\AuthService;

/**
 * AdminController: Administrator-only APIs (/api/v1/admin/*)
 * Strictly guarded by AuthMiddleware + AdminMiddleware.
 */
class AdminController
{
    private AuthService $authService;
    private AdminService $adminService;

    public function __construct(?AuthService $authService = null, ?AdminService $adminService = null)
    {
        $this->authService = $authService ?? new AuthService();
        $this->adminService = $adminService ?? new AdminService(null, $this->authService);
    }

    public function me(Request $request): void
    {
        Response::success('Administrator session verified.', [
            'admin' => User::sanitizeForApi($request->user() ?? []),
        ]);
    }

    public function dashboard(Request $request): void
    {
        Response::success('Admin dashboard loaded successfully.', $this->adminService->getDashboardStats());
    }

    public function listFarmers(Request $request): void
    {
        $data = $this->adminService->listFarmers([
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'verified' => $request->query('verified'),
            'limit' => $request->query('limit', 50),
            'offset' => $request->query('offset', 0),
        ]);
        Response::success('Farmers retrieved successfully.', $data);
    }

    public function showFarmer(Request $request): void
    {
        $farmerId = (int) $request->param('id', 0);
        if ($farmerId <= 0) {
            Response::error('Farmer not found.', 404);
            return;
        }
        $detail = $this->adminService->getFarmerDetail($farmerId);
        if (!$detail) {
            Response::error('Farmer not found.', 404);
            return;
        }
        Response::success('Farmer details retrieved successfully.', $detail);
    }

    public function updateFarmerStatus(Request $request): void
    {
        $farmerId = (int) $request->param('id', 0);
        if ($farmerId <= 0) {
            Response::error('Farmer not found.', 404);
            return;
        }

        $validator = Validator::make($request->body(), [
            'status' => 'required|in:active,inactive,suspended',
        ]);
        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $res = $this->adminService->updateFarmerStatus($farmerId, (string) $request->body('status'));
        if (!$res['success']) {
            Response::error($res['message'], $res['status']);
            return;
        }
        Response::success($res['message'], $res['data']);
    }

    public function subscriptions(Request $request): void
    {
        Response::success('Subscriptions and payments retrieved successfully.', $this->adminService->listSubscriptionsAndPayments());
    }

    public function assignSubscription(Request $request): void
    {
        $body = $request->body();
        $validator = Validator::make($body, [
            'farmer_id' => 'required|integer|min:1',
            'plan_code' => 'required|string|min_len:2|max_len:50',
            'admin_notes' => 'nullable|string|max_len:255',
        ]);
        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $res = $this->adminService->assignSubscriptionPlan(
            (int) $body['farmer_id'],
            (string) $body['plan_code'],
            isset($body['admin_notes']) ? (string) $body['admin_notes'] : null
        );
        if (!$res['success']) {
            Response::error($res['message'], $res['status']);
            return;
        }
        Response::success($res['message'], $res['data']);
    }

    public function reports(Request $request): void
    {
        Response::success('Admin platform reports generated successfully.', $this->adminService->getPlatformReports());
    }

    public function broadcastNotification(Request $request): void
    {
        $body = $request->body();
        $validator = Validator::make($body, [
            'title' => 'required|string|min_len:3|max_len:160',
            'message' => 'required|string|min_len:5|max_len:1000',
            'target' => 'nullable|in:all_farmers,verified_farmers,premium_farmers,single_farmer',
            'farmer_user_id' => 'nullable|integer|min:1',
        ]);
        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $target = (string) ($body['target'] ?? 'all_farmers');
        $farmerUserId = isset($body['farmer_user_id']) && $body['farmer_user_id'] !== '' ? (int) $body['farmer_user_id'] : null;

        if ($target === 'single_farmer' && $farmerUserId === null) {
            Response::validationError(['farmer_user_id' => 'Farmer user ID is required when targeting a single farmer.']);
            return;
        }

        $result = $this->adminService->broadcastNotification(
            sanitize_string($body['title'], 160),
            sanitize_string($body['message'], 1000),
            $target,
            $farmerUserId
        );

        Response::success("Announcement sent to {$result['recipients_count']} farmer account(s).", $result, 201);
    }

    public function getDemoSetting(Request $request): void
    {
        Response::success('Demo login settings retrieved successfully.', [
            'demo_login_enabled' => $this->authService->isDemoLoginEnabled(),
            'farmer_demo_enabled' => $this->authService->isDemoLoginEnabled(),
            'admin_demo_enabled' => $this->authService->isAdminDemoLoginEnabled(),
        ]);
    }

    public function updateDemoSetting(Request $request): void
    {
        $adminUserId = $request->userId();
        if ($adminUserId === null) {
            Response::error('Authentication required.', 401);
            return;
        }

        $body = $request->body();
        $hasLegacy = array_key_exists('enabled', $body);
        $hasFarmer = array_key_exists('farmer_demo_enabled', $body);
        $hasAdmin = array_key_exists('admin_demo_enabled', $body);

        if (!$hasLegacy && !$hasFarmer && !$hasAdmin) {
            Response::validationError([
                'enabled' => 'Provide enabled, farmer_demo_enabled, or admin_demo_enabled as a boolean.',
            ]);
            return;
        }

        $isBoolLike = static fn(mixed $v): bool => is_bool($v) || in_array($v, [0, 1, '0', '1', 'true', 'false'], true);
        $result = [];
        $messages = [];

        if ($hasLegacy || $hasFarmer) {
            $rawFarmer = $hasFarmer ? $body['farmer_demo_enabled'] : $body['enabled'];
            if (!$isBoolLike($rawFarmer)) {
                Response::validationError(['farmer_demo_enabled' => 'Must be a boolean value (true or false).']);
                return;
            }
            $farmerEnabled = filter_var($rawFarmer, FILTER_VALIDATE_BOOLEAN);
            $r = $this->authService->setDemoLoginEnabled($farmerEnabled, $adminUserId);
            $result = array_merge($result, $r);
            $messages[] = $farmerEnabled ? 'Farmer Demo Login enabled.' : 'Farmer Demo Login disabled (active farmer demo sessions revoked).';
        }

        if ($hasAdmin) {
            $rawAdmin = $body['admin_demo_enabled'];
            if (!$isBoolLike($rawAdmin)) {
                Response::validationError(['admin_demo_enabled' => 'Must be a boolean value (true or false).']);
                return;
            }
            $adminEnabled = filter_var($rawAdmin, FILTER_VALIDATE_BOOLEAN);
            $r = $this->authService->setAdminDemoLoginEnabled($adminEnabled, $adminUserId);
            $result = array_merge($result, $r);
            $messages[] = $adminEnabled ? 'Admin Demo Login enabled.' : 'Admin Demo Login disabled (active admin demo sessions revoked).';
        }

        Response::success(implode(' ', $messages), $result);
    }
}
