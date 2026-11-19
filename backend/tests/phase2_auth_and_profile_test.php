<?php
declare(strict_types=1);

/**
 * Phase 2 Automated Test Suite: Authentication & Farmer Account Management
 *
 * Tests every required scenario:
 *  - Successful registration (pending verification, hashed password, farmer profile, role tamper ignored)
 *  - Duplicate mobile & duplicate email (409)
 *  - Invalid mobile, weak password, mismatched confirm_password (422)
 *  - Unverified account blocked on login & protected endpoints (403)
 *  - Successful login, hashed token storage, no password_hash leak (200)
 *  - Incorrect password & unknown mobile safe identical error (401)
 *  - Login rate limiting (429)
 *  - Expired token & invalid token rejection (401)
 *  - Logout revokes only current device token (other device stays active)
 *  - Profile retrieval (GET /auth/me, GET /farmers/profile)
 *  - Profile update (PUT /farmers/profile) + direct email overwrite blocked + ownership enforced
 *  - Unauthorized farmer access (401)
 *  - Admin endpoint protection (unauthenticated 401, farmer 403, admin 200)
 */

$backendRoot = dirname(__DIR__);
require_once $backendRoot . '/vendor/autoload.php';
require_once $backendRoot . '/config/app.php';
require_once $backendRoot . '/helpers/response_helper.php';
require_once $backendRoot . '/helpers/security_helper.php';
require_once $backendRoot . '/helpers/upload_helper.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;
use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Router;

$passed = 0;
$failed = 0;

function t_assert(string $name, bool $condition, string $details = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($details !== '' ? " -> {$details}" : '') . "\n";
    }
}

echo "=== DairyMitra Phase 2: Authentication & Farmer Profile Test Suite ===\n\n";

$db = Database::getInstance();
Response::enableCaptureMode(true);

$router = new Router();
$registerRoutes = require $backendRoot . '/routes/api.php';
$registerRoutes($router);

$dispatch = static function (string $method, string $path, array $body = [], array $headers = []) use ($router): array {
    $req = new Request($method, $path, [], $body, $headers);
    $router->dispatch($req);
    return Response::getLastResponse() ?? ['status' => 0, 'body' => []];
};

$farmerMobile = '9811122233';
$farmerEmail = 'ramesh.phase2@example.com';
$farmerPass = 'DairyPass2026';
$adminMobile = '9811122299';
$adminEmail = 'admin.phase2@example.com';
$adminPass = 'AdminPass2026';
$createdUserIds = [];

try {
    // Cleanup prior test runs
    $db->execute('DELETE FROM users WHERE mobile IN (:m1, :m2) OR email IN (:e1, :e2)', [
        'm1' => $farmerMobile,
        'm2' => $adminMobile,
        'e1' => $farmerEmail,
        'e2' => $adminEmail,
    ]);
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");

    // 1. Validation failures: invalid mobile, weak password, confirm_password mismatch
    $resInvalidMobile = $dispatch('POST', '/api/v1/auth/register', [
        'full_name' => 'Ramesh Patil',
        'mobile' => '12345',
        'email' => $farmerEmail,
        'password' => $farmerPass,
        'confirm_password' => $farmerPass,
    ]);
    t_assert(
        'Invalid mobile number rejected with 422',
        $resInvalidMobile['status'] === 422 && isset($resInvalidMobile['body']['errors']['mobile']),
        json_encode($resInvalidMobile)
    );

    $resWeakPass = $dispatch('POST', '/api/v1/auth/register', [
        'full_name' => 'Ramesh Patil',
        'mobile' => $farmerMobile,
        'email' => $farmerEmail,
        'password' => 'weakpass',
        'confirm_password' => 'different',
    ]);
    t_assert(
        'Weak password (no digits) and mismatched confirm_password rejected with 422',
        $resWeakPass['status'] === 422
            && isset($resWeakPass['body']['errors']['password'])
            && isset($resWeakPass['body']['errors']['confirm_password']),
        json_encode($resWeakPass)
    );

    // 2. Successful registration (also attempts role='admin' tamper which must be ignored)
    $resReg = $dispatch('POST', '/api/v1/auth/register', [
        'full_name' => 'Ramesh Patil',
        'mobile' => '+91 98111 22233',
        'email' => 'Ramesh.Phase2@Example.com',
        'password' => $farmerPass,
        'confirm_password' => $farmerPass,
        'role' => 'admin',
        'status' => 'active',
        'email_verified' => true,
        'village' => 'Baramati',
        'district' => 'Pune',
        'state' => 'Maharashtra',
    ]);

    $farmerUserId = (int) ($resReg['body']['data']['user']['id'] ?? 0);
    if ($farmerUserId > 0) {
        $createdUserIds[] = $farmerUserId;
    }

    $dbUser = $db->fetch('SELECT * FROM users WHERE id = :id', ['id' => $farmerUserId]);
    $dbFarmer = $db->fetch('SELECT * FROM farmers WHERE user_id = :uid', ['uid' => $farmerUserId]);

    t_assert(
        'Successful farmer registration returns 201, creates farmer profile, hashes password, keeps pending_verification & role=farmer',
        $resReg['status'] === 201
            && ($resReg['body']['success'] ?? false) === true
            && $farmerUserId > 0
            && $dbFarmer !== null
            && $dbUser['role'] === 'farmer'
            && $dbUser['status'] === 'pending_verification'
            && (int) $dbUser['email_verified'] === 0
            && $dbUser['password_hash'] !== $farmerPass
            && password_verify($farmerPass, (string) $dbUser['password_hash'])
            && !isset($resReg['body']['data']['user']['password_hash']),
        json_encode($resReg)
    );

    // 3. Duplicate mobile number
    $resDupMobile = $dispatch('POST', '/api/v1/auth/register', [
        'full_name' => 'Another Farmer',
        'mobile' => $farmerMobile,
        'email' => 'unique.other@example.com',
        'password' => $farmerPass,
        'confirm_password' => $farmerPass,
    ]);
    t_assert(
        'Duplicate mobile number rejected with 409',
        $resDupMobile['status'] === 409 && isset($resDupMobile['body']['errors']['mobile']),
        json_encode($resDupMobile)
    );

    // 4. Duplicate email address
    $resDupEmail = $dispatch('POST', '/api/v1/auth/register', [
        'full_name' => 'Another Farmer',
        'mobile' => '9811122244',
        'email' => $farmerEmail,
        'password' => $farmerPass,
        'confirm_password' => $farmerPass,
    ]);
    t_assert(
        'Duplicate email address rejected with 409',
        $resDupEmail['status'] === 409 && isset($resDupEmail['body']['errors']['email']),
        json_encode($resDupEmail)
    );

    // 5. Unverified farmer cannot login (403)
    $resUnverifiedLogin = $dispatch('POST', '/api/v1/auth/login', [
        'mobile' => $farmerMobile,
        'password' => $farmerPass,
    ]);
    t_assert(
        'Unverified farmer blocked from login with 403',
        $resUnverifiedLogin['status'] === 403
            && ($resUnverifiedLogin['body']['errors']['email_verification'] ?? '') === 'pending',
        json_encode($resUnverifiedLogin)
    );

    // Activate & verify test farmer in DB to test authenticated flows (simulating completed OTP verification)
    $db->execute(
        "UPDATE users SET email_verified = 1, email_verified_at = NOW(), status = 'active' WHERE id = :id",
        ['id' => $farmerUserId]
    );

    // 6. Unknown mobile & incorrect password return identical safe 401 message
    $resUnknown = $dispatch('POST', '/api/v1/auth/login', [
        'mobile' => '9899988877',
        'password' => 'SomePass123',
    ]);
    $resWrongPass = $dispatch('POST', '/api/v1/auth/login', [
        'mobile' => $farmerMobile,
        'password' => 'WrongPassword99',
    ]);
    t_assert(
        'Unknown mobile and incorrect password return safe identical 401 error message',
        $resUnknown['status'] === 401
            && $resWrongPass['status'] === 401
            && $resUnknown['body']['message'] === $resWrongPass['body']['message'],
        json_encode([$resUnknown, $resWrongPass])
    );

    // 7. Login rate limiting (after 5 wrong tries total for this mobile -> 429)
    for ($i = 0; $i < 4; $i++) {
        $dispatch('POST', '/api/v1/auth/login', [
            'mobile' => $farmerMobile,
            'password' => 'WrongPassword99',
        ]);
    }
    $resRateLimited = $dispatch('POST', '/api/v1/auth/login', [
        'mobile' => $farmerMobile,
        'password' => $farmerPass,
    ]);
    t_assert(
        'Login rate limiting blocks brute-force attempts with 429',
        $resRateLimited['status'] === 429 && isset($resRateLimited['body']['errors']['retry_after']),
        json_encode($resRateLimited)
    );

    // Clear rate limit to test valid logins
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_login:%'");

    // 8. Successful login (Device 1 & Device 2)
    $resLogin1 = $dispatch('POST', '/api/v1/auth/login', [
        'mobile' => $farmerMobile,
        'password' => $farmerPass,
        'device_name' => 'Chrome Web',
    ]);
    $token1 = (string) ($resLogin1['body']['data']['token'] ?? '');

    $resLogin2 = $dispatch('POST', '/api/v1/auth/login', [
        'mobile' => $farmerMobile,
        'password' => $farmerPass,
        'device_name' => 'Android Phone',
    ], ['X-Client-Type' => 'mobile']);
    $token2 = (string) ($resLogin2['body']['data']['token'] ?? '');

    $storedTokenRow = $db->fetch('SELECT token_hash FROM auth_tokens WHERE user_id = :uid ORDER BY id DESC LIMIT 1', ['uid' => $farmerUserId]);
    t_assert(
        'Successful login issues bearer token and stores only SHA-256 hash in auth_tokens',
        $resLogin1['status'] === 200
            && strlen($token1) >= 64
            && $resLogin2['status'] === 200
            && $storedTokenRow !== null
            && $storedTokenRow['token_hash'] === hash('sha256', $token2)
            && $storedTokenRow['token_hash'] !== $token2
            && !isset($resLogin1['body']['data']['user']['password_hash']),
        json_encode($resLogin1)
    );

    // 9. Unauthorized farmer access (missing token & invalid token)
    $resNoToken = $dispatch('GET', '/api/v1/farmers/profile');
    $resBadToken = $dispatch('GET', '/api/v1/farmers/profile', [], ['Authorization' => 'Bearer invalid_fake_token_12345678901234567890']);
    t_assert(
        'Missing or invalid token rejected with 401 on protected endpoints',
        $resNoToken['status'] === 401 && $resBadToken['status'] === 401
    );

    // 10. Expired token rejected with 401
    $expiredTokenData = Auth::issueToken($farmerUserId, 'api', 'Expired Test Device', '127.0.0.1', 'Test');
    $db->execute('UPDATE auth_tokens SET expires_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = :id', ['id' => $expiredTokenData['token_id']]);
    $resExpired = $dispatch('GET', '/api/v1/auth/me', [], ['Authorization' => 'Bearer ' . $expiredTokenData['token']]);
    t_assert('Expired bearer token rejected with 401', $resExpired['status'] === 401);

    // 11. Profile retrieval via GET /api/v1/auth/me and GET /api/v1/farmers/profile
    $resMe = $dispatch('GET', '/api/v1/auth/me', [], ['Authorization' => "Bearer {$token1}"]);
    $resProfile = $dispatch('GET', '/api/v1/farmers/profile', [], ['Authorization' => "Bearer {$token1}"]);
    t_assert(
        'GET /auth/me and GET /farmers/profile return authenticated farmer profile & verification status',
        $resMe['status'] === 200
            && $resProfile['status'] === 200
            && ($resProfile['body']['data']['user']['mobile'] ?? '') === $farmerMobile
            && ($resProfile['body']['data']['user']['email'] ?? '') === $farmerEmail
            && ($resProfile['body']['data']['user']['email_verified'] ?? false) === true,
        json_encode($resProfile)
    );

    // 12. Profile update (PUT /api/v1/farmers/profile)
    $resUpdate = $dispatch('PUT', '/api/v1/farmers/profile', [
        'full_name' => 'Ramesh Tukaram Patil',
        'village' => 'Malegaon',
        'pincode' => '413102',
        'dairy_name' => 'Sahyadri Dudh Utpadak',
        'cow_count' => 6,
        'buffalo_count' => 4,
        'default_rate_per_litre' => 46.50,
        // Tamper attempts that must be ignored
        'role' => 'admin',
        'user_id' => 999999,
        'status' => 'suspended',
    ], ['Authorization' => "Bearer {$token1}"]);
    t_assert(
        'PUT /farmers/profile updates allowed fields cleanly and ignores role/user_id/status tampering',
        $resUpdate['status'] === 200
            && ($resUpdate['body']['data']['user']['full_name'] ?? '') === 'Ramesh Tukaram Patil'
            && ($resUpdate['body']['data']['user']['village'] ?? '') === 'Malegaon'
            && ($resUpdate['body']['data']['user']['cow_count'] ?? 0) === 6
            && ($resUpdate['body']['data']['user']['role'] ?? '') === 'farmer'
            && ($resUpdate['body']['data']['user']['status'] ?? '') === 'active',
        json_encode($resUpdate)
    );

    // 13. Direct email overwrite via PUT /farmers/profile is blocked (preserves verified email)
    $resEmailTamper = $dispatch('PUT', '/api/v1/farmers/profile', [
        'email' => 'hijacked@example.com',
    ], ['Authorization' => "Bearer {$token1}"]);
    $checkEmailDb = $db->fetch('SELECT email, email_verified FROM users WHERE id = :id', ['id' => $farmerUserId]);
    t_assert(
        'Direct email overwrite blocked (422) and verified email remains intact',
        $resEmailTamper['status'] === 422
            && ($checkEmailDb['email'] ?? '') === $farmerEmail
            && (int) ($checkEmailDb['email_verified'] ?? 0) === 1,
        json_encode($resEmailTamper)
    );

    // 14. Logout revokes ONLY Device 1 token; Device 2 remains active
    $resLogout = $dispatch('POST', '/api/v1/auth/logout', [], ['Authorization' => "Bearer {$token1}"]);
    $resAfterLogout1 = $dispatch('GET', '/api/v1/auth/me', [], ['Authorization' => "Bearer {$token1}"]);
    $resDevice2StillValid = $dispatch('GET', '/api/v1/auth/me', [], ['Authorization' => "Bearer {$token2}"]);
    t_assert(
        'Logout revokes current token (401 on reuse) without revoking other device session (200)',
        $resLogout['status'] === 200
            && $resAfterLogout1['status'] === 401
            && $resDevice2StillValid['status'] === 200
    );

    // 15. Admin endpoint protection
    $resAdminUnauth = $dispatch('GET', '/api/v1/admin/me');
    $resAdminAsFarmer = $dispatch('GET', '/api/v1/admin/me', [], ['Authorization' => "Bearer {$token2}"]);

    // Create temporary admin to confirm admin access succeeds
    $db->execute(
        "INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
         VALUES ('Phase2 Test Admin', :mobile, :email, 1, NOW(), :hash, 'admin', 0, 'active')",
        [
            'mobile' => $adminMobile,
            'email' => $adminEmail,
            'hash' => Auth::hashPassword($adminPass),
        ]
    );
    $adminUserId = (int) $db->lastInsertId();
    $createdUserIds[] = $adminUserId;

    $resAdminLogin = $dispatch('POST', '/api/v1/auth/login', [
        'mobile' => $adminMobile,
        'password' => $adminPass,
        'portal' => 'admin',
    ]);
    $adminToken = (string) ($resAdminLogin['body']['data']['token'] ?? '');
    $resAdminOk = $dispatch('GET', '/api/v1/admin/me', [], ['Authorization' => "Bearer {$adminToken}"]);

    t_assert(
        'Admin endpoint blocks unauthenticated (401) and farmer (403), allows admin (200)',
        $resAdminUnauth['status'] === 401
            && $resAdminAsFarmer['status'] === 403
            && $resAdminOk['status'] === 200
            && ($resAdminOk['body']['data']['admin']['role'] ?? '') === 'admin',
        json_encode([$resAdminUnauth['status'], $resAdminAsFarmer['status'], $resAdminOk['status']])
    );
} finally {
    foreach ($createdUserIds as $uid) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $uid]);
    }
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
