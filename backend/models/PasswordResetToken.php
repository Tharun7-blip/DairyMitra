<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * PasswordResetToken Model: Manages single-use hashed password reset proofs
 */
class PasswordResetToken
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function invalidateActiveForUser(int $userId): int
    {
        return $this->db->execute(
            'UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL',
            ['user_id' => $userId]
        );
    }

    public function create(int $userId, string $tokenHash, string $expiresAt, ?string $ipAddress = null): int
    {
        $this->invalidateActiveForUser($userId);

        $this->db->execute(
            'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at, ip_address)
             VALUES (:user_id, :token_hash, :expires_at, :ip_address)',
            [
                'user_id' => $userId,
                'token_hash' => $tokenHash,
                'expires_at' => $expiresAt,
                'ip_address' => $ipAddress,
            ]
        );

        return (int) $this->db->lastInsertId();
    }

    public function findValid(int $userId, string $plainToken): ?array
    {
        $hash = hash('sha256', $plainToken);
        return $this->db->fetch(
            'SELECT *
             FROM password_reset_tokens
             WHERE user_id = :user_id
               AND token_hash = :token_hash
               AND used_at IS NULL
               AND expires_at > NOW()
             LIMIT 1',
            [
                'user_id' => $userId,
                'token_hash' => $hash,
            ]
        );
    }

    public function markUsed(int $id): bool
    {
        return $this->db->execute(
            'UPDATE password_reset_tokens SET used_at = NOW() WHERE id = :id AND used_at IS NULL',
            ['id' => $id]
        ) > 0;
    }
}
