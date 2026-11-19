<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * Subscription Model: Plans, farmer subscription status, and verified payment history
 */
class Subscription
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function listActivePlans(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY price_inr ASC, id ASC'
        );

        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'code' => $r['code'],
            'name' => $r['name'],
            'description' => $r['description'],
            'price_inr' => (float) $r['price_inr'],
            'duration_days' => (int) $r['duration_days'],
            'is_premium' => (int) $r['is_premium'] === 1,
            'features' => !empty($r['features_json']) ? json_decode((string) $r['features_json'], true) : [],
        ], $rows);
    }

    public function getPaymentHistory(int $farmerId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT p.id, p.provider, p.provider_order_id, p.provider_payment_id, p.amount_inr, p.currency,
                    p.status, p.verified_at, p.created_at, sp.code AS plan_code, sp.name AS plan_name
             FROM payments p
             INNER JOIN subscription_plans sp ON sp.id = p.plan_id
             WHERE p.farmer_id = :farmer_id
             ORDER BY p.created_at DESC, p.id DESC',
            ['farmer_id' => $farmerId]
        );

        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'provider' => $r['provider'],
            'order_id' => $r['provider_order_id'],
            'payment_id' => $r['provider_payment_id'],
            'amount_inr' => (float) $r['amount_inr'],
            'currency' => $r['currency'],
            'status' => $r['status'],
            'plan_code' => $r['plan_code'],
            'plan_name' => $r['plan_name'],
            'verified_at' => $r['verified_at'],
            'created_at' => $r['created_at'],
        ], $rows);
    }
}
