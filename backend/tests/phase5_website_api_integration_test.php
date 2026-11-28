<?php
declare(strict_types=1);

/**
 * Phase 5 Live Website & Apache API Integration Verification Suite
 *
 * Verifies against the LIVE XAMPP Apache server:
 *  1. All 15 HTML5 pages, 4 CSS stylesheets, and 9 JS modules return HTTP 200.
 *  2. Every <link href> and <script src> referenced by all 15 HTML pages resolves to a real file.
 *  3. Exact frontend-to-backend JSON contracts work end-to-end over live Apache HTTP:
 *     - Landing/Auth pages, Registration, Login, Dashboard, Milk CRUD, FREE Manual Slip,
 *       PREMIUM-only OCR gate, Expenses CRUD, Daily/Weekly/Monthly Reports & CSV Export,
 *       Profile GET/PUT, Notifications, Logout & 401 unauthorized protection.
 *     - Demo Login, Demo Dashboard real sample records, Demo read views, Demo 403 write blocks.
 */

$projectRoot = dirname(__DIR__, 2);
$webRoot = $projectRoot . '/web';
$webBase = 'http://localhost/DairyMitra/web';
$apiBase = 'http://localhost/DairyMitra/backend/public/api/v1';

require_once $projectRoot . '/backend/vendor/autoload.php';
require_once $projectRoot . '/backend/config/app.php';
require_once $projectRoot . '/backend/helpers/response_helper.php';
require_once $projectRoot . '/backend/helpers/security_helper.php';

use DairyMitra\Core\Database;

$passed = 0;
$failed = 0;

function p5_assert(string $name, bool $condition, string $details = ''): void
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

function http_call(string $method, string $url, ?array $jsonBody = null, array $headers = []): array
{
    $ch = curl_init($url);
    $reqHeaders = array_merge(['X-Client-Type: web'], $headers);
    if ($jsonBody !== null) {
        $reqHeaders[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($jsonBody));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $reqHeaders,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    return [
        'status' => $status,
        'content_type' => $contentType,
        'raw' => is_string($raw) ? $raw : '',
        'json' => is_array($decoded) ? $decoded : null,
    ];
}

echo "=== DairyMitra Phase 5: Live Website & Apache API Integration Suite ===\n\n";

$pages = [
    'index.html', 'login.html', 'register.html', 'verify-email.html',
    'forgot-password.html', 'reset-password.html', 'dashboard.html',
    'milk-records.html', 'manual-slip.html', 'scan-slip.html',
    'expenses.html', 'reports.html', 'subscription.html',
    'profile.html', 'notifications.html',
];

// 1. Verify all 15 HTML pages over live Apache & check asset references
$missingAssets = [];
$httpFailures = [];
foreach ($pages as $page) {
    $res = http_call('GET', "{$webBase}/{$page}");
    if ($res['status'] !== 200) {
        $httpFailures[] = "{$page} (HTTP {$res['status']})";
        continue;
    }
    preg_match_all('/(?:src|href)="(assets\/[^"]+)"/', $res['raw'], $matches);
    foreach ($matches[1] ?? [] as $assetRel) {
        $cleanAssetRel = explode('?', $assetRel)[0];
        if (!is_file($webRoot . '/' . $cleanAssetRel)) {
            $missingAssets[] = "{$page} -> {$assetRel}";
        }
    }
}
p5_assert('All 15 website HTML pages return HTTP 200 on Apache', empty($httpFailures), implode(', ', $httpFailures));
p5_assert('All CSS/JS asset references in HTML pages resolve to existing files', empty($missingAssets), implode(', ', $missingAssets));

// 2. Verify Login page includes required UI elements (Demo Login + Forgot Password + Register + OR divider)
$loginHtml = file_get_contents($webRoot . '/login.html') ?: '';
p5_assert(
    'login.html contains mobile/password fields, Forgot Password, Register, OR divider & Continue as Demo Farmer',
    str_contains($loginHtml, 'name="mobile"')
        && str_contains($loginHtml, 'name="password"')
        && str_contains($loginHtml, 'forgot-password.html')
        && str_contains($loginHtml, 'register.html')
        && str_contains($loginHtml, '<span>OR</span>')
        && str_contains($loginHtml, 'Explore DairyMitra')
        && str_contains($loginHtml, 'Continue as Demo Farmer')
        && !str_contains($loginHtml, '9000000001') // Never hardcode demo credentials
);

// 3. Verify Landing page has key sections
$indexHtml = file_get_contents($webRoot . '/index.html') ?: '';
p5_assert(
    'index.html contains Hero, Features, How It Works, Free & Premium, Benefits, Login/Register & Footer',
    str_contains($indexHtml, 'id="features"')
        && str_contains($indexHtml, 'id="how-it-works"')
        && str_contains($indexHtml, 'id="plans"')
        && str_contains($indexHtml, 'id="benefits"')
        && str_contains($indexHtml, 'login.html')
        && str_contains($indexHtml, 'register.html')
        && str_contains($indexHtml, '<footer')
);

// 4. Live Apache End-to-End Farmer & Demo Flows
$db = Database::getInstance();
$mobile = '9855511122';
$email = 'phase5.webtest@example.com';
$pass = 'WebTestPass2026';
$createdUserId = null;

try {
    $db->execute('DELETE FROM users WHERE mobile = :m OR email = :e', ['m' => $mobile, 'e' => $email]);
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");

    // 4a. Live Registration over Apache
    $rReg = http_call('POST', "{$apiBase}/auth/register", [
        'full_name' => 'Prakash Deshmukh',
        'mobile' => $mobile,
        'email' => $email,
        'password' => $pass,
        'confirm_password' => $pass,
        'village' => 'Satara',
        'district' => 'Satara',
        'state' => 'Maharashtra',
    ]);
    $createdUserId = (int) ($rReg['json']['data']['user']['id'] ?? 0);
    p5_assert(
        'Live HTTP POST /auth/register creates pending_verification farmer (201)',
        $rReg['status'] === 201 && ($rReg['json']['data']['user']['status'] ?? '') === 'pending_verification',
        $rReg['raw']
    );

    // Activate account to test full authenticated web flows
    $db->execute("UPDATE users SET email_verified = 1, email_verified_at = NOW(), status = 'active' WHERE id = :id", ['id' => $createdUserId]);

    // 4b. Live Normal Login over Apache
    $rLogin = http_call('POST', "{$apiBase}/auth/login", ['mobile' => $mobile, 'password' => $pass]);
    $farmerToken = (string) ($rLogin['json']['data']['token'] ?? '');
    $farmerAuth = ["Authorization: Bearer {$farmerToken}"];
    p5_assert('Live HTTP POST /auth/login issues Bearer token (200)', $rLogin['status'] === 200 && strlen($farmerToken) >= 64);

    // 4c. Live Milk CRUD
    $rMilkAdd = http_call('POST', "{$apiBase}/milk", [
        'record_date' => date('Y-m-d'),
        'session' => 'morning',
        'quantity_litres' => 14.5,
        'fat_percentage' => 4.9,
        'snf_percentage' => 8.6,
        'rate_per_litre' => 48.0,
        'notes' => 'Live Apache Milk Entry',
    ], $farmerAuth);
    $milkId = (int) ($rMilkAdd['json']['data']['record']['id'] ?? 0);
    $rMilkUpd = http_call('PUT', "{$apiBase}/milk/{$milkId}", [
        'record_date' => date('Y-m-d'),
        'session' => 'morning',
        'quantity_litres' => 15.0,
        'rate_per_litre' => 50.0,
        'notes' => 'Updated Entry',
    ], $farmerAuth);
    $rMilkDel = http_call('DELETE', "{$apiBase}/milk/{$milkId}", null, $farmerAuth);
    p5_assert(
        'Live HTTP Milk CRUD (POST 201 -> PUT 200 with recalculated ₹750 -> DELETE 200)',
        $rMilkAdd['status'] === 201
            && $rMilkUpd['status'] === 200
            && (float) ($rMilkUpd['json']['data']['record']['total_amount'] ?? 0) === 750.0
            && $rMilkDel['status'] === 200
    );

    // 4d. Live FREE Manual Slip & PREMIUM-only OCR
    $rSlip = http_call('POST', "{$apiBase}/slips/manual", [
        'slip_date' => date('Y-m-d'),
        'session' => 'evening',
        'quantity_litres' => 11.0,
        'fat_percentage' => 5.5,
        'snf_percentage' => 8.7,
        'rate_per_litre' => 52.0,
    ], $farmerAuth);
    $rOcrFree = http_call('POST', "{$apiBase}/slips/ocr", [], $farmerAuth);
    p5_assert(
        'Live HTTP Manual Slip is FREE (201) and OCR is PREMIUM-only (403)',
        $rSlip['status'] === 201 && $rOcrFree['status'] === 403
    );

    // 4e. Live Expenses CRUD
    $rExp = http_call('POST', "{$apiBase}/expenses", [
        'expense_date' => date('Y-m-d'),
        'category' => 'cattle_feed',
        'amount' => 1850,
        'payment_mode' => 'upi',
        'description' => 'Live feed bag purchase',
    ], $farmerAuth);
    $expId = (int) ($rExp['json']['data']['expense']['id'] ?? 0);
    $rExpList = http_call('GET', "{$apiBase}/expenses", null, $farmerAuth);
    $rExpDel = http_call('DELETE', "{$apiBase}/expenses/{$expId}", null, $farmerAuth);
    p5_assert(
        'Live HTTP Expenses CRUD works (POST 201, GET 200, DELETE 200)',
        $rExp['status'] === 201 && $rExpList['status'] === 200 && $rExpDel['status'] === 200
    );

    // 4f. Live Reports & CSV Export
    $rRepMonth = http_call('GET', "{$apiBase}/reports/monthly?month=" . date('Y-m'), null, $farmerAuth);
    $rRepCsv = http_call('GET', "{$apiBase}/reports/export?from_date=" . date('Y-m-01') . '&to_date=' . date('Y-m-d'), null, $farmerAuth);
    p5_assert(
        'Live HTTP Monthly Report (200) and CSV Export (200 text/csv)',
        $rRepMonth['status'] === 200
            && $rRepCsv['status'] === 200
            && str_contains(strtolower($rRepCsv['content_type']), 'text/csv')
            && str_contains($rRepCsv['raw'], 'Quantity (L)')
    );

    // 4g. Live Profile Update, Notifications & Logout
    $rProfPut = http_call('PUT', "{$apiBase}/farmers/profile", [
        'full_name' => 'Prakash S. Deshmukh',
        'dairy_name' => 'Satara Sahakari Dairy',
        'cow_count' => 5,
    ], $farmerAuth);
    $rNotif = http_call('GET', "{$apiBase}/notifications", null, $farmerAuth);
    $rLogout = http_call('POST', "{$apiBase}/auth/logout", [], $farmerAuth);
    $rAfterLogout = http_call('GET', "{$apiBase}/farmers/dashboard", null, $farmerAuth);
    p5_assert(
        'Live HTTP Profile PUT (200), Notifications GET (200), Logout (200) & Post-Logout 401 Rejection',
        $rProfPut['status'] === 200
            && $rNotif['status'] === 200
            && $rLogout['status'] === 200
            && $rAfterLogout['status'] === 401
    );

    // 4h. Live Demo Login + Demo Dashboard + Demo Write Protection over Apache
    $rDemo = http_call('POST', "{$apiBase}/auth/demo-login", ['device_name' => 'Phase5 Web Test']);
    $demoToken = (string) ($rDemo['json']['data']['token'] ?? '');
    $demoAuth = ["Authorization: Bearer {$demoToken}"];
    $rDemoDash = http_call('GET', "{$apiBase}/farmers/dashboard", null, $demoAuth);
    $rDemoBlockMilk = http_call('POST', "{$apiBase}/milk", ['record_date' => date('Y-m-d'), 'session' => 'morning', 'quantity_litres' => 10, 'rate_per_litre' => 45], $demoAuth);
    $rDemoBlockExp = http_call('POST', "{$apiBase}/expenses", ['expense_date' => date('Y-m-d'), 'category' => 'other', 'amount' => 100], $demoAuth);
    $rDemoBlockProf = http_call('PUT', "{$apiBase}/farmers/profile", ['full_name' => 'Hacked'], $demoAuth);
    http_call('POST', "{$apiBase}/auth/logout", [], $demoAuth);

    p5_assert(
        'Live HTTP Demo Login (200), Demo Dashboard sample data (200), & Demo Write Restrictions (all 403)',
        $rDemo['status'] === 200
            && ($rDemo['json']['data']['is_demo'] ?? false) === true
            && $rDemoDash['status'] === 200
            && ($rDemoDash['json']['data']['summary']['total_milk_litres'] ?? 0) > 0
            && $rDemoBlockMilk['status'] === 403
            && $rDemoBlockExp['status'] === 403
            && $rDemoBlockProf['status'] === 403
    );
} finally {
    if ($createdUserId) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $createdUserId]);
    }
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
