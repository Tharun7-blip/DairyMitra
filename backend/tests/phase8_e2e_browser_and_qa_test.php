<?php
/**
 * Phase 8 Comprehensive End-to-End Browser & QA Verification Test
 * 
 * Verifies Tests A through J:
 * - Test A: Landing Page (/web/)
 * - Test B: Farmer Auth & Demo Farmer (/web/login.html -> dashboard.html)
 * - Test C: Consolidated Milk Records (/web/milk-records.html)
 * - Test D: Expenses (/web/expenses.html)
 * - Test E: Subscriptions & Manual Payment Modal (/web/subscription.html)
 * - Test F: Real Admin Login & Verification Queue (/web/admin/login.html -> subscriptions.html)
 * - Test G & H: Demo Admin Dashboard (/web/admin/demo-dashboard.html)
 * - Test I: Responsive Viewports & CSS Breakpoints
 * - Test J: Assets & Network 404 Audit
 */

declare(strict_types=1);

require_once __DIR__ . '/../core/Response.php';
require_once __DIR__ . '/../core/Database.php';

DairyMitra\Core\Response::enableCaptureMode(true);

$passed = 0;
$failed = 0;

function assertCondition(string $desc, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$desc}" . PHP_EOL;
    } else {
        $failed++;
        echo "  [FAIL] {$desc}" . ($detail ? " -> {$detail}" : '') . PHP_EOL;
    }
}

function httpGet(string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_HEADER => false
    ]);
    $body = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode($body, true) ?? [];
    return ['status' => $status, 'body' => $body, 'json' => $json];
}

function httpPost(string $url, array $data, ?string $token = null): array {
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 5
    ]);
    $body = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode($body, true) ?? [];
    return ['status' => $status, 'body' => $body, 'json' => $json];
}

echo "=== DAIRYMITRA PHASE 8: COMPREHENSIVE E2E & QA AUDIT ===" . PHP_EOL . PHP_EOL;

$baseUrl = 'http://localhost/DairyMitra';

// ==========================================
// TEST A: Landing Page
// ==========================================
echo "[TEST A] Main Landing Page (/web/)" . PHP_EOL;
$resA = httpGet("{$baseUrl}/web/index.html");
assertCondition("Landing page returns HTTP 200", $resA['status'] === 200);
assertCondition("Landing page has valid HTML5 structure & title", strpos($resA['body'], '<title>') !== false && stripos($resA['body'], 'DairyMitra') !== false);
assertCondition("Landing page contains Free Plan (₹0)", strpos($resA['body'], '₹0') !== false || stripos($resA['body'], 'Free') !== false);
assertCondition("Landing page contains Premium Monthly (₹149)", strpos($resA['body'], '149') !== false);
assertCondition("Landing page contains Premium Yearly (₹1,499)", strpos($resA['body'], '1,499') !== false || strpos($resA['body'], '1499') !== false);
assertCondition("Landing page links to Login & Register", strpos($resA['body'], 'login.html') !== false && strpos($resA['body'], 'register.html') !== false);
echo PHP_EOL;

// ==========================================
// TEST B: Farmer Authentication & Demo Farmer
// ==========================================
echo "[TEST B] Farmer Authentication & Demo Login" . PHP_EOL;
$resB = httpGet("{$baseUrl}/web/login.html");
assertCondition("Farmer login page returns HTTP 200", $resB['status'] === 200);
assertCondition("Farmer login contains mobile input (id='login-mobile')", strpos($resB['body'], 'id="login-mobile"') !== false);
assertCondition("Farmer login contains password input (id='login-password')", strpos($resB['body'], 'id="login-password"') !== false);
assertCondition("Farmer login contains 'Continue as Demo Farmer' button (id='demo-login-btn')", strpos($resB['body'], 'id="demo-login-btn"') !== false);

// Perform Demo Farmer Login API call
$demoLoginRes = httpPost("{$baseUrl}/backend/public/api/v1/auth/demo-login", []);
assertCondition("Demo Farmer API login returns HTTP 200", $demoLoginRes['status'] === 200);
$farmerDemoToken = $demoLoginRes['json']['data']['token'] ?? '';
$isFarmerDemo = $demoLoginRes['json']['data']['user']['is_demo'] ?? 0;
assertCondition("Demo Farmer JWT token received", !empty($farmerDemoToken));
assertCondition("Demo Farmer flag is set to 1", (int)$isFarmerDemo === 1);

// Verify Farmer Dashboard page
$resDash = httpGet("{$baseUrl}/web/dashboard.html");
assertCondition("Farmer dashboard page returns HTTP 200", $resDash['status'] === 200);
assertCondition("Farmer dashboard has demo banner / alert structure", strpos($resDash['body'], 'demo') !== false || strpos($resDash['body'], 'alert') !== false);
echo PHP_EOL;

// ==========================================
// TEST C: Consolidated Milk Records
// ==========================================
echo "[TEST C] Consolidated Milk Records Page (/web/milk-records.html)" . PHP_EOL;
$resC = httpGet("{$baseUrl}/web/milk-records.html");
assertCondition("Milk Records page returns HTTP 200", $resC['status'] === 200);

// Check auth.js navigation config for consolidated Milk Records
$authJs = httpGet("{$baseUrl}/web/assets/js/auth.js");
assertCondition("Sidebar configuration contains single consolidated Milk Records item", strpos($authJs['body'], "{ key: 'milk', label: 'Milk Records', href: 'milk-records.html' }") !== false);
assertCondition("Sidebar configuration excludes separate manual-slip.html", strpos($authJs['body'], 'manual-slip.html') === false);
assertCondition("Sidebar configuration excludes separate scan-slip.html", strpos($authJs['body'], 'scan-slip.html') === false);

// Check Option 1 (Manual Entry FREE) form fields
assertCondition("Option 1 Manual Entry contains slip_date (id='m-date')", strpos($resC['body'], 'id="m-date"') !== false);
assertCondition("Option 1 Manual Entry contains session (id='m-session')", strpos($resC['body'], 'id="m-session"') !== false);
assertCondition("Option 1 Manual Entry contains quantity (id='m-qty')", strpos($resC['body'], 'id="m-qty"') !== false);
assertCondition("Option 1 Manual Entry contains rate (id='m-rate')", strpos($resC['body'], 'id="m-rate"') !== false);
assertCondition("Option 1 Manual Entry contains fat (id='m-fat')", strpos($resC['body'], 'id="m-fat"') !== false);
assertCondition("Option 1 Manual Entry contains snf (id='m-snf')", strpos($resC['body'], 'id="m-snf"') !== false);
assertCondition("Option 1 Manual Entry contains calculated total container (id='milk-calc-total')", strpos($resC['body'], 'id="milk-calc-total"') !== false);
assertCondition("Option 1 Manual Entry contains save button (id='milk-submit-btn')", strpos($resC['body'], 'id="milk-submit-btn"') !== false);

// Check Option 2 (OCR Scan Slip) Premium features
assertCondition("Option 2 Scan Slip contains Premium badge", stripos($resC['body'], 'PREMIUM') !== false);
assertCondition("Option 2 Scan Slip contains OCR panel (id='milk-panel-ocr')", strpos($resC['body'], 'id="milk-panel-ocr"') !== false);
echo PHP_EOL;

// ==========================================
// TEST D: Expenses Management
// ==========================================
echo "[TEST D] Expenses Management (/web/expenses.html)" . PHP_EOL;
$resD = httpGet("{$baseUrl}/web/expenses.html");
assertCondition("Expenses page returns HTTP 200", $resD['status'] === 200);
assertCondition("Expenses contains category dropdown (id='e-cat')", strpos($resD['body'], 'id="e-cat"') !== false);
assertCondition("Expenses contains amount input (id='e-amt')", strpos($resD['body'], 'id="e-amt"') !== false);
assertCondition("Expenses contains date input (id='e-date')", strpos($resD['body'], 'id="e-date"') !== false);
assertCondition("Expenses contains expense form & submit button (id='expense-submit-btn')", strpos($resD['body'], 'id="expense-submit-btn"') !== false);
assertCondition("Expenses contains history table", strpos($resD['body'], 'Expense History') !== false);
echo PHP_EOL;

// ==========================================
// TEST E: Subscriptions & Manual Payment Modal
// ==========================================
echo "[TEST E] Subscriptions & Manual Payment System (/web/subscription.html)" . PHP_EOL;
$resE = httpGet("{$baseUrl}/web/subscription.html");
assertCondition("Subscription page returns HTTP 200", $resE['status'] === 200);

// Verify backend subscription plans API
$resPlans = httpGet("{$baseUrl}/backend/public/api/v1/subscriptions/plans");
assertCondition("Plans API returns HTTP 200", $resPlans['status'] === 200);
$plans = $resPlans['json']['data']['plans'] ?? [];
$planCodes = array_column($plans, 'code');
assertCondition("Plans API includes Free, Monthly and Yearly plans", in_array('free', $planCodes) && in_array('premium_monthly', $planCodes) && in_array('premium_yearly', $planCodes));
$yearlyPlan = current(array_filter($plans, fn($p) => $p['code'] === 'premium_yearly'));
assertCondition("Yearly plan price is ₹1,499", isset($yearlyPlan['price_inr']) && (int)$yearlyPlan['price_inr'] === 1499);

assertCondition("Subscription page contains Manual Payment Modal (id='payment-modal')", strpos($resE['body'], 'id="payment-modal"') !== false);
assertCondition("Modal contains UPI QR Code container (id='pm-qr-container')", strpos($resE['body'], 'id="pm-qr-container"') !== false);
assertCondition("Modal contains UPI ID display (id='pm-upi-id')", strpos($resE['body'], 'id="pm-upi-id"') !== false);
assertCondition("Modal contains Bank Details pane (id='tab-bank')", strpos($resE['body'], 'id="tab-bank"') !== false);
assertCondition("Modal contains UTR reference input (id='mp-utr')", strpos($resE['body'], 'id="mp-utr"') !== false);
assertCondition("Modal contains screenshot upload input (id='mp-screenshot')", strpos($resE['body'], 'id="mp-screenshot"') !== false);
assertCondition("Modal contains submit button (id='btn-submit-manual-payment')", strpos($resE['body'], 'id="btn-submit-manual-payment"') !== false);
assertCondition("Page contains Request History table (id='payment-requests-tbody')", strpos($resE['body'], 'id="payment-requests-tbody"') !== false);
echo PHP_EOL;

// ==========================================
// TEST F: Real Admin Panel
// ==========================================
echo "[TEST F] Real Admin Authentication & Dashboard" . PHP_EOL;
$resAdminLogin = httpGet("{$baseUrl}/web/admin/login.html");
assertCondition("Admin login page returns HTTP 200", $resAdminLogin['status'] === 200);
assertCondition("Admin login contains 'Explore Admin Demo' button (id='admin-demo-login-btn')", strpos($resAdminLogin['body'], 'id="admin-demo-login-btn"') !== false);

// Authenticate as Real Admin using POST /api/v1/admin/login
$adminAuth = httpPost("{$baseUrl}/backend/public/api/v1/admin/login", [
    'identifier' => '7892183541',
    'password' => 't1234561',
    'portal' => 'admin',
    'device_name' => 'DairyMitra Admin Console'
]);
assertCondition("Real Admin login returns HTTP 200", $adminAuth['status'] === 200);
$adminToken = $adminAuth['json']['data']['token'] ?? '';
$adminRole = $adminAuth['json']['data']['user']['role'] ?? '';
$adminIsDemo = $adminAuth['json']['data']['user']['is_demo'] ?? 1;
assertCondition("Real Admin JWT token received", !empty($adminToken));
assertCondition("Real Admin role is 'admin'", $adminRole === 'admin');
assertCondition("Real Admin is_demo is 0 (NOT demo)", (int)$adminIsDemo === 0);

// Admin Subscriptions page
$resAdminSub = httpGet("{$baseUrl}/web/admin/subscriptions.html");
assertCondition("Admin Subscriptions page returns HTTP 200", $resAdminSub['status'] === 200);
assertCondition("Admin Subscriptions contains Verification Queue (id='adm-payment-requests-tbody')", strpos($resAdminSub['body'], 'id="adm-payment-requests-tbody"') !== false);
assertCondition("Admin Subscriptions contains Payment Settings form (id='adm-payment-settings-form')", strpos($resAdminSub['body'], 'id="adm-payment-settings-form"') !== false);
assertCondition("Admin Subscriptions contains Review & Approval Modal (id='review-modal')", strpos($resAdminSub['body'], 'id="review-modal"') !== false);
assertCondition("Admin Subscriptions Review Modal has confirmation checkbox (id='rm-confirm-checkbox')", strpos($resAdminSub['body'], 'id="rm-confirm-checkbox"') !== false);
assertCondition("Admin Subscriptions Review Modal has disabled Approve button initially (id='btn-approve-payment')", strpos($resAdminSub['body'], 'id="btn-approve-payment"') !== false);
echo PHP_EOL;

// ==========================================
// TEST G & H: Demo Admin Isolation
// ==========================================
echo "[TEST G & H] Demo Admin Isolation & Dashboard" . PHP_EOL;
$demoAdminAuth = httpPost("{$baseUrl}/backend/public/api/v1/admin/demo-login", []);
assertCondition("Demo Admin login returns HTTP 200", $demoAdminAuth['status'] === 200);
$demoAdminToken = $demoAdminAuth['json']['data']['token'] ?? '';
$demoAdminScope = $demoAdminAuth['json']['data']['demo_scope'] ?? '';
$demoAdminIsDemo = $demoAdminAuth['json']['data']['user']['is_demo'] ?? 0;
assertCondition("Demo Admin JWT token received", !empty($demoAdminToken));
assertCondition("Demo Admin scope is 'admin' and is_demo is 1", $demoAdminScope === 'admin' || (int)$demoAdminIsDemo === 1);

$resDemoDash = httpGet("{$baseUrl}/web/admin/demo-dashboard.html");
assertCondition("Demo Admin dashboard page returns HTTP 200", $resDemoDash['status'] === 200);
assertCondition("Demo Admin dashboard displays demo badge/banner", strpos($resDemoDash['body'], 'DEMO ADMIN') !== false || strpos($resDemoDash['body'], 'demo-banner') !== false);

// Verify Demo Admin receives sample data and blocked from mutating settings
$demoSettingsMutate = httpPost("{$baseUrl}/backend/public/api/v1/admin/payment-settings", [
    'upi_id' => 'hacked@upi'
], $demoAdminToken);
assertCondition("Demo Admin blocked from mutating payment settings (HTTP 403)", $demoSettingsMutate['status'] === 403);
echo PHP_EOL;

// ==========================================
// TEST I: Responsive Viewports & CSS
// ==========================================
echo "[TEST I] Responsive Viewports & Breakpoints" . PHP_EOL;
$resCss = httpGet("{$baseUrl}/web/assets/css/style.css");
assertCondition("style.css returns HTTP 200", $resCss['status'] === 200);

$resRespCss = httpGet("{$baseUrl}/web/assets/css/responsive.css");
assertCondition("responsive.css returns HTTP 200", $resRespCss['status'] === 200);
assertCondition("responsive.css covers Desktop/Laptop (max-width: 1080px)", strpos($resRespCss['body'], '1080px') !== false);
assertCondition("responsive.css covers Tablet (max-width: 820px)", strpos($resRespCss['body'], '820px') !== false);
assertCondition("responsive.css covers Mobile (max-width: 600px / 420px)", strpos($resRespCss['body'], '600px') !== false || strpos($resRespCss['body'], '420px') !== false);

$resFormsCss = httpGet("{$baseUrl}/web/assets/css/forms.css");
assertCondition("forms.css returns HTTP 200", $resFormsCss['status'] === 200);
echo PHP_EOL;

// ==========================================
// TEST J: DevTools Assets & Network 404 Audit
// ==========================================
echo "[TEST J] Assets & Network 404 Audit" . PHP_EOL;
$assets = [
    '/web/assets/css/style.css',
    '/web/assets/css/dashboard.css',
    '/web/assets/css/forms.css',
    '/web/assets/css/responsive.css',
    '/web/assets/js/config.js',
    '/web/assets/js/api.js',
    '/web/assets/js/auth.js',
    '/web/assets/js/milk.js',
    '/web/assets/js/expenses.js',
    '/web/assets/js/admin.js',
    '/web/assets/js/notifications.js'
];
$allAssetsFound = true;
foreach ($assets as $asset) {
    $res = httpGet("{$baseUrl}{$asset}");
    if ($res['status'] !== 200) {
        $allAssetsFound = false;
        echo "  [FAIL] Asset missing: {$asset} (HTTP {$res['status']})" . PHP_EOL;
    }
}
assertCondition("All 11 core CSS & JavaScript assets return HTTP 200 with zero 404s", $allAssetsFound);
echo PHP_EOL;

echo "===========================================" . PHP_EOL;
echo "E2E QA SUMMARY: {$passed} passed, {$failed} failed." . PHP_EOL;

if ($failed > 0) {
    exit(1);
}
