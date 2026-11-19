<?php
declare(strict_types=1);

/**
 * Phase 4 Automated Test Suite: Secure Demo Login, Read-Only Restrictions & Data Isolation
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
use DairyMitra\Middleware\DemoReadOnlyMiddleware;

$passed = 0;
$failed = 0;

function p4_assert(string $name, bool $condition, string $details = ''): void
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

echo "=== DairyMitra Phase 4: Secure Demo Login & Read-Only Access Test Suite ===\n\n";

$db = Database::getInstance();
Response::enableCaptureMode(true);

$router = new Router();
$registerRoutes = require $backendRoot . '/routes/api.php';
$registerRoutes($router);

$dispatch = static function (string $method, string $path, array $body = [], array $headers = [], array $query = []) use ($router): array {
    $req = new Request($method, $path, $query, $body, $headers);
    $router->dispatch($req);
    return Response::getLastResponse() ?? ['status' => 0, 'body' => []];
};

$realMobile = '9844411122';
$realEmail = 'phase4.realfarmer@example.com';
$realPass = 'RealFarm2026';
$adminMobile = '9844411199';
$adminEmail = 'phase4.admin@example.com';
$adminPass = 'AdminPass2026';
$tempUserIds = [];

try {
    $db->execute('DELETE FROM users WHERE mobile IN (:m1, :m2) OR email IN (:e1, :e2)', [
        'm1' => $realMobile,
        'm2' => $adminMobile,
        'e1' => $realEmail,
        'e2' => $adminEmail,
    ]);
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");
    $db->execute("UPDATE system_settings SET setting_value = '1' WHERE setting_key = 'demo_login_enabled'");

    // 1. Successful Demo Login
    $resDemo = $dispatch('POST', '/api/v1/auth/demo-login', ['device_name' => 'Phase4 Test Browser']);
    $demoToken = (string) ($resDemo['body']['data']['token'] ?? '');
    $demoFarmerId = (int) ($resDemo['body']['data']['user']['farmer_id'] ?? 0);

    $demoTokenRow = $db->fetch('SELECT id, token_hash, is_demo FROM auth_tokens WHERE token_hash = :h LIMIT 1', [
        'h' => hash('sha256', $demoToken),
    ]);
    $demoSessionRow = $demoTokenRow
        ? $db->fetch('SELECT id FROM demo_sessions WHERE auth_token_id = :tid LIMIT 1', ['tid' => $demoTokenRow['id']])
        : null;

    p4_assert(
        'POST /api/v1/auth/demo-login issues expiring hashed demo token (is_demo=1) & logs demo_sessions',
        $resDemo['status'] === 200
            && ($resDemo['body']['data']['is_demo'] ?? false) === true
            && ($resDemo['body']['data']['read_only'] ?? false) === true
            && ($resDemo['body']['data']['session_type'] ?? '') === 'demo'
            && strlen($demoToken) >= 64
            && $demoTokenRow !== null
            && (int) $demoTokenRow['is_demo'] === 1
            && $demoSessionRow !== null,
        json_encode($resDemo)
    );

    // 2. Demo account cannot log in via regular password endpoint
    $resDemoPassLogin = $dispatch('POST', '/api/v1/auth/login', [
        'mobile' => '9000000001',
        'password' => 'anything123',
    ]);
    p4_assert('Direct password login on demo mobile rejected (401)', $resDemoPassLogin['status'] === 401);

    $demoHeaders = ['Authorization' => "Bearer {$demoToken}"];

    // 3. Demo Dashboard Access
    $resDash = $dispatch('GET', '/api/v1/farmers/dashboard', [], $demoHeaders);
    p4_assert(
        'Demo dashboard loads real sample MySQL data with DEMO banner & non-zero stats',
        $resDash['status'] === 200
            && ($resDash['body']['data']['is_demo'] ?? false) === true
            && !empty($resDash['body']['data']['demo_banner'])
            && ($resDash['body']['data']['summary']['total_milk_litres'] ?? 0) > 0
            && ($resDash['body']['data']['summary']['total_expenses_inr'] ?? 0) > 0
            && !empty($resDash['body']['data']['recent_milk_records']),
        json_encode($resDash['body']['data']['summary'] ?? [])
    );

    // 4. Demo Read Views (milk, slips, expenses, reports, CSV, notifications, subscriptions)
    $resMilk = $dispatch('GET', '/api/v1/milk', [], $demoHeaders);
    $firstDemoMilkId = (int) ($resMilk['body']['data']['records'][0]['id'] ?? 0);
    $resMilkOne = $dispatch('GET', "/api/v1/milk/{$firstDemoMilkId}", [], $demoHeaders);
    $resSlips = $dispatch('GET', '/api/v1/slips', [], $demoHeaders);
    $resExpenses = $dispatch('GET', '/api/v1/expenses', [], $demoHeaders);
    $firstDemoExpenseId = (int) ($resExpenses['body']['data']['expenses'][0]['id'] ?? 0);
    $resReportDaily = $dispatch('GET', '/api/v1/reports/daily', [], $demoHeaders);
    $resReportWeekly = $dispatch('GET', '/api/v1/reports/weekly', [], $demoHeaders);
    $resReportMonthly = $dispatch('GET', '/api/v1/reports/monthly', [], $demoHeaders);
    $resReportCsv = $dispatch('GET', '/api/v1/reports/export', [], $demoHeaders);
    $resNotif = $dispatch('GET', '/api/v1/notifications', [], $demoHeaders);
    $resSubStatus = $dispatch('GET', '/api/v1/subscriptions/status', [], $demoHeaders);

    p4_assert(
        'Demo user can read milk records, slips, expenses, daily/weekly/monthly/CSV reports, notifications & subscription status',
        $resMilk['status'] === 200 && count($resMilk['body']['data']['records'] ?? []) >= 20
            && $resMilkOne['status'] === 200
            && $resSlips['status'] === 200 && count($resSlips['body']['data']['slips'] ?? []) >= 1
            && $resExpenses['status'] === 200 && count($resExpenses['body']['data']['expenses'] ?? []) >= 5
            && $resReportDaily['status'] === 200
            && $resReportWeekly['status'] === 200
            && $resReportMonthly['status'] === 200 && ($resReportMonthly['body']['data']['financials']['total_income_inr'] ?? 0) > 0
            && $resReportCsv['status'] === 200 && !empty($resReportCsv['rows'] ?? [])
            && $resNotif['status'] === 200 && count($resNotif['body']['data']['notifications'] ?? []) >= 1
            && $resSubStatus['status'] === 200
    );

    // 5. Read-Only Write Restrictions (ALL must return HTTP 403 with friendly Demo message)
    $expectedMsg = DemoReadOnlyMiddleware::DEMO_RESTRICTION_MESSAGE;
    $restrictedCalls = [
        ['POST', '/api/v1/milk', ['record_date' => date('Y-m-d'), 'session' => 'morning', 'quantity_litres' => 10, 'rate_per_litre' => 45]],
        ['PUT', "/api/v1/milk/{$firstDemoMilkId}", ['record_date' => date('Y-m-d'), 'session' => 'morning', 'quantity_litres' => 99, 'rate_per_litre' => 50]],
        ['DELETE', "/api/v1/milk/{$firstDemoMilkId}", []],
        ['POST', '/api/v1/slips/manual', ['slip_date' => date('Y-m-d'), 'session' => 'morning', 'quantity_litres' => 10, 'rate_per_litre' => 45]],
        ['POST', '/api/v1/slips/ocr', []],
        ['POST', '/api/v1/expenses', ['expense_date' => date('Y-m-d'), 'category' => 'cattle_feed', 'amount' => 500]],
        ['PUT', "/api/v1/expenses/{$firstDemoExpenseId}", ['expense_date' => date('Y-m-d'), 'category' => 'cattle_feed', 'amount' => 900]],
        ['DELETE', "/api/v1/expenses/{$firstDemoExpenseId}", []],
        ['PUT', '/api/v1/farmers/profile', ['full_name' => 'Tampered Name']],
        ['POST', '/api/v1/auth/change-email', ['new_email' => 'tamper@example.com']],
        ['POST', '/api/v1/subscriptions/orders', ['plan_code' => 'premium_monthly']],
        ['PATCH', '/api/v1/notifications/read-all', []],
    ];

    $allBlocked = true;
    $failedBlocked = [];
    foreach ($restrictedCalls as [$m, $p, $b]) {
        $r = $dispatch($m, $p, $b, $demoHeaders);
        if ($r['status'] !== 403 || ($r['body']['message'] ?? '') !== $expectedMsg) {
            $allBlocked = false;
            $failedBlocked[] = "{$m} {$p} => HTTP {$r['status']}";
        }
    }
    p4_assert(
        'All 12 restricted write/mutation endpoints return HTTP 403 with friendly demo restriction message',
        $allBlocked,
        implode('; ', $failedBlocked)
    );

    // 6. Demo user cannot access admin endpoints (403)
    $resDemoAdmin1 = $dispatch('GET', '/api/v1/admin/me', [], $demoHeaders);
    $resDemoAdmin2 = $dispatch('PUT', '/api/v1/admin/settings/demo-login', ['enabled' => false], $demoHeaders);
    p4_assert(
        'Demo token blocked from administrator APIs with 403',
        $resDemoAdmin1['status'] === 403 && $resDemoAdmin2['status'] === 403
    );

    // 7. Data Isolation + Normal Farmer Auth + Free Manual Slip vs Premium OCR
    $resRealReg = $dispatch('POST', '/api/v1/auth/register', [
        'full_name' => 'Kiran Shinde',
        'mobile' => $realMobile,
        'email' => $realEmail,
        'password' => $realPass,
        'confirm_password' => $realPass,
    ]);
    $realUserId = (int) ($resRealReg['body']['data']['user']['id'] ?? 0);
    $tempUserIds[] = $realUserId;

    $db->execute("UPDATE users SET email_verified = 1, email_verified_at = NOW(), status = 'active' WHERE id = :id", ['id' => $realUserId]);
    $resRealLogin = $dispatch('POST', '/api/v1/auth/login', ['mobile' => $realMobile, 'password' => $realPass]);
    $realToken = (string) ($resRealLogin['body']['data']['token'] ?? '');
    $realHeaders = ['Authorization' => "Bearer {$realToken}"];

    // Real farmer can add milk, create FREE manual slip, and add expense
    $resRealMilk = $dispatch('POST', '/api/v1/milk', [
        'record_date' => date('Y-m-d'),
        'session' => 'morning',
        'quantity_litres' => 15.5,
        'fat_percentage' => 4.8,
        'snf_percentage' => 8.6,
        'rate_per_litre' => 48.0,
        'notes' => 'Real farmer confidential entry',
    ], $realHeaders);
    $realMilkId = (int) ($resRealMilk['body']['data']['record']['id'] ?? 0);

    $resRealSlip = $dispatch('POST', '/api/v1/slips/manual', [
        'slip_date' => date('Y-m-d'),
        'session' => 'evening',
        'quantity_litres' => 12.0,
        'rate_per_litre' => 50.0,
    ], $realHeaders);

    $resRealOcrFree = $dispatch('POST', '/api/v1/slips/ocr', [], $realHeaders);

    $resRealExp = $dispatch('POST', '/api/v1/expenses', [
        'expense_date' => date('Y-m-d'),
        'category' => 'cattle_feed',
        'amount' => 1200,
        'description' => 'Private farmer expense',
    ], $realHeaders);
    $realExpId = (int) ($resRealExp['body']['data']['expense']['id'] ?? 0);

    p4_assert(
        'Normal farmer login, milk CRUD, FREE manual slip work (201) while OCR stays PREMIUM-only (403)',
        $resRealLogin['status'] === 200
            && $resRealMilk['status'] === 201 && ($resRealMilk['body']['data']['record']['total_amount'] ?? 0) == 744.0
            && $resRealSlip['status'] === 201
            && $resRealOcrFree['status'] === 403 && ($resRealOcrFree['body']['errors']['subscription'] ?? '') === 'premium_required'
            && $resRealExp['status'] === 201
    );

    // Cross-farmer isolation checks
    $demoReadsRealMilk = $dispatch('GET', "/api/v1/milk/{$realMilkId}", [], $demoHeaders);
    $demoReadsRealExp = $dispatch('GET', "/api/v1/expenses/{$realExpId}", [], $demoHeaders);
    $realReadsDemoMilk = $dispatch('GET', "/api/v1/milk/{$firstDemoMilkId}", [], $realHeaders);
    $realMilkList = $dispatch('GET', '/api/v1/milk', [], $realHeaders);
    $realOnlyOwnRecords = true;
    foreach ($realMilkList['body']['data']['records'] ?? [] as $row) {
        if ((int) $row['farmer_id'] === $demoFarmerId) {
            $realOnlyOwnRecords = false;
        }
    }

    p4_assert(
        'Strict data isolation: demo cannot view real farmer records (404), real farmer cannot see demo records (404)',
        $demoReadsRealMilk['status'] === 404
            && $demoReadsRealExp['status'] === 404
            && $realReadsDemoMilk['status'] === 404
            && $realOnlyOwnRecords
    );

    // 8. Demo Token Expiry Test
    $expDemoRes = $dispatch('POST', '/api/v1/auth/demo-login', ['device_name' => 'Expiring Demo']);
    $expDemoToken = (string) ($expDemoRes['body']['data']['token'] ?? '');
    $db->execute('UPDATE auth_tokens SET expires_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE token_hash = :h', [
        'h' => hash('sha256', $expDemoToken),
    ]);
    $resExpiredDemo = $dispatch('GET', '/api/v1/farmers/dashboard', [], ['Authorization' => "Bearer {$expDemoToken}"]);
    p4_assert('Expired demo token rejected with 401', $resExpiredDemo['status'] === 401);

    // 9. Admin Disabling & Re-enabling Demo Access
    $db->execute(
        "INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
         VALUES ('Phase4 Admin', :m, :e, 1, NOW(), :h, 'admin', 0, 'active')",
        ['m' => $adminMobile, 'e' => $adminEmail, 'h' => Auth::hashPassword($adminPass)]
    );
    $adminId = (int) $db->lastInsertId();
    $tempUserIds[] = $adminId;

    $resAdminLogin = $dispatch('POST', '/api/v1/auth/login', [
        'mobile' => $adminMobile,
        'password' => $adminPass,
        'portal' => 'admin',
    ]);
    $adminHeaders = ['Authorization' => 'Bearer ' . ($resAdminLogin['body']['data']['token'] ?? '')];

    $resDisableDemo = $dispatch('PUT', '/api/v1/admin/settings/demo-login', ['enabled' => false], $adminHeaders);
    $resOldDemoRevoked = $dispatch('GET', '/api/v1/farmers/dashboard', [], $demoHeaders);
    $resDemoBlockedWhenDisabled = $dispatch('POST', '/api/v1/auth/demo-login');
    $resReenableDemo = $dispatch('PUT', '/api/v1/admin/settings/demo-login', ['enabled' => true], $adminHeaders);
    $resDemoAfterEnable = $dispatch('POST', '/api/v1/auth/demo-login');

    p4_assert(
        'Admin can disable demo access (revokes active demo tokens -> 401, blocks new demo login -> 403) and re-enable (200)',
        $resDisableDemo['status'] === 200
            && $resOldDemoRevoked['status'] === 401
            && $resDemoBlockedWhenDisabled['status'] === 403
            && ($resDemoBlockedWhenDisabled['body']['errors']['demo_login'] ?? '') === 'disabled'
            && $resReenableDemo['status'] === 200
            && $resDemoAfterEnable['status'] === 200
    );

    // 10. Demo Login Rate Limiting
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_demo:%'");
    $hit429 = false;
    for ($i = 0; $i < 15; $i++) {
        $r = $dispatch('POST', '/api/v1/auth/demo-login');
        if ($r['status'] === 429) {
            $hit429 = true;
            break;
        }
    }
    p4_assert('Demo login endpoint enforces rate limiting (429 Too Many Requests)', $hit429);
} finally {
    foreach ($tempUserIds as $uid) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $uid]);
    }
    // Keep demo_login_enabled = 1 and clean temporary test tokens/rate limits
    $db->execute("UPDATE system_settings SET setting_value = '1' WHERE setting_key = 'demo_login_enabled'");
    $db->execute("DELETE FROM auth_tokens WHERE is_demo = 1");
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
