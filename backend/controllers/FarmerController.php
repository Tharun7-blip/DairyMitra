<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Database;
use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Validator;
use DairyMitra\Models\Expense;
use DairyMitra\Models\Farmer;
use DairyMitra\Models\MilkRecord;
use DairyMitra\Models\Notification;
use DairyMitra\Models\User;
use DairyMitra\Services\AuthService;
use Throwable;

/**
 * FarmerController: Manages authenticated farmer profile retrieval and updates.
 * Strictly enforces account ownership from the authenticated bearer token.
 */
class FarmerController
{
    private Database $db;
    private User $userModel;
    private Farmer $farmerModel;
    private AuthService $authService;

    public function __construct(
        ?Database $db = null,
        ?User $userModel = null,
        ?Farmer $farmerModel = null,
        ?AuthService $authService = null
    ) {
        $this->db = $db ?? Database::getInstance();
        $this->userModel = $userModel ?? new User($this->db);
        $this->farmerModel = $farmerModel ?? new Farmer($this->db);
        $this->authService = $authService ?? new AuthService($this->db, $this->userModel, $this->farmerModel);
    }

    /**
     * GET /api/v1/farmers/profile
     */
    public function getProfile(Request $request): void
    {
        $userId = $request->userId();
        $farmerId = $request->farmerId();

        if ($userId === null || $farmerId === null) {
            Response::error('Farmer profile is only accessible to registered farmer accounts.', 403);
            return;
        }

        $profile = $this->authService->getAuthenticatedProfile($userId);
        if ($profile === null) {
            Response::error('Farmer profile not found.', 404);
            return;
        }

        Response::success('Farmer profile retrieved successfully.', $profile);
    }

    /**
     * PUT /api/v1/farmers/profile
     */
    public function updateProfile(Request $request): void
    {
        $userId = $request->userId();
        $farmerId = $request->farmerId();

        if ($userId === null || $farmerId === null) {
            Response::error('Farmer profile is only accessible to registered farmer accounts.', 403);
            return;
        }

        $body = $request->body();

        // Prevent direct email overwrite without OTP verification
        if (array_key_exists('email', $body)) {
            $existingUser = $this->userModel->findById($userId);
            $currentEmail = strtolower(trim((string) ($existingUser['email'] ?? '')));
            $submittedEmail = strtolower(trim((string) $body['email']));
            if ($submittedEmail !== '' && $submittedEmail !== $currentEmail) {
                Response::validationError([
                    'email' => 'Email address cannot be replaced directly. Use the dedicated email verification workflow to change your verified email.',
                ]);
                return;
            }
        }

        // Validate editable profile fields only (never trust role, status, mobile, user_id, farmer_id, is_demo)
        $validator = Validator::make($body, [
            'full_name' => 'nullable|string|min_len:2|max_len:120',
            'village' => 'nullable|string|max_len:120',
            'taluka' => 'nullable|string|max_len:120',
            'district' => 'nullable|string|max_len:120',
            'state' => 'nullable|string|max_len:100',
            'pincode' => 'nullable|string|max_len:10',
            'dairy_name' => 'nullable|string|max_len:150',
            'cow_count' => 'nullable|integer|min:0|max:10000',
            'buffalo_count' => 'nullable|integer|min:0|max:10000',
            'default_rate_per_litre' => 'nullable|numeric|min:0|max:500',
            'preferred_language' => 'nullable|in:en,hi,mr,gu,kn,ta,te,pa',
        ]);

        $errors = $validator->errors();
        if (isset($body['pincode']) && trim((string) $body['pincode']) !== '') {
            if (preg_match('/^\d{6}$/', trim((string) $body['pincode'])) !== 1) {
                $errors['pincode'] = 'Pincode must be a valid 6-digit Indian postal code.';
            }
        }

        if (!empty($errors)) {
            Response::validationError($errors);
            return;
        }

        $farmerFields = [];
        $stringFields = [
            'village' => 120,
            'taluka' => 120,
            'district' => 120,
            'state' => 100,
            'pincode' => 10,
            'dairy_name' => 150,
            'preferred_language' => 10,
        ];

        foreach ($stringFields as $field => $maxLen) {
            if (array_key_exists($field, $body)) {
                $val = $body[$field];
                $farmerFields[$field] = ($val === null || trim((string) $val) === '')
                    ? null
                    : sanitize_string($val, $maxLen);
            }
        }

        if (array_key_exists('cow_count', $body) && $body['cow_count'] !== null && $body['cow_count'] !== '') {
            $farmerFields['cow_count'] = (int) $body['cow_count'];
        }
        if (array_key_exists('buffalo_count', $body) && $body['buffalo_count'] !== null && $body['buffalo_count'] !== '') {
            $farmerFields['buffalo_count'] = (int) $body['buffalo_count'];
        }
        if (array_key_exists('default_rate_per_litre', $body) && $body['default_rate_per_litre'] !== null && $body['default_rate_per_litre'] !== '') {
            $farmerFields['default_rate_per_litre'] = round((float) $body['default_rate_per_litre'], 2);
        }

        $hasFullName = array_key_exists('full_name', $body) && trim((string) $body['full_name']) !== '';
        if (!$hasFullName && empty($farmerFields)) {
            Response::validationError([
                'profile' => 'Provide at least one valid profile field to update.',
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            if ($hasFullName) {
                $this->userModel->updateBasicInfo($userId, sanitize_string($body['full_name'], 120));
            }
            if (!empty($farmerFields)) {
                $this->farmerModel->updateProfile($farmerId, $farmerFields);
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            app_log('error', 'Farmer profile update failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
            Response::error('Failed to update farmer profile.', 500);
            return;
        }

        $updated = $this->authService->getAuthenticatedProfile($userId);
        Response::success('Farmer profile updated successfully.', $updated ?? []);
    }

    /**
     * GET /api/v1/farmers/dashboard
     * Returns real MySQL dairy statistics, recent records, expenses, notifications & demo flag.
     */
    public function dashboard(Request $request): void
    {
        $userId = $request->userId();
        $farmerId = $request->farmerId();
        $authUser = $request->user();

        if ($userId === null || $farmerId === null) {
            Response::error('Farmer dashboard is only accessible to registered farmer accounts.', 403);
            return;
        }

        $milkModel = new MilkRecord($this->db);
        $expenseModel = new Expense($this->db);
        $notificationModel = new Notification($this->db);

        $milkStats = $milkModel->getDashboardAggregates($farmerId);
        $expenseStats = $expenseModel->getDashboardAggregates($farmerId);
        $recentMilk = $milkModel->listByFarmer($farmerId, ['limit' => 8, 'offset' => 0]);
        $recentExpenses = $expenseModel->listByFarmer($farmerId, ['limit' => 5, 'offset' => 0]);
        $subscription = $this->authService->getActiveSubscriptionSummary($farmerId);
        $unreadNotifications = $notificationModel->unreadCount($userId);

        $isDemo = !empty($authUser['is_demo']);

        Response::success('Farmer dashboard loaded successfully.', [
            'is_demo' => $isDemo,
            'read_only' => $isDemo,
            'demo_banner' => $isDemo
                ? 'DEMO ACCOUNT (Read-Only): Explore DairyMitra with sample Indian dairy farm data. Create a free account to manage your own records.'
                : null,
            'farmer' => [
                'id' => $farmerId,
                'full_name' => $authUser['full_name'] ?? '',
                'farmer_code' => $authUser['farmer_code'] ?? '',
                'dairy_name' => $authUser['dairy_name'] ?? null,
                'village' => $authUser['village'] ?? null,
                'district' => $authUser['district'] ?? null,
                'state' => $authUser['state'] ?? null,
            ],
            'summary' => [
                'total_milk_litres' => $milkStats['total_litres'],
                'morning_milk_litres' => $milkStats['morning_litres'],
                'evening_milk_litres' => $milkStats['evening_litres'],
                'today_milk_litres' => $milkStats['today_litres'],
                'today_income_inr' => $milkStats['today_income_inr'],
                'monthly_milk_litres' => $milkStats['month_litres'],
                'monthly_morning_litres' => $milkStats['month_morning_litres'],
                'monthly_evening_litres' => $milkStats['month_evening_litres'],
                'monthly_income_inr' => $milkStats['month_income_inr'],
                'total_expenses_inr' => $expenseStats['total_expenses_inr'],
                'monthly_expenses_inr' => $expenseStats['month_expenses_inr'],
                'monthly_net_profit_inr' => round($milkStats['month_income_inr'] - $expenseStats['month_expenses_inr'], 2),
                'avg_fat' => $milkStats['avg_fat'],
                'avg_snf' => $milkStats['avg_snf'],
                'unread_notifications' => $unreadNotifications,
            ],
            'monthly_expenses_by_category' => $expenseStats['month_by_category'],
            'recent_milk_records' => $recentMilk['records'],
            'recent_expenses' => $recentExpenses['expenses'],
            'subscription' => $subscription,
        ]);
    }
}
