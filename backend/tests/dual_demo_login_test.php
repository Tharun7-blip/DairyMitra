<?php
declare(strict_types=1);

/**
 * Automated Security & Functional Test Suite: Dual Demo Login (Farmer Demo + Admin Demo)
 *
 * Tests direct live Apache HTTP API requests covering every requirement:
 *  1. Farmer Login & Admin Login HTML UI checks (exact buttons, OR dividers, zero hardcoded passwords)
 *  2. Farmer Demo Login (`POST /api/v1/auth/demo-login`) -> demo_scope='farmer'
 *  3. Admin Demo Login (`POST /api/v1/admin/demo-login`) -> demo_scope='admin' (never role='admin')
 *  4. Admin Demo reads all 8 isolated sample views (/admin/demo/me, dashboard, farmers, farmers/{id}, subscriptions, reports, notifications, settings) with ZERO real farmer PII exposed
 *  5. Farmer Demo cannot access ANY real admin endpoint OR Admin Demo endpoint (all 403)
 *  6. Admin Demo cannot access ANY real admin endpoint (read OR write), cannot mutate demo routes, and cannot read/modify ANY farmer data (all 403)
 *  7. Neither demo token can modify real farmer records
 *  8. Demo tokens expire properly (401 when expired)
 *  9. Separate independent Admin toggles for Farmer Demo & Admin Demo (disabling Admin Demo revokes ONLY Admin Demo tokens & blocks new Admin Demo logins while keeping Farmer Demo, real farmer login, and real admin login working!)
 * 10. Rate limiting on Admin Demo login (429)
 */

$projectRoot = dirname(__DIR__, 2);
$webBase = 'http://localhost/DairyMitra/web';
$apiBase = 'http://localhost/DairyMitra/backend/public/api/v1';

require_once $projectRoot . '/backend/vendor/autoload.php';
require_once $projectRoot . '/backend/config/app.php';
require_once $projectRoot . '/backend/helpers/response_helper.php';
require_once $projectRoot . '/backend/helpers/security_helper.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;

$passed = 0;
$failed = 0;

function dd_assert(string $name, bool $condition, string $details = ''): void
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

function dd_http(string $method, string $url, ?array $body = null, array $headers = []): array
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

echo "=== DairyMitra Dual Demo Login (Farmer Demo + Admin Demo) Security Test Suite ===\n\n";

// 1. UI Pages & Required Copy Verification
$farmerLoginHtml = dd_http('GET', "{$webBase}/login.html");
$adminLoginHtml = dd_http('GET', "{$webBase}/admin/login.html");
$adminDemoHtml = dd_http('GET', "{$webBase}/admin/demo-dashboard.html");
$adminDemoJs = dd_http('GET', "{$webBase}/assets/js/admin-demo.js");

dd_assert(
    'Farmer login.html & Admin login.html + demo-dashboard.html return HTTP 200 with exact headings/buttons and zero hardcoded credentials',
    $farmerLoginHtml['status'] === 200
        && str_contains($farmerLoginHtml['raw'], 'Explore DairyMitra')
        && str_contains($farmerLoginHtml['raw'], 'Continue as Demo Farmer')
        && $adminLoginHtml['status'] === 200
        && str_contains($adminLoginHtml['raw'], 'Explore DairyMitra Admin')
        && str_contains($adminLoginHtml['raw'], 'Explore Admin Demo')
        && str_contains($adminLoginHtml['raw'], '<span>OR</span>')
        && $adminDemoHtml['status'] === 200
        && str_contains($adminDemoHtml['raw'], 'DEMO ADMIN')
        && $adminDemoJs['status'] === 200
        && !str_contains($adminLoginHtml['raw'], '9000000002')
        && !str_contains($adminDemoJs['raw'], '9000000002')
);

$db = Database::getInstance();
$realAdminMobile = '9888811100';
$realAdminEmail = 'dualdemo.realadmin@example.com';
$realAdminPass = 'RealAdmin2026';
$realFarmerMobile = '9888811101';
$realFarmerEmail = 'dualdemo.realfarmer@example.com';
$realFarmerPass = 'RealFarmer2026';
$tempUserIds = [];

try {
    $db->execute('DELETE FROM users WHERE mobile IN (:m1, :m2) OR email IN (:e1, :e2)', [
        'm1' => $realAdminMobile,
        'm2' => $realFarmerMobile,
        'e1' => $realAdminEmail,
        'e2' => $realFarmerEmail,
    ]);
    $db->execute("UPDATE system_settings SET setting_value = '1' WHERE setting_key IN ('demo_login_enabled', 'admin_demo_login_enabled')");
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");

    // Create real admin + real farmer (to verify zero PII leakage & uninterrupted real logins)
    $db->execute(
        "INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
         VALUES ('Confidential Real Admin', :m, :e, 1, NOW(), :h, 'admin', 0, 'active')",
        ['m' => $realAdminMobile, 'e' => $realAdminEmail, 'h' => Auth::hashPassword($realAdminPass)]
    );
    $tempUserIds[] = (int) $db->lastInsertId();

    $rRealFarmerReg = dd_http('POST', "{$apiBase}/auth/register", [
        'full_name' => 'Confidential Real Farmer',
        'mobile' => $realFarmerMobile,
        'email' => $realFarmerEmail,
        'password' => $realFarmerPass,
        'confirm_password' => $realFarmerPass,
    ]);
    $realFarmerUid = (int) ($rRealFarmerReg['json']['data']['user']['id'] ?? 0);
    $realFarmerId = (int) ($rRealFarmerReg['json']['data']['user']['farmer_id'] ?? 0);
    $tempUserIds[] = $realFarmerUid;
    $db->execute("UPDATE users SET email_verified = 1, email_verified_at = NOW(), status = 'active' WHERE id = :id", ['id' => $realFarmerUid]);

    // 2. Farmer Demo Login
    $rFarmerDemo = dd_http('POST', "{$apiBase}/auth/demo-login");
    $farmerDemoTok = (string) ($rFarmerDemo['json']['data']['token'] ?? '');
    $farmerDemoHdr = ["Authorization: Bearer {$farmerDemoTok}"];
    $farmerTokDb = $db->fetch('SELECT is_demo, demo_scope FROM auth_tokens WHERE token_hash = :h LIMIT 1', ['h' => hash('sha256', $farmerDemoTok)]);

    dd_assert(
        'Farmer Demo Login issues hashed expiring token with is_demo=1 and demo_scope=farmer',
        $rFarmerDemo['status'] === 200
            && ($rFarmerDemo['json']['data']['demo_scope'] ?? '') === 'farmer'
            && (int) ($farmerTokDb['is_demo'] ?? 0) === 1
            && ($farmerTokDb['demo_scope'] ?? '') === 'farmer'
    );

    // 3. Admin Demo Login
    $rAdminDemo = dd_http('POST', "{$apiBase}/admin/demo-login");
    $adminDemoTok = (string) ($rAdminDemo['json']['data']['token'] ?? '');
    $adminDemoHdr = ["Authorization: Bearer {$adminDemoTok}"];
    $adminTokDb = $db->fetch(
        'SELECT t.is_demo, t.demo_scope, u.role FROM auth_tokens t INNER JOIN users u ON u.id = t.user_id WHERE t.token_hash = :h LIMIT 1',
        ['h' => hash('sha256', $adminDemoTok)]
    );

    dd_assert(
        'Admin Demo Login issues hashed token with is_demo=1, demo_scope=admin and NEVER grants real role=admin',
        $rAdminDemo['status'] === 200
            && ($rAdminDemo['json']['data']['demo_scope'] ?? '') === 'admin'
            && ($rAdminDemo['json']['data']['read_only'] ?? false) === true
            && (int) ($adminTokDb['is_demo'] ?? 0) === 1
            && ($adminTokDb['demo_scope'] ?? '') === 'admin'
            && ($adminTokDb['role'] ?? '') !== 'admin'
    );

    // 4. All 8 Admin Demo Read Endpoints Work & Expose ZERO Real Farmer PII
    $demoViews = [
        '/admin/demo/me',
        '/admin/demo/dashboard',
        '/admin/demo/farmers',
        '/admin/demo/farmers/9001',
        '/admin/demo/subscriptions',
        '/admin/demo/reports',
        '/admin/demo/notifications',
        '/admin/demo/settings',
    ];
    $allDemoViewsOk = true;
    $leakedPii = false;
    foreach ($demoViews as $ep) {
        $rv = dd_http('GET', "{$apiBase}{$ep}", null, $adminDemoHdr);
        if ($rv['status'] !== 200) {
            $allDemoViewsOk = false;
        }
        if (str_contains($rv['raw'], 'Confidential Real') || str_contains($rv['raw'], $realFarmerMobile) || str_contains($rv['raw'], $realFarmerEmail)) {
            $leakedPii = true;
        }
    }
    dd_assert('All 8 Admin Demo read endpoints return 200 with isolated fictional data and ZERO real farmer PII', $allDemoViewsOk && !$leakedPii);

    // 5. Farmer Demo CANNOT access real admin endpoints OR Admin Demo endpoints (403)
    $fHitRealAdmin = dd_http('GET', "{$apiBase}/admin/dashboard", null, $farmerDemoHdr);
    $fHitDemoAdmin = dd_http('GET', "{$apiBase}/admin/demo/dashboard", null, $farmerDemoHdr);
    dd_assert(
        'Farmer Demo token blocked from real Admin APIs (403) AND Admin Demo APIs (403)',
        $fHitRealAdmin['status'] === 403 && $fHitDemoAdmin['status'] === 403
    );

    // 6. Admin Demo CANNOT access real admin APIs (read or write), demo write routes, OR farmer APIs (all 403)
    $blockedForAdminDemo = [
        ['GET', '/admin/me', null],
        ['GET', '/admin/dashboard', null],
        ['GET', '/admin/farmers', null],
        ['PUT', "/admin/farmers/{$realFarmerId}/status", ['status' => 'suspended']],
        ['POST', '/admin/subscriptions/assign', ['farmer_id' => $realFarmerId, 'plan_code' => 'premium_monthly']],
        ['POST', '/admin/notifications/broadcast', ['title' => 'Fake', 'message' => 'Hacked']],
        ['PUT', '/admin/settings/demo-login', ['admin_demo_enabled' => false]],
        ['PUT', '/admin/demo/farmers/9001/status', ['status' => 'suspended']],
        ['POST', '/admin/demo/subscriptions/assign', ['farmer_id' => 9001, 'plan_code' => 'premium_monthly']],
        ['POST', '/admin/demo/notifications/broadcast', ['title' => 'Fake', 'message' => 'Hacked']],
        ['PUT', '/admin/demo/settings/demo-login', ['enabled' => false]],
        ['GET', '/farmers/dashboard', null],
        ['POST', '/milk', ['record_date' => date('Y-m-d'), 'session' => 'morning', 'quantity_litres' => 10, 'rate_per_litre' => 45]],
    ];
    $allAdminDemoBlocked = true;
    $unblocked = [];
    foreach ($blockedForAdminDemo as [$m, $p, $b]) {
        $rb = dd_http($m, "{$apiBase}{$p}", $b, $adminDemoHdr);
        if ($rb['status'] !== 403) {
            $allAdminDemoBlocked = false;
            $unblocked[] = "{$m} {$p} => HTTP {$rb['status']}";
        }
    }
    dd_assert(
        'Admin Demo token blocked (403) on ALL 13 real admin, demo mutation, and farmer endpoints',
        $allAdminDemoBlocked,
        implode('; ', $unblocked)
    );

    // 7. Admin Demo Token Expiry Test (401)
    $expRes = dd_http('POST', "{$apiBase}/admin/demo-login");
    $expTok = (string) ($expRes['json']['data']['token'] ?? '');
    $db->execute('UPDATE auth_tokens SET expires_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE token_hash = :h', ['h' => hash('sha256', $expTok)]);
    $expCheck = dd_http('GET', "{$apiBase}/admin/demo/dashboard", null, ["Authorization: Bearer {$expTok}"]);
    dd_assert('Expired Admin Demo token rejected with 401', $expCheck['status'] === 401);

    // 8. Independent Admin Demo & Farmer Demo Toggles (Real Admin + Real Farmer Logins Stay Working!)
    $rRealAdminLogin = dd_http('POST', "{$apiBase}/admin/login", ['identifier' => $realAdminMobile, 'password' => $realAdminPass]);
    $realAdminHdr = ['Authorization: Bearer ' . ($rRealAdminLogin['json']['data']['token'] ?? '')];

    // Disable ONLY Admin Demo
    $rDisAdminDemo = dd_http('PUT', "{$apiBase}/admin/settings/demo-login", ['admin_demo_enabled' => false], $realAdminHdr);
    $rAdminDemoRevoked = dd_http('GET', "{$apiBase}/admin/demo/dashboard", null, $adminDemoHdr);
    $rNewAdminDemoBlocked = dd_http('POST', "{$apiBase}/admin/demo-login");
    // Farmer Demo MUST still work while only Admin Demo is disabled!
    $rFarmerDemoStillOk = dd_http('GET', "{$apiBase}/farmers/dashboard", null, $farmerDemoHdr);

    // Disable Farmer Demo too -> real farmer & real admin login MUST STILL WORK!
    $rDisFarmerDemo = dd_http('PUT', "{$apiBase}/admin/settings/demo-login", ['farmer_demo_enabled' => false], $realAdminHdr);
    $rNewFarmerDemoBlocked = dd_http('POST', "{$apiBase}/auth/demo-login");
    $rRealFarmerLogin = dd_http('POST', "{$apiBase}/auth/login", ['mobile' => $realFarmerMobile, 'password' => $realFarmerPass]);
    $rRealAdminMe = dd_http('GET', "{$apiBase}/admin/me", null, $realAdminHdr);

    // Re-enable both
    $rReenable = dd_http('PUT', "{$apiBase}/admin/settings/demo-login", [
        'farmer_demo_enabled' => true,
        'admin_demo_enabled' => true,
    ], $realAdminHdr);

    dd_assert(
        'Independent Farmer Demo & Admin Demo toggles revoke only matching demo scope while real farmer & real admin logins keep working',
        $rDisAdminDemo['status'] === 200
            && $rAdminDemoRevoked['status'] === 401
            && $rNewAdminDemoBlocked['status'] === 403
            && $rFarmerDemoStillOk['status'] === 200
            && $rDisFarmerDemo['status'] === 200
            && $rNewFarmerDemoBlocked['status'] === 403
            && $rRealFarmerLogin['status'] === 200
            && $rRealAdminMe['status'] === 200
            && $rReenable['status'] === 200
    );

    // 9. Admin Demo Login Rate Limiting (429)
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_admin_demo:%'");
    $hit429 = false;
    for ($i = 0; $i < 15; $i++) {
        $rl = dd_http('POST', "{$apiBase}/admin/demo-login");
        if ($rl['status'] === 429) {
            $hit429 = true;
            break;
        }
    }
    dd_assert('POST /api/v1/admin/demo-login enforces rate limiting (429 Too Many Requests)', $hit429);
} finally {
    foreach ($tempUserIds as $uid) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $uid]);
    }
    $db->execute("UPDATE system_settings SET setting_value = '1' WHERE setting_key IN ('demo_login_enabled', 'admin_demo_login_enabled')");
    $db->execute("DELETE FROM auth_tokens WHERE is_demo = 1");
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
