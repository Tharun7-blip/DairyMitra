<?php
declare(strict_types=1);

use DairyMitra\Core\Database;

/**
 * Security, Sanitization, Rate Limiting, and Ownership Helpers
 */

if (!function_exists('sanitize_string')) {
    function sanitize_string(mixed $value, int $maxLength = 500): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $clean = trim((string) $value);
        // Remove null bytes and non-printable control characters except newlines/tabs
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? '';
        if ($maxLength > 0 && mb_strlen($clean, 'UTF-8') > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength, 'UTF-8');
        }
        return $clean;
    }
}

if (!function_exists('escape_html')) {
    function escape_html(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('normalize_indian_mobile')) {
    /**
     * Normalizes an Indian mobile number to 10 digits (e.g., 9876543210).
     * Returns null if invalid.
     */
    function normalize_indian_mobile(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', trim((string) $value)) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (preg_match('/^[6-9]\d{9}$/', $digits) !== 1) {
            return null;
        }

        return $digits;
    }
}

if (!function_exists('generate_farmer_code')) {
    function generate_farmer_code(): string
    {
        $random = strtoupper(bin2hex(random_bytes(3)));
        return 'DM-' . date('ym') . '-' . $random;
    }
}

if (!function_exists('generate_csrf_token')) {
    function generate_csrf_token(string $seed): string
    {
        $config = require dirname(__DIR__) . '/config/app.php';
        $secret = $config['security']['app_secret'];
        return hash_hmac('sha256', $seed, $secret);
    }
}

if (!function_exists('verify_csrf_token')) {
    function verify_csrf_token(string $providedToken, string $seed): bool
    {
        $expected = generate_csrf_token($seed);
        return hash_equals($expected, $providedToken);
    }
}

if (!function_exists('check_rate_limit')) {
    /**
     * Checks whether a given rate_key is currently blocked.
     * Returns ['allowed' => bool, 'retry_after' => int, 'attempts' => int]
     */
    function check_rate_limit(string $rateKey, int $maxAttempts = 5, int $windowSeconds = 900): array
    {
        $db = Database::getInstance();
        $row = $db->fetch(
            'SELECT attempts, window_start, blocked_until FROM rate_limits WHERE rate_key = :key LIMIT 1',
            ['key' => $rateKey]
        );

        if (!$row) {
            return ['allowed' => true, 'retry_after' => 0, 'attempts' => 0];
        }

        $now = time();
        if (!empty($row['blocked_until'])) {
            $blockedUntil = strtotime((string) $row['blocked_until']);
            if ($blockedUntil !== false && $blockedUntil > $now) {
                return [
                    'allowed' => false,
                    'retry_after' => $blockedUntil - $now,
                    'attempts' => (int) $row['attempts'],
                ];
            }
        }

        $windowStart = strtotime((string) $row['window_start']);
        if ($windowStart === false || ($now - $windowStart) >= $windowSeconds) {
            return ['allowed' => true, 'retry_after' => 0, 'attempts' => 0];
        }

        if ((int) $row['attempts'] >= $maxAttempts) {
            $retryAfter = max(1, $windowSeconds - ($now - $windowStart));
            return [
                'allowed' => false,
                'retry_after' => $retryAfter,
                'attempts' => (int) $row['attempts'],
            ];
        }

        return [
            'allowed' => true,
            'retry_after' => 0,
            'attempts' => (int) $row['attempts'],
        ];
    }
}

if (!function_exists('record_rate_limit_attempt')) {
    function record_rate_limit_attempt(string $rateKey, int $maxAttempts = 5, int $windowSeconds = 900): void
    {
        $db = Database::getInstance();
        $nowStr = date('Y-m-d H:i:s');
        $row = $db->fetch(
            'SELECT id, attempts, window_start FROM rate_limits WHERE rate_key = :key LIMIT 1',
            ['key' => $rateKey]
        );

        if (!$row) {
            $blockedUntil = ($maxAttempts <= 1) ? date('Y-m-d H:i:s', time() + $windowSeconds) : null;
            $db->execute(
                'INSERT INTO rate_limits (rate_key, attempts, window_start, blocked_until) VALUES (:key, 1, :window_start, :blocked_until)',
                [
                    'key' => $rateKey,
                    'window_start' => $nowStr,
                    'blocked_until' => $blockedUntil,
                ]
            );
            return;
        }

        $windowStart = strtotime((string) $row['window_start']);
        $now = time();
        if ($windowStart === false || ($now - $windowStart) >= $windowSeconds) {
            $db->execute(
                'UPDATE rate_limits SET attempts = 1, window_start = :window_start, blocked_until = NULL WHERE id = :id',
                ['window_start' => $nowStr, 'id' => $row['id']]
            );
            return;
        }

        $newAttempts = (int) $row['attempts'] + 1;
        $blockedUntil = ($newAttempts >= $maxAttempts) ? date('Y-m-d H:i:s', $now + $windowSeconds) : null;
        $db->execute(
            'UPDATE rate_limits SET attempts = :attempts, blocked_until = :blocked_until WHERE id = :id',
            [
                'attempts' => $newAttempts,
                'blocked_until' => $blockedUntil,
                'id' => $row['id'],
            ]
        );
    }
}

if (!function_exists('clear_rate_limit')) {
    function clear_rate_limit(string $rateKey): void
    {
        $db = Database::getInstance();
        $db->execute('DELETE FROM rate_limits WHERE rate_key = :key', ['key' => $rateKey]);
    }
}

if (!function_exists('assert_farmer_ownership')) {
    function assert_farmer_ownership(int $resourceFarmerId, int $authenticatedFarmerId): bool
    {
        return $resourceFarmerId > 0 && $resourceFarmerId === $authenticatedFarmerId;
    }
}
