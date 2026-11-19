<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * User Model: Manages `users` table via PDO prepared statements
 */
class User
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function findById(int $id): ?array
    {
        return $this->db->fetch(
            'SELECT u.*, f.id AS farmer_id, f.farmer_code, f.village, f.taluka, f.district, f.state,
                    f.pincode, f.dairy_name, f.cow_count, f.buffalo_count, f.default_rate_per_litre, f.preferred_language
             FROM users u
             LEFT JOIN farmers f ON f.user_id = u.id
             WHERE u.id = :id
             LIMIT 1',
            ['id' => $id]
        );
    }

    public function findByMobile(string $mobile, ?string $role = null): ?array
    {
        $sql = 'SELECT u.*, f.id AS farmer_id, f.farmer_code
             FROM users u
             LEFT JOIN farmers f ON f.user_id = u.id
             WHERE u.mobile = :mobile';
        $params = ['mobile' => $mobile];
        if ($role !== null) {
            $sql .= ' AND u.role = :role';
            $params['role'] = $role;
        }
        $sql .= ' LIMIT 1';
        return $this->db->fetch($sql, $params);
    }

    public function findByEmail(string $email, ?string $role = null): ?array
    {
        $sql = 'SELECT u.*, f.id AS farmer_id, f.farmer_code
             FROM users u
             LEFT JOIN farmers f ON f.user_id = u.id
             WHERE LOWER(u.email) = LOWER(:email)';
        $params = ['email' => strtolower(trim($email))];
        if ($role !== null) {
            $sql .= ' AND u.role = :role';
            $params['role'] = $role;
        }
        $sql .= ' LIMIT 1';
        return $this->db->fetch($sql, $params);
    }

    /**
     * Finds a user by mobile number or email address, strictly scoped by role if specified.
     */
    public function findByIdentifier(string $identifier, ?string $role = null): ?array
    {
        $clean = trim($identifier);
        if (str_contains($clean, '@')) {
            return $this->findByEmail($clean, $role);
        }
        $normalizedMobile = normalize_indian_mobile($clean);
        if ($normalizedMobile !== null) {
            return $this->findByMobile($normalizedMobile, $role);
        }

        $sql = 'SELECT u.*, f.id AS farmer_id, f.farmer_code
             FROM users u
             LEFT JOIN farmers f ON f.user_id = u.id
             WHERE (u.mobile = :ident_m OR LOWER(u.email) = LOWER(:ident_e))';
        $params = ['ident_m' => $clean, 'ident_e' => $clean];
        if ($role !== null) {
            $sql .= ' AND u.role = :role';
            $params['role'] = $role;
        }
        $sql .= ' LIMIT 1';
        return $this->db->fetch($sql, $params);
    }

    public function emailExistsExcludingUser(string $email, ?int $excludeUserId = null, ?string $role = null): bool
    {
        $normalized = strtolower(trim($email));
        $sql = 'SELECT id FROM users WHERE LOWER(email) = :email';
        $params = ['email' => $normalized];
        if ($excludeUserId !== null) {
            $sql .= ' AND id != :exclude_id';
            $params['exclude_id'] = $excludeUserId;
        }
        if ($role !== null) {
            $sql .= ' AND role = :role';
            $params['role'] = $role;
        }
        $sql .= ' LIMIT 1';
        $row = $this->db->fetch($sql, $params);
        return $row !== null;
    }

    public function mobileExists(string $mobile, ?string $role = null, ?int $excludeUserId = null): bool
    {
        $sql = 'SELECT id FROM users WHERE mobile = :mobile';
        $params = ['mobile' => $mobile];
        if ($excludeUserId !== null) {
            $sql .= ' AND id != :exclude_id';
            $params['exclude_id'] = $excludeUserId;
        }
        if ($role !== null) {
            $sql .= ' AND role = :role';
            $params['role'] = $role;
        }
        $sql .= ' LIMIT 1';
        $row = $this->db->fetch($sql, $params);
        return $row !== null;
    }

    public function createFarmerUser(
        string $fullName,
        string $mobile,
        string $email,
        string $passwordHash
    ): int {
        $this->db->execute(
            "INSERT INTO users (full_name, mobile, email, email_verified, password_hash, role, is_demo, status)
             VALUES (:full_name, :mobile, :email, 0, :password_hash, 'farmer', 0, 'pending_verification')",
            [
                'full_name' => $fullName,
                'mobile' => $mobile,
                'email' => strtolower(trim($email)),
                'password_hash' => $passwordHash,
            ]
        );

        return (int) $this->db->lastInsertId();
    }

    public function markEmailVerifiedAndActivate(int $userId): bool
    {
        $affected = $this->db->execute(
            "UPDATE users
             SET email_verified = 1,
                 email_verified_at = NOW(),
                 status = 'active'
             WHERE id = :id AND status = 'pending_verification'",
            ['id' => $userId]
        );

        return $affected > 0;
    }

    public function updateUnverifiedEmail(int $userId, string $newEmail): bool
    {
        $affected = $this->db->execute(
            "UPDATE users
             SET email = :email
             WHERE id = :id AND email_verified = 0 AND status = 'pending_verification'",
            [
                'email' => strtolower(trim($newEmail)),
                'id' => $userId,
            ]
        );

        return $affected > 0;
    }

    public function setPendingEmail(int $userId, ?string $pendingEmail): bool
    {
        $affected = $this->db->execute(
            'UPDATE users SET pending_email = :pending_email WHERE id = :id',
            [
                'pending_email' => $pendingEmail !== null ? strtolower(trim($pendingEmail)) : null,
                'id' => $userId,
            ]
        );

        return $affected > 0;
    }

    public function confirmPendingEmail(int $userId, string $verifiedNewEmail): bool
    {
        $affected = $this->db->execute(
            'UPDATE users
             SET email = :new_email,
                 pending_email = NULL,
                 email_verified = 1,
                 email_verified_at = NOW()
             WHERE id = :id',
            [
                'new_email' => strtolower(trim($verifiedNewEmail)),
                'id' => $userId,
            ]
        );

        return $affected > 0;
    }

    public function updatePassword(int $userId, string $passwordHash): bool
    {
        $affected = $this->db->execute(
            'UPDATE users SET password_hash = :password_hash WHERE id = :id',
            [
                'password_hash' => $passwordHash,
                'id' => $userId,
            ]
        );

        return $affected > 0;
    }

    public function updateLastLogin(int $userId): void
    {
        $this->db->execute('UPDATE users SET last_login_at = NOW() WHERE id = :id', ['id' => $userId]);
    }

    public function updateBasicInfo(int $userId, string $fullName): bool
    {
        $affected = $this->db->execute(
            'UPDATE users SET full_name = :full_name WHERE id = :id',
            [
                'full_name' => $fullName,
                'id' => $userId,
            ]
        );

        return $affected > 0;
    }

    public function findDemoUser(): ?array
    {
        return $this->db->fetch(
            "SELECT u.*, f.id AS farmer_id, f.farmer_code, f.village, f.taluka, f.district, f.state,
                    f.dairy_name, f.default_rate_per_litre, f.preferred_language
             FROM users u
             INNER JOIN farmers f ON f.user_id = u.id
             WHERE u.is_demo = 1 AND u.role = 'farmer' AND u.status = 'active'
             ORDER BY u.id ASC
             LIMIT 1"
        );
    }

    /**
     * Finds the dedicated Admin Demo Viewer account (`is_demo = 1`, NO farmer profile, NEVER role='admin').
     */
    public function findAdminDemoUser(): ?array
    {
        return $this->db->fetch(
            "SELECT u.*
             FROM users u
             LEFT JOIN farmers f ON f.user_id = u.id
             WHERE u.is_demo = 1
               AND u.role = 'farmer'
               AND u.status = 'active'
               AND f.id IS NULL
             ORDER BY u.id ASC
             LIMIT 1"
        );
    }

    /**
     * Strips sensitive fields before serializing user in API responses.
     */
    public static function sanitizeForApi(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'farmer_id' => isset($row['farmer_id']) && $row['farmer_id'] !== null ? (int) $row['farmer_id'] : null,
            'farmer_code' => $row['farmer_code'] ?? null,
            'full_name' => $row['full_name'],
            'mobile' => $row['mobile'],
            'email' => $row['email'] ?? null,
            'email_verified' => (bool) ($row['email_verified'] ?? false),
            'email_verified_at' => $row['email_verified_at'] ?? null,
            'pending_email' => $row['pending_email'] ?? null,
            'role' => $row['role'],
            'is_demo' => (bool) ($row['is_demo'] ?? false),
            'status' => $row['status'],
            'profile_image' => $row['profile_image'] ?? null,
            'village' => $row['village'] ?? null,
            'taluka' => $row['taluka'] ?? null,
            'district' => $row['district'] ?? null,
            'state' => $row['state'] ?? null,
            'pincode' => $row['pincode'] ?? null,
            'dairy_name' => $row['dairy_name'] ?? null,
            'cow_count' => isset($row['cow_count']) ? (int) $row['cow_count'] : 0,
            'buffalo_count' => isset($row['buffalo_count']) ? (int) $row['buffalo_count'] : 0,
            'default_rate_per_litre' => isset($row['default_rate_per_litre']) ? (float) $row['default_rate_per_litre'] : 0.0,
            'preferred_language' => $row['preferred_language'] ?? 'en',
            'last_login_at' => $row['last_login_at'] ?? null,
            'created_at' => $row['created_at'] ?? null,
        ];
    }
}
