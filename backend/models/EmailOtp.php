<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * EmailOtp Model: Manages secure hashed 6-digit OTP records in `email_otps`
 */
class EmailOtp
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function invalidateActiveForUser(int $userId, string $purpose): int
    {
        return $this->db->execute(
            'UPDATE email_otps
             SET invalidated_at = NOW()
             WHERE user_id = :user_id
               AND purpose = :purpose
               AND verified_at IS NULL
               AND invalidated_at IS NULL',
            [
                'user_id' => $userId,
                'purpose' => $purpose,
            ]
        );
    }

    public function create(
        int $userId,
        string $email,
        string $otpHash,
        string $purpose,
        string $expiresAt,
        int $maxAttempts = 5,
        ?string $ipAddress = null
    ): int {
        $this->db->execute(
            'INSERT INTO email_otps (user_id, email, otp_hash, purpose, expires_at, attempts, max_attempts, ip_address)
             VALUES (:user_id, :email, :otp_hash, :purpose, :expires_at, 0, :max_attempts, :ip_address)',
            [
                'user_id' => $userId,
                'email' => strtolower(trim($email)),
                'otp_hash' => $otpHash,
                'purpose' => $purpose,
                'expires_at' => $expiresAt,
                'max_attempts' => $maxAttempts,
                'ip_address' => $ipAddress,
            ]
        );

        return (int) $this->db->lastInsertId();
    }

    public function findLatestActive(int $userId, string $purpose): ?array
    {
        return $this->db->fetch(
            'SELECT *
             FROM email_otps
             WHERE user_id = :user_id
               AND purpose = :purpose
               AND verified_at IS NULL
               AND invalidated_at IS NULL
             ORDER BY id DESC
             LIMIT 1',
            [
                'user_id' => $userId,
                'purpose' => $purpose,
            ]
        );
    }

    public function findLatestCreated(int $userId, string $purpose): ?array
    {
        return $this->db->fetch(
            'SELECT id, email, created_at, expires_at, verified_at, invalidated_at
             FROM email_otps
             WHERE user_id = :user_id
               AND purpose = :purpose
             ORDER BY id DESC
             LIMIT 1',
            [
                'user_id' => $userId,
                'purpose' => $purpose,
            ]
        );
    }

    public function incrementAttempts(int $otpId): array
    {
        $this->db->execute(
            'UPDATE email_otps
             SET attempts = attempts + 1,
                 invalidated_at = CASE WHEN attempts >= max_attempts THEN NOW() ELSE invalidated_at END
             WHERE id = :id',
            ['id' => $otpId]
        );

        $row = $this->db->fetch(
            'SELECT attempts, max_attempts, invalidated_at FROM email_otps WHERE id = :id LIMIT 1',
            ['id' => $otpId]
        );

        return $row ?? ['attempts' => 0, 'max_attempts' => 5, 'invalidated_at' => null];
    }

    public function markVerified(int $otpId): bool
    {
        $affected = $this->db->execute(
            'UPDATE email_otps
             SET verified_at = NOW()
             WHERE id = :id
               AND verified_at IS NULL
               AND invalidated_at IS NULL',
            ['id' => $otpId]
        );

        return $affected > 0;
    }

    public function invalidateById(int $otpId): bool
    {
        $affected = $this->db->execute(
            'UPDATE email_otps
             SET invalidated_at = NOW()
             WHERE id = :id AND invalidated_at IS NULL',
            ['id' => $otpId]
        );

        return $affected > 0;
    }

    public function deleteById(int $otpId): bool
    {
        $affected = $this->db->execute(
            'DELETE FROM email_otps WHERE id = :id',
            ['id' => $otpId]
        );

        return $affected > 0;
    }
}
