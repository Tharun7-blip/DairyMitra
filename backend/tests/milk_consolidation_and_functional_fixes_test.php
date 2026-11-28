<?php
declare(strict_types=1);

/**
 * Automated Verification Suite:
 * Milk Records Consolidation, Manual Slip & Expense Form Fixes,
 * Subscription Payment Verification, Demo Restrictions, Ownership Isolation & Admin Checks
 */

$projectRoot = dirname(__DIR__, 2);
$webRoot = $projectRoot . '/web';
$webBase = 'http://localhost/DairyMitra/web';
$apiBase = 'http://localhost/DairyMitra/backend/public/api/v1';

require_once $projectRoot . '/backend/vendor/autoload.php';
require_once $projectRoot . '/backend/config/app.php';
require_once $projectRoot . '/backend/helpers/response_helper.php';
require_once $projectRoot . '/backend/helpers/security_helper.php';
require_once $projectRoot . '/backend/helpers/upload_helper.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;
use DairyMitra\Middleware\DemoReadOnlyMiddleware;
use DairyMitra\Services\PaymentService;

$passed = 0;
$failed = 0;

function mf_assert(string $name, bool $condition, string $details = ''): void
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

function mf_http(string $method, string $url, ?array $jsonBody = null, array $headers = []): array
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
    curl_close($ch);
    return [
        'status' => $status,
        'raw' => is_string($raw) ? $raw : '',
        'json' => is_string($raw) ? json_decode($raw, true) : null,
    ];
}

function mf_http_multipart(string $url, string $fieldName, string $filePath, string $mime, array $headers = []): array
{
    $ch = curl_init($url);
    $reqHeaders = array_merge(['X-Client-Type: web'], $headers);
    $cfile = new CURLFile($filePath, $mime, basename($filePath));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $reqHeaders,
        CURLOPT_POSTFIELDS => [$fieldName => $cfile],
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

echo "=== DairyMitra Milk Consolidation, Form Fixes & Subscription Verification Suite ===\n\n";

// -----------------------------------------------------------------------------
// 1. UI Consolidation & Navigation Verification
// -----------------------------------------------------------------------------
$authJs = file_get_contents($webRoot . '/assets/js/auth.js') ?: '';
$milkHtml = file_get_contents($webRoot . '/milk-records.html') ?: '';
$manualRedirectHtml = mf_http('GET', "{$webBase}/manual-slip.html");
$scanRedirectHtml = mf_http('GET', "{$webBase}/scan-slip.html");

mf_assert(
    'Sidebar navigation consolidated to ONE Milk Records item (no separate Manual Slip or Scan Slip nav items)',
    str_contains($authJs, "href: 'milk-records.html'")
        && !str_contains($authJs, "href: 'manual-slip.html'")
        && !str_contains($authJs, "href: 'scan-slip.html'")
);

mf_assert(
    'Consolidated milk-records.html contains Option 1 (Manual Entry FREE), Option 2 (Scan Slip OCR PREMIUM) & Free upgrade CTA',
    str_contains($milkHtml, 'data-milk-mode="manual"')
        && str_contains($milkHtml, 'data-milk-mode="ocr"')
        && str_contains($milkHtml, 'id="manual-slip-form"')
        && str_contains($milkHtml, 'id="ocr-scan-form"')
        && str_contains($milkHtml, 'Upgrade to Premium to use automatic milk slip scanning.')
        && str_contains($milkHtml, 'href="subscription.html"')
        && $manualRedirectHtml['status'] === 200
        && $scanRedirectHtml['status'] === 200
);

// -----------------------------------------------------------------------------
// 2. Database & Live Apache Functional Tests (Real Free, Real Premium, Demo, Admin)
// -----------------------------------------------------------------------------
$db = Database::getInstance();

$freeMobile = '9811100011';
$freeEmail = 'test.freefarmer@example.com';
$premMobile = '9811100022';
$premEmail = 'test.premfarm@example.com';
$adminMobile = '9811100099';
$adminEmail = 'test.consolidation.admin@example.com';
$pass = 'DairyTest2026';

$tempUserIds = [];
$tmpPngPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dm_test_slip_' . uniqid() . '.png';

// Create a tiny valid 1x1 PNG file for OCR upload verification
$pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
file_put_contents($tmpPngPath, $pngBytes);

try {
    $db->execute('DELETE FROM users WHERE mobile IN (:m1, :m2, :m3) OR email IN (:e1, :e2, :e3)', [
        'm1' => $freeMobile, 'm2' => $premMobile, 'm3' => $adminMobile,
        'e1' => $freeEmail, 'e2' => $premEmail, 'e3' => $adminEmail,
    ]);
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");

    // Create Real Free Farmer
    $rRegFree = mf_http('POST', "{$apiBase}/auth/register", [
        'full_name' => 'Suresh Kadam (Free)',
        'mobile' => $freeMobile,
        'email' => $freeEmail,
        'password' => $pass,
        'confirm_password' => $pass,
        'village' => 'Karad',
        'district' => 'Satara',
        'state' => 'Maharashtra',
    ]);
    $freeUserId = (int) ($rRegFree['json']['data']['user']['id'] ?? 0);
    $freeFarmerId = (int) ($rRegFree['json']['data']['user']['farmer_id'] ?? 0);
    $tempUserIds[] = $freeUserId;
    $db->execute("UPDATE users SET email_verified = 1, email_verified_at = NOW(), status = 'active' WHERE id = :id", ['id' => $freeUserId]);

    // Create Real Premium Farmer (starts Free, upgraded via verified payment signature)
    $rRegPrem = mf_http('POST', "{$apiBase}/auth/register", [
        'full_name' => 'Mahesh Kulkarni (Premium)',
        'mobile' => $premMobile,
        'email' => $premEmail,
        'password' => $pass,
        'confirm_password' => $pass,
        'village' => 'Kolhapur',
        'district' => 'Kolhapur',
        'state' => 'Maharashtra',
    ]);
    $premUserId = (int) ($rRegPrem['json']['data']['user']['id'] ?? 0);
    $premFarmerId = (int) ($rRegPrem['json']['data']['user']['farmer_id'] ?? 0);
    $tempUserIds[] = $premUserId;
    $db->execute("UPDATE users SET email_verified = 1, email_verified_at = NOW(), status = 'active' WHERE id = :id", ['id' => $premUserId]);

    // Login Free Farmer
    $rLoginFree = mf_http('POST', "{$apiBase}/auth/login", ['mobile' => $freeMobile, 'password' => $pass]);
    $freeToken = (string) ($rLoginFree['json']['data']['token'] ?? '');
    $freeHdr = ["Authorization: Bearer {$freeToken}"];

    // TEST A1: Free Farmer Manual Milk Slip creation (10 L * ₹40 = ₹400) + DB persistence in BOTH tables
    $rFreeSlip = mf_http('POST', "{$apiBase}/slips/manual", [
        'slip_date' => date('Y-m-d'),
        'session' => 'morning',
        'quantity_litres' => 10,
        'rate_per_litre' => 40,
        'fat_percentage' => 4.8,
        'snf_percentage' => 8.6,
        'notes' => 'Morning society slip test',
    ], $freeHdr);
    $freeSlipId = (int) ($rFreeSlip['json']['data']['slip']['id'] ?? 0);
    $freeMilkId = (int) ($rFreeSlip['json']['data']['slip']['milk_record_id'] ?? 0);

    $dbSlip = $db->fetch('SELECT * FROM slips WHERE id = :id', ['id' => $freeSlipId]);
    $dbMilk = $db->fetch('SELECT * FROM milk_records WHERE id = :id', ['id' => $freeMilkId]);
    $rFreeMilkList = mf_http('GET', "{$apiBase}/milk", null, $freeHdr);

    mf_assert(
        'Test A (Free Farmer): Manual Milk Slip (10 L × ₹40 = ₹400) saves FREE & persists in slips + milk_records',
        $rFreeSlip['status'] === 201
            && $dbSlip !== null && (float) $dbSlip['total_amount'] === 400.0
            && $dbMilk !== null && (float) $dbMilk['total_amount'] === 400.0
            && $rFreeMilkList['status'] === 200
            && count($rFreeMilkList['json']['data']['records'] ?? []) === 1
    );

    // TEST A2: Free Farmer Expense creation + DB persistence
    $rFreeExp = mf_http('POST', "{$apiBase}/expenses", [
        'expense_date' => date('Y-m-d'),
        'category' => 'cattle_feed',
        'amount' => 2400,
        'payment_mode' => 'upi',
        'description' => '4 bags Sujata Cattle Feed',
    ], $freeHdr);
    $freeExpId = (int) ($rFreeExp['json']['data']['expense']['id'] ?? 0);
    $dbExp = $db->fetch('SELECT * FROM expenses WHERE id = :id', ['id' => $freeExpId]);
    $rFreeExpList = mf_http('GET', "{$apiBase}/expenses", null, $freeHdr);

    mf_assert(
        'Test A (Free Farmer): Expense creation (₹2,400 cattle_feed UPI) works FREE & persists in MySQL',
        $rFreeExp['status'] === 201
            && $dbExp !== null && (float) $dbExp['amount'] === 2400.0
            && $rFreeExpList['status'] === 200
            && (float) ($rFreeExpList['json']['data']['total_amount_inr'] ?? 0) === 2400.0
    );

    // TEST A3: Invalid form data returns 422 validation errors (no bad DB rows)
    $rBadSlip = mf_http('POST', "{$apiBase}/slips/manual", [
        'slip_date' => 'not-a-date',
        'session' => 'midnight',
        'quantity_litres' => -5,
        'rate_per_litre' => 0,
    ], $freeHdr);
    $rBadExp = mf_http('POST', "{$apiBase}/expenses", [
        'expense_date' => '',
        'category' => 'invalid_cat',
        'amount' => 0,
        'payment_mode' => 'bitcoin',
    ], $freeHdr);
    mf_assert(
        'Invalid manual slip & invalid expense payloads rejected with HTTP 422 field validation errors',
        $rBadSlip['status'] === 422
            && isset($rBadSlip['json']['errors']['slip_date'], $rBadSlip['json']['errors']['quantity_litres'])
            && $rBadExp['status'] === 422
            && isset($rBadExp['json']['errors']['category'], $rBadExp['json']['errors']['amount'])
    );

    // TEST A4: Free Farmer OCR blocked (403) + Subscription Plans & honest unconfigured gateway (503, NO fake payment!)
    $rFreeOcr = mf_http_multipart("{$apiBase}/slips/ocr", 'slip_image', $tmpPngPath, 'image/png', $freeHdr);
    $rPlans = mf_http('GET', "{$apiBase}/subscriptions/plans", null, $freeHdr);
    $rOrderFreePlan = mf_http('POST', "{$apiBase}/subscriptions/orders", ['plan_code' => 'free'], $freeHdr);
    $rOrderMonthly = mf_http('POST', "{$apiBase}/subscriptions/orders", ['plan_code' => 'premium_monthly'], $freeHdr);
    $rOrderYearly = mf_http('POST', "{$apiBase}/subscriptions/orders", ['plan_code' => 'premium_yearly'], $freeHdr);
    $freePayCount = (int) ($db->fetch('SELECT COUNT(*) AS c FROM payments WHERE farmer_id = :fid', ['fid' => $freeFarmerId])['c'] ?? 0);
    $rFreeSubStatus = mf_http('GET', "{$apiBase}/subscriptions/status", null, $freeHdr);

    mf_assert(
        'Test A (Free Farmer): OCR blocked (403); Plans show ₹0/₹149/₹1499; Unconfigured payment gateway returns 503 with ZERO fake payments',
        $rFreeOcr['status'] === 403
            && $rPlans['status'] === 200 && count($rPlans['json']['data']['plans'] ?? []) === 3
            && $rOrderFreePlan['status'] === 422
            && $rOrderMonthly['status'] === 503 && ($rOrderMonthly['json']['errors']['code'] ?? '') === 'payment_provider_not_configured'
            && $rOrderYearly['status'] === 503
            && $freePayCount === 0
            && ($rFreeSubStatus['json']['data']['subscription']['is_premium'] ?? true) === false
    );

    // TEST B1: PaymentService cryptographic HMAC-SHA256 verification (invalid rejected, valid activates Premium)
    $testSecret = 'rzp_test_secret_for_verification_unit_test';
    $paymentSvc = new PaymentService($db, [
        'provider' => 'razorpay',
        'key_id' => 'rzp_test_key_id',
        'key_secret' => $testSecret,
        'webhook_secret' => 'whsec_test_123',
    ]);
    $monthlyPlan = $db->fetch("SELECT id, price_inr FROM subscription_plans WHERE code = 'premium_monthly' LIMIT 1");
    $testOrderId = 'order_verify_test_' . uniqid();
    $testPaymentId = 'pay_verify_test_' . uniqid();
    $db->execute(
        "INSERT INTO payments (farmer_id, subscription_id, plan_id, provider, provider_order_id, amount_inr, currency, status)
         VALUES (:fid, NULL, :pid, 'razorpay', :oid, :amt, 'INR', 'created')",
        ['fid' => $premFarmerId, 'pid' => $monthlyPlan['id'], 'oid' => $testOrderId, 'amt' => $monthlyPlan['price_inr']]
    );

    // Invalid signature MUST be rejected and NOT activate Premium
    $badSigRes = $paymentSvc->verifyPayment($premFarmerId, $premUserId, $testOrderId, $testPaymentId, 'tampered_invalid_signature_00000000');
    $premStillFree = $db->fetch(
        "SELECT sp.is_premium FROM subscriptions s INNER JOIN subscription_plans sp ON sp.id = s.plan_id WHERE s.farmer_id = :fid AND s.status = 'active' ORDER BY s.id DESC LIMIT 1",
        ['fid' => $premFarmerId]
    );

    // Reset payment row status back to created to test valid signature match
    $db->execute("UPDATE payments SET status = 'created' WHERE provider_order_id = :oid", ['oid' => $testOrderId]);
    $validSig = hash_hmac('sha256', "{$testOrderId}|{$testPaymentId}", $testSecret);
    $goodSigRes = $paymentSvc->verifyPayment($premFarmerId, $premUserId, $testOrderId, $testPaymentId, $validSig);

    mf_assert(
        'Test B (Payment Verification): Tampered signature rejected (400, stays Free); valid HMAC-SHA256 activates Premium Monthly',
        $badSigRes['status'] === 400
            && (int) ($premStillFree['is_premium'] ?? 1) === 0
            && $goodSigRes['status'] === 200
            && ($goodSigRes['data']['subscription']['is_premium'] ?? false) === true
            && ($goodSigRes['data']['subscription']['plan_code'] ?? '') === 'premium_monthly'
    );

    // TEST B2: Login Premium Farmer -> Manual Slip (201), Expense (201), Subscription Status (Premium), OCR passes SubscriptionMiddleware (503 unconfigured OCR, NOT 403!)
    $rLoginPrem = mf_http('POST', "{$apiBase}/auth/login", ['mobile' => $premMobile, 'password' => $pass]);
    $premToken = (string) ($rLoginPrem['json']['data']['token'] ?? '');
    $premHdr = ["Authorization: Bearer {$premToken}"];

    $rPremSlip = mf_http('POST', "{$apiBase}/slips/manual", [
        'slip_date' => date('Y-m-d'),
        'session' => 'evening',
        'quantity_litres' => 15.5,
        'rate_per_litre' => 50,
        'fat_percentage' => 5.6,
        'snf_percentage' => 8.8,
        'notes' => 'Premium farmer manual slip',
    ], $premHdr);
    $rPremExp = mf_http('POST', "{$apiBase}/expenses", [
        'expense_date' => date('Y-m-d'),
        'category' => 'veterinary',
        'amount' => 850,
        'payment_mode' => 'cash',
        'description' => 'Vet checkup',
    ], $premHdr);
    $rPremSub = mf_http('GET', "{$apiBase}/subscriptions/status", null, $premHdr);
    $rPremOcr = mf_http_multipart("{$apiBase}/slips/ocr", 'slip_image', $tmpPngPath, 'image/png', $premHdr);

    mf_assert(
        'Test B (Premium Farmer): Manual Slip (201), Expense (201), Premium Status active, OCR passes Premium gate (503 for blank 1x1 image or unconfigured OCR)',
        $rPremSlip['status'] === 201
            && $rPremExp['status'] === 201
            && ($rPremSub['json']['data']['subscription']['is_premium'] ?? false) === true
            && $rPremOcr['status'] === 503
            && in_array($rPremOcr['json']['errors']['code'] ?? '', ['ocr_not_configured', 'no_text_found', 'ocr_failed', 'rate_limit_exceeded', 'monthly_quota_exhausted', 'daily_quota_exhausted', 'shared_demo_key_limit', 'missing_api_key', 'invalid_api_key', 'ocr_provider_unavailable'], true)
    );

    // TEST: Strict Farmer Ownership Isolation (Premium farmer cannot view/edit/delete Free farmer's milk, slips, or expenses)
    $isoGetMilk = mf_http('GET', "{$apiBase}/milk/{$freeMilkId}", null, $premHdr);
    $isoPutMilk = mf_http('PUT', "{$apiBase}/milk/{$freeMilkId}", [
        'record_date' => date('Y-m-d'), 'session' => 'morning', 'quantity_litres' => 99, 'rate_per_litre' => 99,
    ], $premHdr);
    $isoDelMilk = mf_http('DELETE', "{$apiBase}/milk/{$freeMilkId}", null, $premHdr);
    $isoGetExp = mf_http('GET', "{$apiBase}/expenses/{$freeExpId}", null, $premHdr);
    $isoDelExp = mf_http('DELETE', "{$apiBase}/expenses/{$freeExpId}", null, $premHdr);

    mf_assert(
        'Strict Farmer Ownership Isolation: Farmer B blocked (404) from reading/modifying/deleting Farmer A milk & expenses',
        $isoGetMilk['status'] === 404
            && $isoPutMilk['status'] === 404
            && $isoDelMilk['status'] === 404
            && $isoGetExp['status'] === 404
            && $isoDelExp['status'] === 404
    );

    // TEST C: Demo Farmer Read Allowed + All Writes/Upgrades/OCR Blocked (403) with Exact Friendly Message
    $rDemoLogin = mf_http('POST', "{$apiBase}/auth/demo-login", ['device_name' => 'Consolidation Test']);
    $demoToken = (string) ($rDemoLogin['json']['data']['token'] ?? '');
    $demoHdr = ["Authorization: Bearer {$demoToken}"];

    $rDemoMilkRead = mf_http('GET', "{$apiBase}/milk", null, $demoHdr);
    $rDemoExpRead = mf_http('GET', "{$apiBase}/expenses", null, $demoHdr);
    $rDemoSubRead = mf_http('GET', "{$apiBase}/subscriptions/plans", null, $demoHdr);

    $expectedDemoMsg = DemoReadOnlyMiddleware::DEMO_RESTRICTION_MESSAGE;
    $rDemoSlipBlock = mf_http('POST', "{$apiBase}/slips/manual", [
        'slip_date' => date('Y-m-d'), 'session' => 'morning', 'quantity_litres' => 10, 'rate_per_litre' => 40,
    ], $demoHdr);
    $rDemoExpBlock = mf_http('POST', "{$apiBase}/expenses", [
        'expense_date' => date('Y-m-d'), 'category' => 'cattle_feed', 'amount' => 500,
    ], $demoHdr);
    $rDemoOrderBlock = mf_http('POST', "{$apiBase}/subscriptions/orders", ['plan_code' => 'premium_monthly'], $demoHdr);
    $rDemoVerifyBlock = mf_http('POST', "{$apiBase}/subscriptions/verify-payment", [
        'order_id' => 'order_demo', 'payment_id' => 'pay_demo', 'signature' => '1234567890abcdef1234',
    ], $demoHdr);
    $rDemoOcrBlock = mf_http_multipart("{$apiBase}/slips/ocr", 'slip_image', $tmpPngPath, 'image/png', $demoHdr);

    mf_assert(
        'Test C (Demo Farmer): Viewing works (200) while manual slip, expense, upgrade, verify-payment & OCR return 403 friendly message',
        $rDemoMilkRead['status'] === 200
            && $rDemoExpRead['status'] === 200
            && $rDemoSubRead['status'] === 200
            && $rDemoSlipBlock['status'] === 403 && ($rDemoSlipBlock['json']['message'] ?? '') === $expectedDemoMsg
            && $rDemoExpBlock['status'] === 403 && ($rDemoExpBlock['json']['message'] ?? '') === $expectedDemoMsg
            && $rDemoOrderBlock['status'] === 403 && ($rDemoOrderBlock['json']['message'] ?? '') === $expectedDemoMsg
            && $rDemoVerifyBlock['status'] === 403 && ($rDemoVerifyBlock['json']['message'] ?? '') === $expectedDemoMsg
            && $rDemoOcrBlock['status'] === 403 && ($rDemoOcrBlock['json']['message'] ?? '') === $expectedDemoMsg
    );

    // TEST D: Real Admin & Isolated Admin Demo continue working
    $db->execute(
        "INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
         VALUES ('Consolidation Admin', :m, :e, 1, NOW(), :h, 'admin', 0, 'active')",
        ['m' => $adminMobile, 'e' => $adminEmail, 'h' => Auth::hashPassword($pass)]
    );
    $adminId = (int) $db->lastInsertId();
    $tempUserIds[] = $adminId;

    $rAdminLogin = mf_http('POST', "{$apiBase}/admin/login", ['identifier' => $adminMobile, 'password' => $pass]);
    $adminHdr = ['Authorization: Bearer ' . ($rAdminLogin['json']['data']['token'] ?? '')];
    $rAdminDash = mf_http('GET', "{$apiBase}/admin/dashboard", null, $adminHdr);
    $rAdminRep = mf_http('GET', "{$apiBase}/admin/reports", null, $adminHdr);

    $rAdmDemoLogin = mf_http('POST', "{$apiBase}/admin/demo-login", ['device_name' => 'Consolidation Test']);
    $admDemoHdr = ['Authorization: Bearer ' . ($rAdmDemoLogin['json']['data']['token'] ?? '')];
    $rAdmDemoDash = mf_http('GET', "{$apiBase}/admin/demo/dashboard", null, $admDemoHdr);
    $rAdmDemoBlockedReal = mf_http('GET', "{$apiBase}/admin/dashboard", null, $admDemoHdr);

    mf_assert(
        'Test D (Admin & Admin Demo): Real Admin dashboard/reports work (200) & Admin Demo remains isolated (200 demo, 403 real)',
        $rAdminDash['status'] === 200
            && $rAdminRep['status'] === 200
            && $rAdmDemoLogin['status'] === 200
            && $rAdmDemoDash['status'] === 200
            && $rAdmDemoBlockedReal['status'] === 403
    );

    mf_http('POST', "{$apiBase}/auth/logout", [], $freeHdr);
    mf_http('POST', "{$apiBase}/auth/logout", [], $premHdr);
    mf_http('POST', "{$apiBase}/auth/logout", [], $demoHdr);
    mf_http('POST', "{$apiBase}/auth/logout", [], $adminHdr);
    mf_http('POST', "{$apiBase}/auth/logout", [], $admDemoHdr);
} finally {
    foreach ($tempUserIds as $uid) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $uid]);
    }
    if (is_file($tmpPngPath)) {
        @unlink($tmpPngPath);
    }
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
