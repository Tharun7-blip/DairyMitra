<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * Farmer Model: Manages `farmers` table & default Free subscription assignment
 */
class Farmer
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function findByUserId(int $userId): ?array
    {
        return $this->db->fetch(
            'SELECT * FROM farmers WHERE user_id = :user_id LIMIT 1',
            ['user_id' => $userId]
        );
    }

    public function findById(int $farmerId): ?array
    {
        return $this->db->fetch(
            'SELECT * FROM farmers WHERE id = :id LIMIT 1',
            ['id' => $farmerId]
        );
    }

    public function createForUser(int $userId, array $profile = []): int
    {
        $farmerCode = $this->generateUniqueCode();

        $this->db->execute(
            'INSERT INTO farmers (user_id, farmer_code, village, taluka, district, state, pincode, dairy_name, cow_count, buffalo_count, default_rate_per_litre, preferred_language)
             VALUES (:user_id, :farmer_code, :village, :taluka, :district, :state, :pincode, :dairy_name, :cow_count, :buffalo_count, :default_rate, :lang)',
            [
                'user_id' => $userId,
                'farmer_code' => $farmerCode,
                'village' => isset($profile['village']) ? sanitize_string($profile['village'], 120) : null,
                'taluka' => isset($profile['taluka']) ? sanitize_string($profile['taluka'], 120) : null,
                'district' => isset($profile['district']) ? sanitize_string($profile['district'], 120) : null,
                'state' => isset($profile['state']) ? sanitize_string($profile['state'], 100) : null,
                'pincode' => isset($profile['pincode']) ? sanitize_string($profile['pincode'], 10) : null,
                'dairy_name' => isset($profile['dairy_name']) ? sanitize_string($profile['dairy_name'], 150) : null,
                'cow_count' => max(0, (int) ($profile['cow_count'] ?? 0)),
                'buffalo_count' => max(0, (int) ($profile['buffalo_count'] ?? 0)),
                'default_rate' => max(0, (float) ($profile['default_rate_per_litre'] ?? 0)),
                'lang' => sanitize_string($profile['preferred_language'] ?? 'en', 10) ?: 'en',
            ]
        );

        $farmerId = (int) $this->db->lastInsertId();

        // Assign default Free plan automatically
        $freePlan = $this->db->fetch("SELECT id, duration_days FROM subscription_plans WHERE code = 'free' AND is_active = 1 LIMIT 1");
        if ($freePlan) {
            $this->db->execute(
                "INSERT INTO subscriptions (farmer_id, plan_id, status, start_date, expiry_date, auto_renew, activated_by)
                 VALUES (:farmer_id, :plan_id, 'active', NOW(), NULL, 0, 'system')",
                [
                    'farmer_id' => $farmerId,
                    'plan_id' => $freePlan['id'],
                ]
            );
        }

        return $farmerId;
    }

    public function updateProfile(int $farmerId, array $fields): bool
    {
        $allowed = [
            'village', 'taluka', 'district', 'state', 'pincode',
            'dairy_name', 'cow_count', 'buffalo_count', 'default_rate_per_litre', 'preferred_language',
        ];

        $sets = [];
        $params = ['id' => $farmerId];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $fields)) {
                $sets[] = "{$col} = :{$col}";
                $params[$col] = $fields[$col];
            }
        }

        if (empty($sets)) {
            return false;
        }

        $sql = 'UPDATE farmers SET ' . implode(', ', $sets) . ' WHERE id = :id';
        return $this->db->execute($sql, $params) >= 0;
    }

    private function generateUniqueCode(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $code = generate_farmer_code();
            $exists = $this->db->fetch('SELECT id FROM farmers WHERE farmer_code = :code LIMIT 1', ['code' => $code]);
            if (!$exists) {
                return $code;
            }
        }
        return 'DM-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(4)));
    }
}
