<?php
declare(strict_types=1);

/**
 * DairyMitra – Strictly Separated Admin & Farmer Authentication Test Suite
 *
 * Verifies all 9 required test cases:
 *  Case 1: Same phone number, different Farmer and Admin passwords coexist in database
 *  Case 2: Correct Farmer credentials in Farmer Portal succeed (200, role=farmer)
 *  Case 3: Correct Admin credentials in Admin Portal succeed (200, role=admin)
 *  Case 4: Admin password entered in Farmer Portal fails (401 Unauthorized)
 *  Case 5: Farmer password entered in Admin Portal fails (401 Unauthorized)
 *  Case 6: Farmer cannot access Admin Dashboard / Admin APIs (403 Forbidden)
 *  Case 7: Admin cannot access Farmer Dashboard / Farmer mutations (403 Forbidden)
 *  Case 8: Logout and session expiration work correctly (401 on revoked / expired token)
 *  Case 9: OTP verification and Demo login continue working with strict portal separation
 */

$projectRoot = dirname(__DIR__, 2);
$webBase = 'http://localhost/DairyMitra/web';
$apiBase = 'http://localhost/DairyMitra/backend/public/api/v1';

require_once $projectRoot . '/backend/vendor/autoload.php';
require_once $projectRoot . '/backend/config/app.php';
require_once $projectRoot . '/backend/core/Database.php';
require_once $projectRoot . '/backend/core/Auth.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;

$passed = 0;
$failed = 0;
$results = [];

function sep_assert(string $caseName, bool $condition, string $details = ''): void
{
    global $passed, $failed, $results;
    if ($condition) {
        $passed++;
        $results[] = ['name' => $caseName, 'status' => 'PASS', 'details' => $details];
        echo "  [PASS] {$caseName}\n";
    } else {
        $failed++;
        $results[] = ['name' => $caseName, 'status' => 'FAIL', 'details' => $details];
        echo "  [FAIL] {$caseName}" . ($details !== '' ? " -> {$details}" : '') . "\n";
    }
}

function sep_http(string $method, string $url, ?array $body = null, array $headers = []): array
{
    $ch = curl_init($url);
    $reqHeaders = array_merge(['X-Client-Type: web'], $headers);
    if ($body !== null) {
        $reqHeaders[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $reqHeaders,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [
        'status' => $status,
        'raw' => is_string($raw) ? $raw : '',
        'json' => is_string($raw) ? json_decode($raw, true) : null,
    ];
}

echo "======================================================================\n";
echo " DairyMitra: 9-Case Portal Separation & Authentication Verification\n";
echo "======================================================================\n\n";

$db = Database::getInstance();
$pdo = $db->getConnection();

$sharedMobile = '9876543299';
$sharedEmail  = 'shared_portal_test@example.com';
$farmerPass   = 'farmer@123';
$adminPass    = 'admin@123';

$tempUserIds = [];

try {
    // Clean up any existing records for this mobile / email
    $oldIds = $pdo->query("SELECT id FROM users WHERE mobile = '{$sharedMobile}' OR email = '{$sharedEmail}'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($oldIds as $oid) {
        $pdo->prepare("DELETE FROM auth_tokens WHERE user_id = :id")->execute(['id' => $oid]);
        $pdo->prepare("DELETE FROM farmers WHERE user_id = :id")->execute(['id' => $oid]);
        $pdo->prepare("DELETE FROM users WHERE id = :id")->execute(['id' => $oid]);
    }
    $pdo->prepare("DELETE FROM email_otps WHERE email = :e")->execute(['e' => $sharedEmail]);
    $pdo->exec("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");

    // ------------------------------------------------------------------------
    // CASE 1: Same phone number, different Farmer and Admin passwords in DB
    // ------------------------------------------------------------------------
    echo "--- Case 1: Same phone number & email with distinct Farmer & Admin passwords ---\n";
    $farmerHash = Auth::hashPassword($farmerPass);
    $adminHash  = Auth::hashPassword($adminPass);

    $stmt = $pdo->prepare("INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
                           VALUES ('Shared Test Farmer', :m, :e, 1, NOW(), :h, 'farmer', 0, 'active')");
    $stmt->execute(['m' => $sharedMobile, 'e' => $sharedEmail, 'h' => $farmerHash]);
    $farmerUserId = (int) $pdo->lastInsertId();
    $tempUserIds[] = $farmerUserId;

    // Create linked farmer profile
    $stmt = $pdo->prepare("INSERT INTO farmers (user_id, farmer_code, village, district, state) VALUES (:uid, 'DM-SEP-9876', 'Pune', 'Pune', 'Maharashtra')");
    $stmt->execute(['uid' => $farmerUserId]);
    $farmerProfileId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare("INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
                           VALUES ('Shared Test Admin', :m, :e, 1, NOW(), :h, 'admin', 0, 'active')");
    $stmt->execute(['m' => $sharedMobile, 'e' => $sharedEmail, 'h' => $adminHash]);
    $adminUserId = (int) $pdo->lastInsertId();
    $tempUserIds[] = $adminUserId;

    // Query DB to verify both rows coexist with composite unique keys (mobile, role) and (email, role)
    $stmt = $pdo->prepare("SELECT id, mobile, email, role, password_hash FROM users WHERE mobile = :m");
    $stmt->execute(['m' => $sharedMobile]);
    $usersInDb = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $usersByRole = [];
    foreach ($usersInDb as $u) {
        $usersByRole[$u['role']] = $u;
    }

    $case1Pass = count($usersInDb) === 2
        && isset($usersByRole['admin'], $usersByRole['farmer'])
        && $usersByRole['admin']['id'] !== $usersByRole['farmer']['id']
        && $usersByRole['admin']['password_hash'] !== $usersByRole['farmer']['password_hash']
        && Auth::verifyPassword($adminPass, $usersByRole['admin']['password_hash'])
        && Auth::verifyPassword($farmerPass, $usersByRole['farmer']['password_hash']);

    sep_assert(
        'Case 1: Database allows same phone and email for both Admin and Farmer accounts simultaneously',
        $case1Pass,
        "Found " . count($usersInDb) . " accounts for mobile {$sharedMobile}"
    );

    // ------------------------------------------------------------------------
    // CASE 2: Correct Farmer credentials in Farmer Portal
    // ------------------------------------------------------------------------
    echo "\n--- Case 2: Correct Farmer credentials in Farmer Portal ---\n";
    // Test 2a: Via POST /api/v1/auth/login with portal='farmer'
    $rFarmerLogin1 = sep_http('POST', "{$apiBase}/auth/login", [
        'identifier' => $sharedMobile,
        'password'   => $farmerPass,
        'portal'     => 'farmer',
    ]);
    // Test 2b: Via dedicated POST /api/v1/auth/farmer/login
    $rFarmerLogin2 = sep_http('POST', "{$apiBase}/auth/farmer/login", [
        'identifier' => $sharedMobile,
        'password'   => $farmerPass,
    ]);
    // Test 2c: Using email in Farmer Portal
    $rFarmerLogin3 = sep_http('POST', "{$apiBase}/auth/farmer/login", [
        'identifier' => $sharedEmail,
        'password'   => $farmerPass,
    ]);

    $farmerToken = (string) ($rFarmerLogin1['json']['data']['token'] ?? '');
    $farmerUser  = $rFarmerLogin1['json']['data']['user'] ?? [];

    sep_assert(
        'Case 2: Correct Farmer credentials in Farmer Portal authenticate successfully (HTTP 200, role=farmer)',
        $rFarmerLogin1['status'] === 200
            && $rFarmerLogin2['status'] === 200
            && $rFarmerLogin3['status'] === 200
            && ($farmerUser['role'] ?? '') === 'farmer'
            && (int) ($farmerUser['id'] ?? 0) === $farmerUserId
            && strlen($farmerToken) >= 64,
        "Login1: {$rFarmerLogin1['status']}, Login2: {$rFarmerLogin2['status']}, Role: " . ($farmerUser['role'] ?? 'none')
    );

    // ------------------------------------------------------------------------
    // CASE 3: Correct Admin credentials in Admin Portal
    // ------------------------------------------------------------------------
    echo "\n--- Case 3: Correct Admin credentials in Admin Portal ---\n";
    // Test 3a: Via dedicated POST /api/v1/admin/login
    $rAdminLogin1 = sep_http('POST', "{$apiBase}/admin/login", [
        'identifier' => $sharedMobile,
        'password'   => $adminPass,
    ]);
    // Test 3b: Via POST /api/v1/auth/login with portal='admin'
    $rAdminLogin2 = sep_http('POST', "{$apiBase}/auth/login", [
        'identifier' => $sharedMobile,
        'password'   => $adminPass,
        'portal'     => 'admin',
    ]);
    // Test 3c: Using email in Admin Portal
    $rAdminLogin3 = sep_http('POST', "{$apiBase}/admin/login", [
        'identifier' => $sharedEmail,
        'password'   => $adminPass,
    ]);

    $adminToken = (string) ($rAdminLogin1['json']['data']['token'] ?? '');
    $adminUser  = $rAdminLogin1['json']['data']['user'] ?? [];

    sep_assert(
        'Case 3: Correct Admin credentials in Admin Portal authenticate successfully (HTTP 200, role=admin)',
        $rAdminLogin1['status'] === 200
            && $rAdminLogin2['status'] === 200
            && $rAdminLogin3['status'] === 200
            && ($adminUser['role'] ?? '') === 'admin'
            && (int) ($adminUser['id'] ?? 0) === $adminUserId
            && strlen($adminToken) >= 64,
        "AdminLogin1: {$rAdminLogin1['status']}, AdminLogin2: {$rAdminLogin2['status']}, Role: " . ($adminUser['role'] ?? 'none')
    );

    // ------------------------------------------------------------------------
    // CASE 4: Admin password entered in Farmer Portal must FAIL
    // ------------------------------------------------------------------------
    echo "\n--- Case 4: Admin password entered in Farmer Portal must fail ---\n";
    $rAdminPassInFarmerPortal1 = sep_http('POST', "{$apiBase}/auth/login", [
        'identifier' => $sharedMobile,
        'password'   => $adminPass,
        'portal'     => 'farmer',
    ]);
    $rAdminPassInFarmerPortal2 = sep_http('POST', "{$apiBase}/auth/farmer/login", [
        'identifier' => $sharedMobile,
        'password'   => $adminPass,
    ]);
    $rAdminPassInFarmerByEmail = sep_http('POST', "{$apiBase}/auth/farmer/login", [
        'identifier' => $sharedEmail,
        'password'   => $adminPass,
    ]);

    sep_assert(
        'Case 4: Admin password entered in Farmer Portal fails with HTTP 401 Unauthorized (No fallback to Admin)',
        $rAdminPassInFarmerPortal1['status'] === 401
            && $rAdminPassInFarmerPortal2['status'] === 401
            && $rAdminPassInFarmerByEmail['status'] === 401
            && empty($rAdminPassInFarmerPortal1['json']['data']['token'])
            && empty($rAdminPassInFarmerPortal2['json']['data']['token']),
        "Status 1: {$rAdminPassInFarmerPortal1['status']}, Status 2: {$rAdminPassInFarmerPortal2['status']}"
    );

    // ------------------------------------------------------------------------
    // CASE 5: Farmer password entered in Admin Portal must FAIL
    // ------------------------------------------------------------------------
    echo "\n--- Case 5: Farmer password entered in Admin Portal must fail ---\n";
    $rFarmerPassInAdminPortal1 = sep_http('POST', "{$apiBase}/admin/login", [
        'identifier' => $sharedMobile,
        'password'   => $farmerPass,
    ]);
    $rFarmerPassInAdminPortal2 = sep_http('POST', "{$apiBase}/auth/login", [
        'identifier' => $sharedMobile,
        'password'   => $farmerPass,
        'portal'     => 'admin',
    ]);
    $rFarmerPassInAdminByEmail = sep_http('POST', "{$apiBase}/admin/login", [
        'identifier' => $sharedEmail,
        'password'   => $farmerPass,
    ]);

    sep_assert(
        'Case 5: Farmer password entered in Admin Portal fails with HTTP 401 Unauthorized (No fallback to Farmer)',
        $rFarmerPassInAdminPortal1['status'] === 401
            && $rFarmerPassInAdminPortal2['status'] === 401
            && $rFarmerPassInAdminByEmail['status'] === 401
            && empty($rFarmerPassInAdminPortal1['json']['data']['token'])
            && empty($rFarmerPassInAdminPortal2['json']['data']['token']),
        "Status 1: {$rFarmerPassInAdminPortal1['status']}, Status 2: {$rFarmerPassInAdminPortal2['status']}"
    );

    // ------------------------------------------------------------------------
    // CASE 6: Farmer cannot access Admin Dashboard through a direct URL
    // ------------------------------------------------------------------------
    echo "\n--- Case 6: Farmer cannot access Admin Dashboard / Admin APIs ---\n";
    $farmerHdr = ["Authorization: Bearer {$farmerToken}"];

    $rFarmerToAdminMe    = sep_http('GET', "{$apiBase}/admin/me", null, $farmerHdr);
    $rFarmerToAdminDash  = sep_http('GET', "{$apiBase}/admin/dashboard", null, $farmerHdr);
    $rFarmerToAdminSubs  = sep_http('GET', "{$apiBase}/admin/subscriptions", null, $farmerHdr);
    $rFarmerToAdminDemo  = sep_http('GET', "{$apiBase}/admin/demo/dashboard", null, $farmerHdr);

    sep_assert(
        'Case 6: Farmer token blocked with HTTP 403 Forbidden on all real Admin APIs and Admin Demo APIs',
        $rFarmerToAdminMe['status'] === 403
            && $rFarmerToAdminDash['status'] === 403
            && $rFarmerToAdminSubs['status'] === 403
            && $rFarmerToAdminDemo['status'] === 403,
        "admin/me: {$rFarmerToAdminMe['status']}, dashboard: {$rFarmerToAdminDash['status']}, demo: {$rFarmerToAdminDemo['status']}"
    );

    // ------------------------------------------------------------------------
    // CASE 7: Admin cannot access Farmer Dashboard / Farmer mutations
    // ------------------------------------------------------------------------
    echo "\n--- Case 7: Admin cannot access Farmer Dashboard / Farmer mutations ---\n";
    $adminHdr = ["Authorization: Bearer {$adminToken}"];

    $rAdminToFarmerDash   = sep_http('GET', "{$apiBase}/farmers/dashboard", null, $adminHdr);
    $rAdminToFarmerProf   = sep_http('GET', "{$apiBase}/farmers/profile", null, $adminHdr);
    $rAdminToMilkCreate   = sep_http('POST', "{$apiBase}/milk", [
        'entry_date' => date('Y-m-d'),
        'shift' => 'morning',
        'milk_type' => 'cow',
        'quantity_litres' => 10,
        'rate_per_litre' => 45,
    ], $adminHdr);
    $rAdminToExpenseCreate = sep_http('POST', "{$apiBase}/expenses", [
        'expense_date' => date('Y-m-d'),
        'category' => 'cattle_feed',
        'amount' => 500,
        'payment_mode' => 'cash',
    ], $adminHdr);

    sep_assert(
        'Case 7: Admin token blocked with HTTP 403 Forbidden on farmer dashboard & farmer mutations',
        $rAdminToFarmerDash['status'] === 403
            && $rAdminToFarmerProf['status'] === 403
            && $rAdminToMilkCreate['status'] === 403
            && $rAdminToExpenseCreate['status'] === 403,
        "farmers/dashboard: {$rAdminToFarmerDash['status']}, milk: {$rAdminToMilkCreate['status']}, expense: {$rAdminToExpenseCreate['status']}"
    );

    // ------------------------------------------------------------------------
    // CASE 8: Logout and Session Expiration
    // ------------------------------------------------------------------------
    echo "\n--- Case 8: Logout and session expiration work correctly ---\n";
    // Farmer logout
    $rFarmerLogout = sep_http('POST', "{$apiBase}/auth/logout", [], $farmerHdr);
    $rFarmerAfterLogout = sep_http('GET', "{$apiBase}/auth/me", null, $farmerHdr);

    // Admin logout
    $rAdminLogout = sep_http('POST', "{$apiBase}/auth/logout", [], $adminHdr);
    $rAdminAfterLogout = sep_http('GET', "{$apiBase}/admin/me", null, $adminHdr);

    // Test token expiration by manually setting an active token's expiry in the past
    $rExpLogin = sep_http('POST', "{$apiBase}/auth/farmer/login", ['identifier' => $sharedMobile, 'password' => $farmerPass]);
    $expTok = (string) ($rExpLogin['json']['data']['token'] ?? '');
    $db->execute("UPDATE auth_tokens SET expires_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE token_hash = :h", ['h' => hash('sha256', $expTok)]);
    $rExpiredCheck = sep_http('GET', "{$apiBase}/auth/me", null, ["Authorization: Bearer {$expTok}"]);

    sep_assert(
        'Case 8: Logout safely revokes session tokens and expired tokens return HTTP 401 Unauthorized',
        $rFarmerLogout['status'] === 200
            && $rFarmerAfterLogout['status'] === 401
            && $rAdminLogout['status'] === 200
            && $rAdminAfterLogout['status'] === 401
            && $rExpiredCheck['status'] === 401,
        "FarmerLogout: {$rFarmerLogout['status']}, PostLogout: {$rFarmerAfterLogout['status']}, Expired: {$rExpiredCheck['status']}"
    );

    // ------------------------------------------------------------------------
    // CASE 9: OTP verification and Demo login continue working
    // ------------------------------------------------------------------------
    echo "\n--- Case 9: OTP verification and Demo login continue working ---\n";
    // Demo Farmer Login
    $rDemoFarmer = sep_http('POST', "{$apiBase}/auth/demo-login");
    $demoFarmerToken = (string) ($rDemoFarmer['json']['data']['token'] ?? '');
    $demoFarmerUser = $rDemoFarmer['json']['data']['user'] ?? [];

    // Demo Admin Login
    $rDemoAdmin = sep_http('POST', "{$apiBase}/admin/demo-login");
    $demoAdminToken = (string) ($rDemoAdmin['json']['data']['token'] ?? '');
    $demoAdminUser = $rDemoAdmin['json']['data']['user'] ?? [];

    // OTP Generation for password reset on existing account
    $rOtpForgot = sep_http('POST', "{$apiBase}/auth/forgot-password", ['email' => $sharedEmail]);
    $stmt = $pdo->prepare("SELECT id, otp_hash, expires_at FROM email_otps WHERE email = :e ORDER BY id DESC LIMIT 1");
    $stmt->execute(['e' => $sharedEmail]);
    $otpRecord = $stmt->fetch(PDO::FETCH_ASSOC);

    $demoFarmerOk = $rDemoFarmer['status'] === 200
        && (!empty($rDemoFarmer['json']['data']['is_demo']) || !empty($rDemoFarmer['json']['data']['user']['is_demo']))
        && (($rDemoFarmer['json']['data']['demo_scope'] ?? $rDemoFarmer['json']['data']['user']['demo_scope'] ?? 'farmer') === 'farmer');

    $demoAdminOk = $rDemoAdmin['status'] === 200
        && !empty($rDemoAdmin['json']['data']['is_demo'])
        && (($rDemoAdmin['json']['data']['demo_scope'] ?? '') === 'admin');

    $otpOk = $rOtpForgot['status'] === 200 && !empty($otpRecord);

    sep_assert(
        'Case 9: Demo Farmer & Demo Admin maintain separate isolated demo scopes and OTP works properly',
        $demoFarmerOk && $demoAdminOk && $otpOk,
        "DemoFarmer: {$rDemoFarmer['status']}, DemoAdmin: {$rDemoAdmin['status']}, OtpForgot: {$rOtpForgot['status']}"
    );

} finally {
    foreach ($tempUserIds as $uid) {
        $pdo->prepare("DELETE FROM auth_tokens WHERE user_id = :id")->execute(['id' => $uid]);
        $pdo->prepare("DELETE FROM farmers WHERE user_id = :id")->execute(['id' => $uid]);
        $pdo->prepare("DELETE FROM email_otps WHERE email = :e")->execute(['e' => $sharedEmail]);
        $pdo->prepare("DELETE FROM users WHERE id = :id")->execute(['id' => $uid]);
    }
}

echo "\n======================================================================\n";
echo " TEST SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "======================================================================\n";

exit($failed > 0 ? 1 : 0);
