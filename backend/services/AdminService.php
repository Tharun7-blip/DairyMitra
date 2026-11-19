<?php
declare(strict_types=1);

namespace DairyMitra\Services;

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;
use DairyMitra\Models\Notification;
use Throwable;

/**
 * AdminService: Platform-wide Analytics, Farmer Account Governance, Subscriptions & Announcements
 * All queries exclude the demo account (`is_demo = 1`) from real farmer statistics to preserve data isolation.
 */
class AdminService
{
    private Database $db;
    private AuthService $authService;
    private Notification $notificationModel;

    public function __construct(?Database $db = null, ?AuthService $authService = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->authService = $authService ?? new AuthService($this->db);
        $this->notificationModel = new Notification($this->db);
    }

    public function getDashboardStats(): array
    {
        $farmerCounts = $this->db->fetch(
            "SELECT
                COUNT(*) AS total_farmers,
                SUM(CASE WHEN email_verified = 1 THEN 1 ELSE 0 END) AS verified_farmers,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_farmers,
                SUM(CASE WHEN status = 'pending_verification' THEN 1 ELSE 0 END) AS pending_farmers,
                SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) AS suspended_farmers,
                SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) AS inactive_farmers
             FROM users
             WHERE role = 'farmer' AND is_demo = 0"
        );

        $subStats = $this->db->fetch(
            "SELECT
                COUNT(DISTINCT CASE WHEN p.is_premium = 1 AND s.status = 'active' AND (s.expiry_date IS NULL OR s.expiry_date > NOW()) THEN s.farmer_id END) AS active_premium_subscriptions,
                COUNT(DISTINCT CASE WHEN p.is_premium = 0 AND s.status = 'active' THEN s.farmer_id END) AS free_plan_farmers
             FROM subscriptions s
             INNER JOIN subscription_plans p ON p.id = s.plan_id
             INNER JOIN farmers f ON f.id = s.farmer_id
             INNER JOIN users u ON u.id = f.user_id
             WHERE u.is_demo = 0"
        );

        $revenueStats = $this->db->fetch(
            "SELECT
                COALESCE(SUM(CASE WHEN status = 'verified' THEN amount_inr ELSE 0 END), 0) AS verified_revenue_inr,
                COUNT(CASE WHEN status = 'verified' THEN 1 END) AS verified_payments_count,
                COUNT(*) AS total_payments_count
             FROM payments"
        );

        $milkStats = $this->db->fetch(
            "SELECT
                COALESCE(SUM(m.quantity_litres), 0) AS total_milk_litres,
                COALESCE(SUM(m.total_amount), 0) AS total_milk_value_inr,
                COUNT(m.id) AS total_milk_records
             FROM milk_records m
             INNER JOIN farmers f ON f.id = m.farmer_id
             INNER JOIN users u ON u.id = f.user_id
             WHERE u.is_demo = 0"
        );

        $expenseStats = $this->db->fetch(
            "SELECT COALESCE(SUM(e.amount), 0) AS total_expenses_inr
             FROM expenses e
             INNER JOIN farmers f ON f.id = e.farmer_id
             INNER JOIN users u ON u.id = f.user_id
             WHERE u.is_demo = 0"
        );

        $demoStats = $this->db->fetch(
            "SELECT
                COUNT(CASE WHEN revoked_at IS NULL AND expires_at > NOW() THEN 1 END) AS active_demo_sessions,
                COUNT(CASE WHEN demo_scope = 'farmer' AND revoked_at IS NULL AND expires_at > NOW() THEN 1 END) AS active_farmer_demo_sessions,
                COUNT(CASE WHEN demo_scope = 'admin' AND revoked_at IS NULL AND expires_at > NOW() THEN 1 END) AS active_admin_demo_sessions,
                COUNT(*) AS total_demo_sessions
             FROM auth_tokens
             WHERE is_demo = 1"
        );

        $recentFarmers = $this->db->fetchAll(
            "SELECT u.id AS user_id, f.id AS farmer_id, f.farmer_code, u.full_name, u.mobile, u.email,
                    u.email_verified, u.status, f.village, f.district, f.state, u.created_at
             FROM users u
             INNER JOIN farmers f ON f.user_id = u.id
             WHERE u.role = 'farmer' AND u.is_demo = 0
             ORDER BY u.created_at DESC, u.id DESC
             LIMIT 8"
        );

        return [
            'farmers' => [
                'total' => (int) ($farmerCounts['total_farmers'] ?? 0),
                'verified' => (int) ($farmerCounts['verified_farmers'] ?? 0),
                'active' => (int) ($farmerCounts['active_farmers'] ?? 0),
                'pending' => (int) ($farmerCounts['pending_farmers'] ?? 0),
                'suspended' => (int) ($farmerCounts['suspended_farmers'] ?? 0),
                'inactive' => (int) ($farmerCounts['inactive_farmers'] ?? 0),
            ],
            'subscriptions' => [
                'active_premium' => (int) ($subStats['active_premium_subscriptions'] ?? 0),
                'free_plan' => (int) ($subStats['free_plan_farmers'] ?? 0),
            ],
            'revenue' => [
                'verified_revenue_inr' => round((float) ($revenueStats['verified_revenue_inr'] ?? 0), 2),
                'verified_payments_count' => (int) ($revenueStats['verified_payments_count'] ?? 0),
                'total_payments_count' => (int) ($revenueStats['total_payments_count'] ?? 0),
            ],
            'dairy' => [
                'total_milk_litres' => round((float) ($milkStats['total_milk_litres'] ?? 0), 2),
                'total_milk_value_inr' => round((float) ($milkStats['total_milk_value_inr'] ?? 0), 2),
                'total_milk_records' => (int) ($milkStats['total_milk_records'] ?? 0),
                'total_expenses_inr' => round((float) ($expenseStats['total_expenses_inr'] ?? 0), 2),
            ],
            'demo' => [
                'enabled' => $this->authService->isDemoLoginEnabled(),
                'farmer_demo_enabled' => $this->authService->isDemoLoginEnabled(),
                'admin_demo_enabled' => $this->authService->isAdminDemoLoginEnabled(),
                'active_sessions' => (int) ($demoStats['active_demo_sessions'] ?? 0),
                'active_farmer_sessions' => (int) ($demoStats['active_farmer_demo_sessions'] ?? 0),
                'active_admin_sessions' => (int) ($demoStats['active_admin_demo_sessions'] ?? 0),
                'total_sessions' => (int) ($demoStats['total_demo_sessions'] ?? 0),
            ],
            'recent_farmers' => array_map(static fn(array $r): array => [
                'user_id' => (int) $r['user_id'],
                'farmer_id' => (int) $r['farmer_id'],
                'farmer_code' => $r['farmer_code'],
                'full_name' => $r['full_name'],
                'mobile' => $r['mobile'],
                'email' => $r['email'],
                'email_verified' => (int) $r['email_verified'] === 1,
                'status' => $r['status'],
                'village' => $r['village'],
                'district' => $r['district'],
                'state' => $r['state'],
                'created_at' => $r['created_at'],
            ], $recentFarmers),
        ];
    }

    public function listFarmers(array $filters = []): array
    {
        $where = ["u.role = 'farmer'", 'u.is_demo = 0'];
        $params = [];

        if (!empty($filters['status']) && in_array($filters['status'], ['pending_verification', 'active', 'inactive', 'suspended'], true)) {
            $where[] = 'u.status = :status';
            $params['status'] = $filters['status'];
        }
        if (isset($filters['verified']) && ($filters['verified'] === '0' || $filters['verified'] === '1')) {
            $where[] = 'u.email_verified = :verified';
            $params['verified'] = (int) $filters['verified'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(u.full_name LIKE :s1 OR u.mobile LIKE :s2 OR u.email LIKE :s3 OR f.farmer_code LIKE :s4 OR f.village LIKE :s5)';
            $like = '%' . $filters['search'] . '%';
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
            $params['s4'] = $like;
            $params['s5'] = $like;
        }

        $limit = max(1, min(100, (int) ($filters['limit'] ?? 50)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));
        $whereSql = implode(' AND ', $where);

        $countRow = $this->db->fetch(
            "SELECT COUNT(*) AS total
             FROM users u
             INNER JOIN farmers f ON f.user_id = u.id
             WHERE {$whereSql}",
            $params
        );

        $rows = $this->db->fetchAll(
            "SELECT
                u.id AS user_id,
                f.id AS farmer_id,
                f.farmer_code,
                u.full_name,
                u.mobile,
                u.email,
                u.email_verified,
                u.status,
                u.last_login_at,
                u.created_at,
                f.village,
                f.district,
                f.state,
                f.dairy_name,
                (SELECT COUNT(*) FROM milk_records m WHERE m.farmer_id = f.id) AS milk_entries_count,
                (SELECT COALESCE(SUM(m.quantity_litres), 0) FROM milk_records m WHERE m.farmer_id = f.id) AS total_litres,
                (SELECT sp.name FROM subscriptions sub INNER JOIN subscription_plans sp ON sp.id = sub.plan_id
                 WHERE sub.farmer_id = f.id AND sub.status = 'active'
                 ORDER BY sp.is_premium DESC, sub.id DESC LIMIT 1) AS active_plan
             FROM users u
             INNER JOIN farmers f ON f.user_id = u.id
             WHERE {$whereSql}
             ORDER BY u.created_at DESC, u.id DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        return [
            'farmers' => array_map(static fn(array $r): array => [
                'user_id' => (int) $r['user_id'],
                'farmer_id' => (int) $r['farmer_id'],
                'farmer_code' => $r['farmer_code'],
                'full_name' => $r['full_name'],
                'mobile' => $r['mobile'],
                'email' => $r['email'],
                'email_verified' => (int) $r['email_verified'] === 1,
                'status' => $r['status'],
                'village' => $r['village'],
                'district' => $r['district'],
                'state' => $r['state'],
                'dairy_name' => $r['dairy_name'],
                'milk_entries_count' => (int) $r['milk_entries_count'],
                'total_litres' => round((float) $r['total_litres'], 2),
                'active_plan' => $r['active_plan'] ?? 'Free Plan',
                'last_login_at' => $r['last_login_at'],
                'created_at' => $r['created_at'],
            ], $rows),
            'total' => (int) ($countRow['total'] ?? 0),
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    public function getFarmerDetail(int $farmerId): ?array
    {
        $row = $this->db->fetch(
            "SELECT u.id AS user_id, u.full_name, u.mobile, u.email, u.email_verified, u.email_verified_at,
                    u.status, u.last_login_at, u.created_at,
                    f.id AS farmer_id, f.farmer_code, f.village, f.taluka, f.district, f.state, f.pincode,
                    f.dairy_name, f.cow_count, f.buffalo_count, f.default_rate_per_litre
             FROM farmers f
             INNER JOIN users u ON u.id = f.user_id
             WHERE f.id = :fid AND u.role = 'farmer' AND u.is_demo = 0
             LIMIT 1",
            ['fid' => $farmerId]
        );

        if (!$row) {
            return null;
        }

        $milk = $this->db->fetch(
            'SELECT COUNT(*) AS entries, COALESCE(SUM(quantity_litres), 0) AS total_litres, COALESCE(SUM(total_amount), 0) AS total_income_inr
             FROM milk_records WHERE farmer_id = :fid',
            ['fid' => $farmerId]
        );
        $exp = $this->db->fetch(
            'SELECT COUNT(*) AS entries, COALESCE(SUM(amount), 0) AS total_expenses_inr
             FROM expenses WHERE farmer_id = :fid',
            ['fid' => $farmerId]
        );
        $subscription = $this->authService->getActiveSubscriptionSummary($farmerId);

        return [
            'farmer' => [
                'user_id' => (int) $row['user_id'],
                'farmer_id' => (int) $row['farmer_id'],
                'farmer_code' => $row['farmer_code'],
                'full_name' => $row['full_name'],
                'mobile' => $row['mobile'],
                'email' => $row['email'],
                'email_verified' => (int) $row['email_verified'] === 1,
                'email_verified_at' => $row['email_verified_at'],
                'status' => $row['status'],
                'village' => $row['village'],
                'taluka' => $row['taluka'],
                'district' => $row['district'],
                'state' => $row['state'],
                'pincode' => $row['pincode'],
                'dairy_name' => $row['dairy_name'],
                'cow_count' => (int) $row['cow_count'],
                'buffalo_count' => (int) $row['buffalo_count'],
                'default_rate_per_litre' => (float) $row['default_rate_per_litre'],
                'last_login_at' => $row['last_login_at'],
                'created_at' => $row['created_at'],
            ],
            'stats' => [
                'milk_entries' => (int) ($milk['entries'] ?? 0),
                'total_litres' => round((float) ($milk['total_litres'] ?? 0), 2),
                'total_income_inr' => round((float) ($milk['total_income_inr'] ?? 0), 2),
                'expense_entries' => (int) ($exp['entries'] ?? 0),
                'total_expenses_inr' => round((float) ($exp['total_expenses_inr'] ?? 0), 2),
            ],
            'subscription' => $subscription,
        ];
    }

    /**
     * Activates, deactivates, or suspends a real farmer account.
     * Immediately revokes all active bearer tokens on suspend/deactivate.
     */
    public function updateFarmerStatus(int $farmerId, string $newStatus): array
    {
        $row = $this->db->fetch(
            "SELECT u.id AS user_id, u.full_name, u.status, u.email_verified
             FROM farmers f
             INNER JOIN users u ON u.id = f.user_id
             WHERE f.id = :fid AND u.role = 'farmer' AND u.is_demo = 0
             LIMIT 1",
            ['fid' => $farmerId]
        );

        if (!$row) {
            return ['success' => false, 'status' => 404, 'message' => 'Farmer account not found.'];
        }

        $userId = (int) $row['user_id'];
        $revoked = 0;

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                'UPDATE users SET status = :status WHERE id = :id',
                ['status' => $newStatus, 'id' => $userId]
            );

            if ($newStatus === 'suspended' || $newStatus === 'inactive') {
                $revoked = Auth::revokeAllUserTokens($userId);
            }

            $this->notificationModel->create(
                $userId,
                'account_update',
                'Account Status Updated',
                "Your DairyMitra account status has been updated to: {$newStatus}.",
                ['status' => $newStatus]
            );

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => "Farmer account status updated to {$newStatus}.",
            'data' => [
                'farmer_id' => $farmerId,
                'user_id' => $userId,
                'status' => $newStatus,
                'revoked_sessions' => $revoked,
            ],
        ];
    }

    public function listSubscriptionsAndPayments(): array
    {
        $plans = $this->db->fetchAll('SELECT id, code, name, price_inr, duration_days, is_premium, is_active FROM subscription_plans ORDER BY price_inr ASC');

        $subs = $this->db->fetchAll(
            "SELECT s.id, s.farmer_id, s.status, s.start_date, s.expiry_date, s.activated_by, s.admin_notes, s.created_at,
                    u.full_name, u.mobile, f.farmer_code, p.code AS plan_code, p.name AS plan_name, p.is_premium
             FROM subscriptions s
             INNER JOIN farmers f ON f.id = s.farmer_id
             INNER JOIN users u ON u.id = f.user_id
             INNER JOIN subscription_plans p ON p.id = s.plan_id
             WHERE u.is_demo = 0
             ORDER BY s.created_at DESC, s.id DESC
             LIMIT 100"
        );

        $payments = $this->db->fetchAll(
            "SELECT pay.id, pay.provider, pay.provider_order_id, pay.provider_payment_id, pay.amount_inr,
                    pay.currency, pay.status, pay.verified_at, pay.created_at,
                    u.full_name, u.mobile, sp.name AS plan_name
             FROM payments pay
             INNER JOIN farmers f ON f.id = pay.farmer_id
             INNER JOIN users u ON u.id = f.user_id
             INNER JOIN subscription_plans sp ON sp.id = pay.plan_id
             ORDER BY pay.created_at DESC, pay.id DESC
             LIMIT 100"
        );

        return [
            'plans' => $plans,
            'subscriptions' => $subs,
            'payments' => $payments,
        ];
    }

    /**
     * Admin-authorized plan assignment (does NOT fabricate payment records).
     */
    public function assignSubscriptionPlan(int $farmerId, string $planCode, ?string $adminNotes): array
    {
        $farmer = $this->db->fetch(
            "SELECT f.id, u.id AS user_id FROM farmers f INNER JOIN users u ON u.id = f.user_id
             WHERE f.id = :fid AND u.role = 'farmer' AND u.is_demo = 0 LIMIT 1",
            ['fid' => $farmerId]
        );
        if (!$farmer) {
            return ['success' => false, 'status' => 404, 'message' => 'Farmer not found.'];
        }

        $plan = $this->db->fetch(
            'SELECT * FROM subscription_plans WHERE code = :code AND is_active = 1 LIMIT 1',
            ['code' => $planCode]
        );
        if (!$plan) {
            return ['success' => false, 'status' => 404, 'message' => 'Subscription plan not found.'];
        }

        $expiryDate = (int) $plan['is_premium'] === 1
            ? date('Y-m-d H:i:s', time() + ((int) $plan['duration_days'] * 86400))
            : null;

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                "UPDATE subscriptions SET status = 'cancelled' WHERE farmer_id = :fid AND status = 'active'",
                ['fid' => $farmerId]
            );
            $this->db->execute(
                "INSERT INTO subscriptions (farmer_id, plan_id, status, start_date, expiry_date, auto_renew, activated_by, admin_notes)
                 VALUES (:fid, :pid, 'active', NOW(), :exp, 0, 'admin', :notes)",
                [
                    'fid' => $farmerId,
                    'pid' => $plan['id'],
                    'exp' => $expiryDate,
                    'notes' => $adminNotes ? sanitize_string($adminNotes, 255) : 'Assigned by administrator',
                ]
            );
            $this->notificationModel->create(
                (int) $farmer['user_id'],
                'account_update',
                'Subscription Plan Updated',
                "An administrator has activated the {$plan['name']} on your DairyMitra account.",
                ['plan_code' => $plan['code']]
            );
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => "Assigned {$plan['name']} to farmer #{$farmerId}.",
            'data' => [
                'farmer_id' => $farmerId,
                'plan_code' => $plan['code'],
                'plan_name' => $plan['name'],
                'expiry_date' => $expiryDate,
            ],
        ];
    }

    public function getPlatformReports(): array
    {
        $registrationsByMonth = $this->db->fetchAll(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS registrations
             FROM users
             WHERE role = 'farmer' AND is_demo = 0
             GROUP BY DATE_FORMAT(created_at, '%Y-%m')
             ORDER BY month DESC
             LIMIT 12"
        );

        $milkByMonth = $this->db->fetchAll(
            "SELECT DATE_FORMAT(m.record_date, '%Y-%m') AS month,
                    COUNT(*) AS entries,
                    COALESCE(SUM(m.quantity_litres), 0) AS total_litres,
                    COALESCE(SUM(m.total_amount), 0) AS total_income_inr
             FROM milk_records m
             INNER JOIN farmers f ON f.id = m.farmer_id
             INNER JOIN users u ON u.id = f.user_id
             WHERE u.is_demo = 0
             GROUP BY DATE_FORMAT(m.record_date, '%Y-%m')
             ORDER BY month DESC
             LIMIT 12"
        );

        $subsByPlan = $this->db->fetchAll(
            "SELECT p.code, p.name, p.is_premium, COUNT(u.id) AS active_count
             FROM subscription_plans p
             LEFT JOIN subscriptions s ON s.plan_id = p.id AND s.status = 'active'
             LEFT JOIN farmers f ON f.id = s.farmer_id
             LEFT JOIN users u ON u.id = f.user_id AND u.is_demo = 0
             GROUP BY p.id, p.code, p.name, p.is_premium
             ORDER BY p.price_inr ASC"
        );

        $revenueByStatus = $this->db->fetchAll(
            "SELECT status, COUNT(*) AS count, COALESCE(SUM(amount_inr), 0) AS total_inr
             FROM payments
             GROUP BY status"
        );

        return [
            'registrations_by_month' => $registrationsByMonth,
            'milk_by_month' => $milkByMonth,
            'subscriptions_by_plan' => $subsByPlan,
            'revenue_by_status' => $revenueByStatus,
        ];
    }

    public function broadcastNotification(string $title, string $message, string $target = 'all_farmers', ?int $farmerUserId = null): array
    {
        $sql = "SELECT u.id FROM users u INNER JOIN farmers f ON f.user_id = u.id WHERE u.role = 'farmer' AND u.is_demo = 0";
        $params = [];

        if ($target === 'verified_farmers') {
            $sql .= " AND u.email_verified = 1 AND u.status = 'active'";
        } elseif ($target === 'premium_farmers') {
            $sql .= " AND EXISTS (
                SELECT 1 FROM subscriptions s
                INNER JOIN subscription_plans p ON p.id = s.plan_id
                WHERE s.farmer_id = f.id AND s.status = 'active' AND p.is_premium = 1
                  AND (s.expiry_date IS NULL OR s.expiry_date > NOW())
            )";
        } elseif ($target === 'single_farmer' && $farmerUserId !== null) {
            $sql .= ' AND u.id = :uid';
            $params['uid'] = $farmerUserId;
        }

        $recipients = $this->db->fetchAll($sql, $params);
        $sentCount = 0;

        $this->db->beginTransaction();
        try {
            foreach ($recipients as $r) {
                $this->notificationModel->create((int) $r['id'], 'system', $title, $message, ['broadcast_target' => $target]);
                $sentCount++;
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return [
            'recipients_count' => $sentCount,
            'target' => $target,
        ];
    }
}
