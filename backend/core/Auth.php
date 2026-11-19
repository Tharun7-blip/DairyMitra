<?php
declare(strict_types=1);

namespace DairyMitra\Core;

/**
 * Core Authentication & Secure Expiring Bearer Token Manager
 */
class Auth
{
    public static function hashPassword(string $plainPassword): string
    {
        return password_hash($plainPassword, PASSWORD_DEFAULT);
    }

    public static function verifyPassword(string $plainPassword, string $hash): bool
    {
        return password_verify($plainPassword, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_DEFAULT);
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /**
     * Generates a cryptographically secure expiring API token and stores only its SHA-256 hash.
     *
     * @return array{token_id: int, token: string, token_type: string, expires_at: string, is_demo: bool, demo_scope: string}
     */
    public static function issueToken(
        int $userId,
        string $clientType = 'web',
        ?string $deviceName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        bool $isDemo = false,
        ?int $ttlHoursOverride = null,
        string $demoScope = 'none'
    ): array {
        $config = require dirname(__DIR__) . '/config/app.php';
        $ttlHours = $ttlHoursOverride !== null
            ? max(1, $ttlHoursOverride)
            : ($isDemo ? (int) $config['demo']['token_ttl_hours'] : (int) $config['security']['token_ttl_hours']);

        $resolvedScope = $isDemo
            ? (in_array($demoScope, ['farmer', 'admin'], true) ? $demoScope : 'farmer')
            : 'none';

        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = self::hashToken($plainToken);
        $expiresAt = date('Y-m-d H:i:s', time() + ($ttlHours * 3600));

        $db = Database::getInstance();
        $db->execute(
            'INSERT INTO auth_tokens (user_id, token_hash, device_name, client_type, is_demo, demo_scope, ip_address, user_agent, expires_at)
             VALUES (:user_id, :token_hash, :device_name, :client_type, :is_demo, :demo_scope, :ip_address, :user_agent, :expires_at)',
            [
                'user_id' => $userId,
                'token_hash' => $tokenHash,
                'device_name' => $deviceName ? sanitize_string($deviceName, 100) : null,
                'client_type' => in_array($clientType, ['web', 'mobile', 'api'], true) ? $clientType : 'web',
                'is_demo' => $isDemo ? 1 : 0,
                'demo_scope' => $resolvedScope,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent ? substr($userAgent, 0, 255) : null,
                'expires_at' => $expiresAt,
            ]
        );

        return [
            'token_id' => (int) $db->lastInsertId(),
            'token' => $plainToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt,
            'is_demo' => $isDemo,
            'demo_scope' => $resolvedScope,
        ];
    }

    /**
     * Resolves an active, non-expired, non-revoked bearer token to user + farmer profile data.
     */
    public static function resolveUserFromToken(string $plainToken): ?array
    {
        if (strlen($plainToken) < 32) {
            return null;
        }

        $tokenHash = self::hashToken($plainToken);
        $db = Database::getInstance();

        $row = $db->fetch(
            'SELECT
                t.id AS token_id,
                t.expires_at AS token_expires_at,
                t.is_demo AS token_is_demo,
                t.demo_scope AS token_demo_scope,
                u.id,
                u.full_name,
                u.mobile,
                u.email,
                u.email_verified,
                u.email_verified_at,
                u.pending_email,
                u.role,
                u.is_demo,
                u.status,
                u.profile_image,
                u.last_login_at,
                u.created_at,
                f.id AS farmer_id,
                f.farmer_code,
                f.village,
                f.taluka,
                f.district,
                f.state,
                f.dairy_name,
                f.default_rate_per_litre,
                f.preferred_language
             FROM auth_tokens t
             INNER JOIN users u ON u.id = t.user_id
             LEFT JOIN farmers f ON f.user_id = u.id
             WHERE t.token_hash = :token_hash
               AND t.revoked_at IS NULL
               AND t.expires_at > NOW()
             LIMIT 1',
            ['token_hash' => $tokenHash]
        );

        if (!$row) {
            return null;
        }

        if ($row['status'] !== 'active') {
            return null;
        }

        $row['is_demo'] = ((int) ($row['is_demo'] ?? 0) === 1) || ((int) ($row['token_is_demo'] ?? 0) === 1);
        $row['demo_scope'] = (string) ($row['token_demo_scope'] ?? ($row['is_demo'] ? 'farmer' : 'none'));
        $row['email_verified'] = (int) ($row['email_verified'] ?? 0) === 1;

        $db->execute(
            'UPDATE auth_tokens SET last_used_at = NOW() WHERE id = :id',
            ['id' => $row['token_id']]
        );

        return $row;
    }

    public static function revokeToken(string $plainToken): bool
    {
        $tokenHash = self::hashToken($plainToken);
        $db = Database::getInstance();
        $affected = $db->execute(
            'UPDATE auth_tokens SET revoked_at = NOW() WHERE token_hash = :token_hash AND revoked_at IS NULL',
            ['token_hash' => $tokenHash]
        );
        return $affected > 0;
    }

    public static function revokeAllUserTokens(int $userId): int
    {
        $db = Database::getInstance();
        return $db->execute(
            'UPDATE auth_tokens SET revoked_at = NOW() WHERE user_id = :user_id AND revoked_at IS NULL',
            ['user_id' => $userId]
        );
    }
}
