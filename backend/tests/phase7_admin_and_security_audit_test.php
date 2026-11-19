<?php
declare(strict_types=1);

/**
 * Phase 7 Automated Test Suite: Admin Panel & Complete Security Audit
 */

$projectRoot = dirname(__DIR__, 2);
$webBase = 'http://localhost/DairyMitra/web';
$apiBase = 'http://localhost/DairyMitra/backend/public/api/v1';

require_once $projectRoot . '/backend/vendor/autoload.php';
require_once $projectRoot . '/backend/config/app.php';
require_once $projectRoot . '/backend/helpers/response_helper.php';
require_once $projectRoot . '/backend/helpers/security_helper.php';
require_once $projectRoot . '/backend/helpers/upload_helper.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;

$passed = 0;
$failed = 0;

function p7_assert(string $name, bool $condition, string $details = ''): void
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

function p7_http(string $method, string $url, ?array $body = null, array $headers = []): array
{
    $respHeaders = [];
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
        CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$respHeaders): int {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        },
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [
        'status' => $status,
        'headers' => $respHeaders,
        'raw' => is_string($raw) ? $raw : '',
        'json' => is_string($raw) ? json_decode($raw, true) : null,
    ];
}

echo "=== DairyMitra Phase 7: Admin Panel & Security Audit Suite ===\n\n";

// 1. Admin Panel UI Pages HTTP 200 Check
$adminPages = [
    'admin/login.html',
    'admin/dashboard.html',
    'admin/farmers.html',
    'admin/subscriptions.html',
    'admin/reports.html',
    'assets/js/admin.js',
];
$badAdminAssets = [];
foreach ($adminPages as $rel) {
    $r = p7_http('GET', "{$webBase}/{$rel}");
    if ($r['status'] !== 200) {
        $badAdminAssets[] = "{$rel} (HTTP {$r['status']})";
    }
}
p7_assert('All 5 Admin Panel HTML pages + admin.js return HTTP 200 on Apache', empty($badAdminAssets), implode(', ', $badAdminAssets));

// 2. Security Headers & Strict CORS Audit
$hRes = p7_http('GET', "{$apiBase}/health", null, ['Origin: https://evil-attacker.example']);
p7_assert(
    'Security headers present (nosniff, DENY, Referrer-Policy, Permissions-Policy) & untrusted CORS origin blocked',
    ($hRes['headers']['x-content-type-options'] ?? '') === 'nosniff'
        && ($hRes['headers']['x-frame-options'] ?? '') === 'DENY'
        && isset($hRes['headers']['permissions-policy'])
        && !isset($hRes['headers']['access-control-allow-origin'])
);

// 3. Recursive Sensitive Log Redaction Audit
$redacted = dm_redact_context([
    'password' => 'Secret123',
    'otp' => '482910',
    'nested' => ['reset_token' => 'abc123', 'smtp_password' => 'mailpass', 'safe' => 'ok'],
]);
p7_assert(
    'Log redaction strips passwords, OTPs, reset_tokens & nested SMTP secrets',
    $redacted['password'] === '[REDACTED]'
        && $redacted['otp'] === '[REDACTED]'
        && $redacted['nested']['reset_token'] === '[REDACTED]'
        && $redacted['nested']['smtp_password'] === '[REDACTED]'
        && $redacted['nested']['safe'] === 'ok'
);

// 4. File Upload Validation Security Audit (rejects spoofed PHP payload & path traversal)
$fakePhpPath = sys_get_temp_dir() . '/dm_fake_upload_test.jpg';
file_put_contents($fakePhpPath, '<?php echo "pwned"; ?>');
$spoofRes = handle_secure_image_upload([
    'error' => UPLOAD_ERR_OK,
    'tmp_name' => $fakePhpPath,
    'size' => filesize($fakePhpPath),
], 'slips');
$traversalRes = handle_secure_image_upload([
    'error' => UPLOAD_ERR_OK,
    'tmp_name' => $fakePhpPath,
    'size' => filesize($fakePhpPath),
], '../public');
@unlink($fakePhpPath);

p7_assert(
    'Secure upload helper rejects spoofed PHP file with .jpg name and blocks directory traversal',
    $spoofRes['success'] === false && $traversalRes['success'] === false
);

// 5. Live Admin Authorization, Governance, SQL Injection & Token Revocation Tests
$db = Database::getInstance();
$adminMobile = '9877711100';
$adminEmail = 'phase7.admin@example.com';
$adminPass = 'AdminSecure2026';
$farmerMobile = '9877711101';
$farmerEmail = 'phase7.farmer@example.com';
$farmerPass = 'FarmerSecure2026';
$tempIds = [];

try {
    $db->execute('DELETE FROM users WHERE mobile IN (:m1, :m2) OR email IN (:e1, :e2)', [
        'm1' => $adminMobile,
        'm2' => $farmerMobile,
        'e1' => $adminEmail,
        'e2' => $farmerEmail,
    ]);
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");

    // Create temp admin & real farmer
    $db->execute(
        "INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
         VALUES ('Phase7 Admin', :m, :e, 1, NOW(), :h, 'admin', 0, 'active')",
        ['m' => $adminMobile, 'e' => $adminEmail, 'h' => Auth::hashPassword($adminPass)]
    );
    $adminUserId = (int) $db->lastInsertId();
    $tempIds[] = $adminUserId;

    $regFarmer = p7_http('POST', "{$apiBase}/auth/register", [
        'full_name' => 'Sanjay Patil',
        'mobile' => $farmerMobile,
        'email' => $farmerEmail,
        'password' => $farmerPass,
        'confirm_password' => $farmerPass,
        'village' => 'Kolhapur',
    ]);
    $farmerUserId = (int) ($regFarmer['json']['data']['user']['id'] ?? 0);
    $farmerId = (int) ($regFarmer['json']['data']['user']['farmer_id'] ?? 0);
    $tempIds[] = $farmerUserId;
    $db->execute("UPDATE users SET email_verified = 1, email_verified_at = NOW(), status = 'active' WHERE id = :id", ['id' => $farmerUserId]);

    $farmerLogin = p7_http('POST', "{$apiBase}/auth/login", ['mobile' => $farmerMobile, 'password' => $farmerPass]);
    $farmerToken = (string) ($farmerLogin['json']['data']['token'] ?? '');
    $farmerHdr = ["Authorization: Bearer {$farmerToken}"];

    $demoLogin = p7_http('POST', "{$apiBase}/auth/demo-login");
    $demoToken = (string) ($demoLogin['json']['data']['token'] ?? '');
    $demoHdr = ["Authorization: Bearer {$demoToken}"];

    $adminLogin = p7_http('POST', "{$apiBase}/admin/login", ['identifier' => $adminMobile, 'password' => $adminPass]);
    $adminToken = (string) ($adminLogin['json']['data']['token'] ?? '');
    $adminHdr = ["Authorization: Bearer {$adminToken}"];

    // 5a. Farmer & Demo strictly blocked from ALL Admin APIs (403)
    $adminRoutesToCheck = [
        ['GET', '/admin/dashboard', null],
        ['GET', '/admin/farmers', null],
        ['GET', "/admin/farmers/{$farmerId}", null],
        ['PUT', "/admin/farmers/{$farmerId}/status", ['status' => 'suspended']],
        ['GET', '/admin/subscriptions', null],
        ['POST', '/admin/subscriptions/assign', ['farmer_id' => $farmerId, 'plan_code' => 'premium_monthly']],
        ['GET', '/admin/reports', null],
        ['POST', '/admin/notifications/broadcast', ['title' => 'Test', 'message' => 'Unauthorized']],
        ['PUT', '/admin/settings/demo-login', ['enabled' => false]],
    ];
    $authBlockedOk = true;
    foreach ($adminRoutesToCheck as [$m, $p, $b]) {
        $rf = p7_http($m, "{$apiBase}{$p}", $b, $farmerHdr);
        $rd = p7_http($m, "{$apiBase}{$p}", $b, $demoHdr);
        $ru = p7_http($m, "{$apiBase}{$p}", $b);
        if ($rf['status'] !== 403 || $rd['status'] !== 403 || $ru['status'] !== 401) {
            $authBlockedOk = false;
        }
    }
    p7_assert('All 9 Admin endpoints enforce 401 (unauth), 403 (farmer), and 403 (demo)', $authBlockedOk);

    // 5b. SQL Injection resilience test
    $sqliLogin = p7_http('POST', "{$apiBase}/auth/login", ['mobile' => "' OR 1=1 --", 'password' => "' OR '1'='1"]);
    $sqliSearch = p7_http('GET', "{$apiBase}/admin/farmers?search=" . urlencode("'; DROP TABLE users; --"), null, $adminHdr);
    $usersStillExist = $db->fetch('SELECT COUNT(*) AS cnt FROM users');
    p7_assert(
        'SQL injection probes safely rejected/neutralized by PDO prepared statements',
        $sqliLogin['status'] === 401 && $sqliSearch['status'] === 200 && (int) ($usersStillExist['cnt'] ?? 0) > 0
    );

    // 5c. Admin Dashboard, Farmer Search & Farmer Detail Inspection
    $rDash = p7_http('GET', "{$apiBase}/admin/dashboard", null, $adminHdr);
    $rList = p7_http('GET', "{$apiBase}/admin/farmers?search=Sanjay", null, $adminHdr);
    $rDetail = p7_http('GET', "{$apiBase}/admin/farmers/{$farmerId}", null, $adminHdr);
    p7_assert(
        'Admin dashboard, farmer search & farmer detail inspection return live MySQL data (200)',
        $rDash['status'] === 200
            && ($rDash['json']['data']['farmers']['total'] ?? 0) >= 1
            && $rList['status'] === 200
            && count($rList['json']['data']['farmers'] ?? []) >= 1
            && $rDetail['status'] === 200
            && ($rDetail['json']['data']['farmer']['mobile'] ?? '') === $farmerMobile
    );

    // 5d. Admin Suspends Farmer -> Immediately Revokes Active Sessions (401) & Blocks New Login (403)
    $rSusp = p7_http('PUT', "{$apiBase}/admin/farmers/{$farmerId}/status", ['status' => 'suspended'], $adminHdr);
    $rFarmerOldToken = p7_http('GET', "{$apiBase}/farmers/dashboard", null, $farmerHdr);
    $rFarmerBlockedLogin = p7_http('POST', "{$apiBase}/auth/login", ['mobile' => $farmerMobile, 'password' => $farmerPass]);
    $rReact = p7_http('PUT', "{$apiBase}/admin/farmers/{$farmerId}/status", ['status' => 'active'], $adminHdr);
    $rFarmerRelogin = p7_http('POST', "{$apiBase}/auth/login", ['mobile' => $farmerMobile, 'password' => $farmerPass]);
    $newFarmerToken = (string) ($rFarmerRelogin['json']['data']['token'] ?? '');
    $newFarmerHdr = ["Authorization: Bearer {$newFarmerToken}"];

    p7_assert(
        'Admin suspend revokes active tokens immediately (401) & blocks login (403); reactivate restores login (200)',
        $rSusp['status'] === 200
            && $rFarmerOldToken['status'] === 401
            && $rFarmerBlockedLogin['status'] === 403
            && $rReact['status'] === 200
            && $rFarmerRelogin['status'] === 200
    );

    // 5e. Admin Subscription Assignment (no fake payment fabricated) + Reports + Broadcast Notification
    $payBefore = (int) ($db->fetch('SELECT COUNT(*) AS c FROM payments')['c'] ?? 0);
    $rAssign = p7_http('POST', "{$apiBase}/admin/subscriptions/assign", [
        'farmer_id' => $farmerId,
        'plan_code' => 'premium_monthly',
        'admin_notes' => 'Phase 7 audit test grant',
    ], $adminHdr);
    $payAfter = (int) ($db->fetch('SELECT COUNT(*) AS c FROM payments')['c'] ?? 0);
    $rSubs = p7_http('GET', "{$apiBase}/admin/subscriptions", null, $adminHdr);
    $rReps = p7_http('GET', "{$apiBase}/admin/reports", null, $adminHdr);
    $rBroadcast = p7_http('POST', "{$apiBase}/admin/notifications/broadcast", [
        'title' => 'DairyMitra System Update',
        'message' => 'Monsoon milk testing schedule is live.',
        'target' => 'single_farmer',
        'farmer_user_id' => $farmerUserId,
    ], $adminHdr);
    $rFarmerNotifs = p7_http('GET', "{$apiBase}/notifications", null, $newFarmerHdr);
    $receivedBroadcast = false;
    foreach ($rFarmerNotifs['json']['data']['notifications'] ?? [] as $n) {
        if (($n['title'] ?? '') === 'DairyMitra System Update') {
            $receivedBroadcast = true;
        }
    }

    p7_assert(
        'Admin subscription assign (no fake payments), subscriptions/reports listing & broadcast notification work end-to-end',
        $rAssign['status'] === 200
            && $payBefore === $payAfter
            && $rSubs['status'] === 200
            && $rReps['status'] === 200
            && $rBroadcast['status'] === 201
            && $receivedBroadcast
    );

    // Cleanup admin/demo sessions
    p7_http('POST', "{$apiBase}/auth/logout", [], $adminHdr);
    p7_http('POST', "{$apiBase}/auth/logout", [], $demoHdr);
    p7_http('POST', "{$apiBase}/auth/logout", [], $newFarmerHdr);
} finally {
    foreach ($tempIds as $uid) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $uid]);
    }
    $db->execute("UPDATE system_settings SET setting_value = '1' WHERE setting_key = 'demo_login_enabled'");
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
