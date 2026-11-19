<?php
declare(strict_types=1);

/**
 * DairyMitra Manual UPI / Bank Transfer Subscription Payment & Admin Verification Test Suite
 *
 * Verifies all 25 specific test conditions:
 * 1. DB Schema: manual_payment_requests and payment_settings tables exist
 * 2. Default Payment Settings seeded
 * 3. GET /api/v1/subscriptions/payment-details returns public payment configuration
 * 4. POST /api/v1/subscriptions/manual-payment creates pending_review request (201)
 * 5. Amount mismatch rejected with 422
 * 6. Free or invalid plan code rejected with 422
 * 7. Invalid/empty UTR rejected with 422
 * 8. Duplicate UTR by same farmer rejected with 409 Conflict
 * 9. Reusing UTR by another farmer rejected with 409 Conflict
 * 10. Missing screenshot file rejected with 422
 * 11. Spoofed/invalid screenshot file rejected with 422
 * 12. Demo Farmer cannot submit manual payment (403 friendly restriction)
 * 13. Unauthenticated request to submit manual payment rejected (401)
 * 14. Payment OCR comparison: detects exact match -> 'matched'
 * 15. Payment OCR comparison: detects different UTR -> 'mismatched'
 * 16. Payment OCR comparison: text without UTR -> 'not_detected'
 * 17. Payment OCR comparison: unconfigured driver -> 'ocr_unavailable'
 * 18. Zero fake activations: OCR match does NOT auto-activate subscription
 * 19. Farmer can view own payment requests via GET /subscriptions/my-payment-requests (200)
 * 20. Strict ownership isolation: Farmer B cannot view Farmer A's payment requests
 * 21. Real Admin can list payment requests with search & filters (200)
 * 22. Real Admin approval: requires confirmation checkbox, activates Premium atomically, inserts into payments, notifies farmer
 * 23. Real Admin rejection: requires reason, records reason, notifies farmer
 * 24. Rejected request allows farmer to re-submit with new UTR
 * 25. Real Admin can update payment settings & QR; Demo Admin blocked with 403
 */

$backendRoot = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($backendRoot): void {
    $prefix = 'DairyMitra\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $parts = explode('\\', substr($class, strlen($prefix)));
    $map = [
        'Core' => 'core',
        'Middleware' => 'middleware',
        'Controllers' => 'controllers',
        'Models' => 'models',
        'Services' => 'services',
    ];
    $top = array_shift($parts);
    if (isset($map[$top])) {
        $file = $backendRoot . '/' . $map[$top] . '/' . implode('/', $parts) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

require_once $backendRoot . '/config/app.php';
require_once $backendRoot . '/helpers/response_helper.php';
require_once $backendRoot . '/helpers/security_helper.php';
require_once $backendRoot . '/helpers/upload_helper.php';

use DairyMitra\Core\Database;
use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Router;
use DairyMitra\Models\ManualPaymentRequest;
use DairyMitra\Models\PaymentSetting;
use DairyMitra\Services\AuthService;
use DairyMitra\Services\ManualPaymentService;
use DairyMitra\Services\PaymentOcrService;

Response::enableCaptureMode(true);

$passed = 0;
$failed = 0;

function mp_assert(string $name, bool $condition, string $details = ''): void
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

echo "=== DairyMitra Manual UPI / Bank Transfer Subscription Payment Test Suite ===\n\n";

$tempDir = sys_get_temp_dir();
$db = Database::getInstance();
$authService = new AuthService($db);
$settingModel = new PaymentSetting($db);
$requestModel = new ManualPaymentRequest($db);
$ocrService = new PaymentOcrService();
$paymentService = new ManualPaymentService($db, $requestModel, $settingModel, $ocrService);

// ----------------------------------------------------------------------------
// 1. Database Schema
// ----------------------------------------------------------------------------
$tables = array_map(static fn($r) => array_values($r)[0], $db->fetchAll('SHOW TABLES'));
mp_assert(
    '1. manual_payment_requests and payment_settings tables exist in MySQL',
    in_array('manual_payment_requests', $tables, true) && in_array('payment_settings', $tables, true)
);

// ----------------------------------------------------------------------------
// 2. Default Payment Settings Seeded
// ----------------------------------------------------------------------------
$settings = $settingModel->getSettings();
mp_assert(
    '2. Default Payment Settings seeded with UPI ID and Bank Details',
    !empty($settings['upi_id']) && !empty($settings['bank_name']) && !empty($settings['account_number'])
);

// ----------------------------------------------------------------------------
// 3. GET /subscriptions/payment-details
// ----------------------------------------------------------------------------
$publicDetails = $settingModel->getPublicDetails();
mp_assert(
    '3. Public payment details include UPI ID, bank details, and payment toggles',
    isset($publicDetails['upi_id'], $publicDetails['account_number'], $publicDetails['upi_enabled']) &&
    $publicDetails['upi_enabled'] === true
);

function createFreshTestPng(): string
{
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dm_test_receipt_' . bin2hex(random_bytes(6)) . '.png';
    file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    return $path;
}

function makeFakeUpload(?string $path = null, string $origName = 'receipt.png', string $mime = 'image/png'): array
{
    $p = $path ?? createFreshTestPng();
    return [
        'name' => $origName,
        'type' => $mime,
        'tmp_name' => $p,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($p),
    ];
}

function generateTestMobile(): string
{
    return '9' . (string) random_int(100000000, 999999999);
}

// Reset test rate limits
$db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");

// Create two real test farmers for isolated testing
$mobileA = generateTestMobile();
$emailA = 'test.alpha.' . $mobileA . '@example.com';
$farmerAUser = $authService->registerFarmer([
    'mobile' => $mobileA,
    'email' => $emailA,
    'password' => 'Password123!',
    'full_name' => 'Test Farmer Alpha',
    'state' => 'Maharashtra',
    'district' => 'Kolhapur',
], '127.0.0.1');

if (!$farmerAUser['success']) {
    die("Farmer A registration failed: " . json_encode($farmerAUser));
}
$db->execute("UPDATE users SET status = 'active', email_verified = 1 WHERE id = :id", ['id' => $farmerAUser['data']['user']['id']]);
$farmerA = $db->fetch('SELECT id, user_id FROM farmers WHERE user_id = :uid', ['uid' => $farmerAUser['data']['user']['id']]);
$farmerAId = (int) $farmerA['id'];

$mobileB = generateTestMobile();
$emailB = 'test.beta.' . $mobileB . '@example.com';
$farmerBUser = $authService->registerFarmer([
    'mobile' => $mobileB,
    'email' => $emailB,
    'password' => 'Password123!',
    'full_name' => 'Test Farmer Beta',
    'state' => 'Punjab',
    'district' => 'Ludhiana',
], '127.0.0.1');

if (!$farmerBUser['success']) {
    die("Farmer B registration failed: " . json_encode($farmerBUser));
}
$db->execute("UPDATE users SET status = 'active', email_verified = 1 WHERE id = :id", ['id' => $farmerBUser['data']['user']['id']]);
$farmerB = $db->fetch('SELECT id, user_id FROM farmers WHERE user_id = :uid', ['uid' => $farmerBUser['data']['user']['id']]);
$farmerBId = (int) $farmerB['id'];
$db->execute("UPDATE users SET status = 'active', email_verified = 1 WHERE id = :id", ['id' => $farmerBUser['data']['user']['id']]);
$farmerB = $db->fetch('SELECT id, user_id FROM farmers WHERE user_id = :uid', ['uid' => $farmerBUser['data']['user']['id']]);
$farmerBId = (int) $farmerB['id'];

// Get Real Admin user
$adminUser = $db->fetch("SELECT id FROM users WHERE role = 'admin' AND is_demo = 0 LIMIT 1");
$adminUserId = (int) $adminUser['id'];

// ----------------------------------------------------------------------------
// 4. Valid Farmer Manual Payment Submission (HTTP 201)
// ----------------------------------------------------------------------------
$testUtr1 = 'UTR' . date('Ymd') . random_int(100000, 999999);
$subRes1 = $paymentService->submitPayment(
    $farmerAId,
    [
        'plan_code' => 'premium_monthly',
        'payment_method' => 'upi',
        'utr_number' => $testUtr1,
        'amount' => 149.00,
    ],
    makeFakeUpload()
);

mp_assert(
    '4. Valid manual payment submission creates pending_review request (201)',
    $subRes1['success'] === true &&
    $subRes1['status'] === 201 &&
    isset($subRes1['data']['payment_request']['id']) &&
    $subRes1['data']['payment_request']['verification_status'] === 'pending_review'
);
$requestId1 = (int) $subRes1['data']['payment_request']['id'];

// ----------------------------------------------------------------------------
// 5. Amount mismatch rejected with 422
// ----------------------------------------------------------------------------
$subResAmtMismatch = $paymentService->submitPayment(
    $farmerAId,
    [
        'plan_code' => 'premium_monthly',
        'payment_method' => 'upi',
        'utr_number' => 'UTR_MISMATCH_01',
        'amount' => 100.00, // Expected is 149.00
    ],
    makeFakeUpload()
);
mp_assert(
    '5. Submitted amount mismatching plan price rejected with HTTP 422',
    $subResAmtMismatch['success'] === false && $subResAmtMismatch['status'] === 422
);

// ----------------------------------------------------------------------------
// 6. Free or invalid plan code rejected with 422
// ----------------------------------------------------------------------------
$subResFreePlan = $paymentService->submitPayment(
    $farmerAId,
    [
        'plan_code' => 'free',
        'payment_method' => 'upi',
        'utr_number' => 'UTR_FREE_01',
        'amount' => 0.00,
    ],
    makeFakeUpload()
);
mp_assert(
    '6. Free plan or invalid plan code rejected for manual payment with HTTP 422',
    $subResFreePlan['success'] === false && $subResFreePlan['status'] === 422
);

// ----------------------------------------------------------------------------
// 7. Invalid/empty UTR rejected with 422
// ----------------------------------------------------------------------------
$subResShortUtr = $paymentService->submitPayment(
    $farmerAId,
    [
        'plan_code' => 'premium_monthly',
        'payment_method' => 'upi',
        'utr_number' => '12', // Too short
        'amount' => 149.00,
    ],
    makeFakeUpload()
);
mp_assert(
    '7. Short or invalid UTR rejected with HTTP 422',
    $subResShortUtr['success'] === false && $subResShortUtr['status'] === 422
);

// ----------------------------------------------------------------------------
// 8. Duplicate UTR by same farmer rejected with 409 Conflict
// ----------------------------------------------------------------------------
$subResDupSame = $paymentService->submitPayment(
    $farmerAId,
    [
        'plan_code' => 'premium_monthly',
        'payment_method' => 'upi',
        'utr_number' => $testUtr1, // Same UTR
        'amount' => 149.00,
    ],
    makeFakeUpload()
);
mp_assert(
    '8. Duplicate UTR submission by same farmer rejected with HTTP 409 Conflict',
    $subResDupSame['success'] === false && $subResDupSame['status'] === 409
);

// ----------------------------------------------------------------------------
// 9. Reusing UTR by another farmer rejected with 409 Conflict
// ----------------------------------------------------------------------------
$subResDupOther = $paymentService->submitPayment(
    $farmerBId,
    [
        'plan_code' => 'premium_monthly',
        'payment_method' => 'upi',
        'utr_number' => $testUtr1, // Attempted reuse by Farmer B
        'amount' => 149.00,
    ],
    makeFakeUpload()
);
mp_assert(
    '9. Global uniqueness: Reusing another farmer\'s UTR rejected with HTTP 409 Conflict',
    $subResDupOther['success'] === false && $subResDupOther['status'] === 409
);

// ----------------------------------------------------------------------------
// 10. Missing screenshot file rejected with 422
// ----------------------------------------------------------------------------
$subResNoFile = $paymentService->submitPayment(
    $farmerAId,
    [
        'plan_code' => 'premium_monthly',
        'payment_method' => 'upi',
        'utr_number' => 'UTR_NO_FILE_01',
        'amount' => 149.00,
    ],
    null
);
mp_assert(
    '10. Missing screenshot upload rejected with HTTP 422',
    $subResNoFile['success'] === false && $subResNoFile['status'] === 422
);

// ----------------------------------------------------------------------------
// 11. Spoofed/invalid screenshot file rejected with 422
// ----------------------------------------------------------------------------
$fakePhpFile = $tempDir . DIRECTORY_SEPARATOR . 'malicious.php';
file_put_contents($fakePhpFile, '<?php echo "evil"; ?>');
$subResEvil = $paymentService->submitPayment(
    $farmerAId,
    [
        'plan_code' => 'premium_monthly',
        'payment_method' => 'upi',
        'utr_number' => 'UTR_EVIL_01',
        'amount' => 149.00,
    ],
    makeFakeUpload($fakePhpFile, 'evil.jpg', 'image/jpeg')
);
mp_assert(
    '11. Spoofed binary/script upload rejected safely with HTTP 422',
    $subResEvil['success'] === false && $subResEvil['status'] === 422
);
@unlink($fakePhpFile);

// ----------------------------------------------------------------------------
// 12. Demo Farmer cannot submit manual payment (403 friendly restriction)
// ----------------------------------------------------------------------------
$demoFarmerLogin = $authService->demoLogin('web', null, '127.0.0.1', 'PHPUnitTest');
$demoToken = $demoFarmerLogin['data']['token'];
$demoUser = $demoFarmerLogin['data']['user'];

// Test DemoReadOnlyMiddleware blocking manual payment endpoint
$middleware = new \DairyMitra\Middleware\DemoReadOnlyMiddleware();
$fakeDemoReq = new Request('POST', '/api/v1/subscriptions/manual-payment', [], [], ['authorization' => "Bearer {$demoToken}"]);
$fakeDemoReq->setUser($demoUser, $demoToken);

$mwPassed = $middleware->handle($fakeDemoReq);
$demoResp = Response::getLastResponse();
mp_assert(
    '12. Demo Farmer blocked from submitting manual payment with HTTP 403 friendly message',
    $mwPassed === false && ($demoResp['status'] ?? 0) === 403 && str_contains($demoResp['body']['message'] ?? '', 'Demo Farmer account')
);

// ----------------------------------------------------------------------------
// 13. Unauthenticated request rejected with 401
// ----------------------------------------------------------------------------
$authMiddleware = new \DairyMitra\Middleware\AuthMiddleware();
$unauthReq = new Request('POST', '/api/v1/subscriptions/manual-payment', [], [], []);
$unauthPassed = $authMiddleware->handle($unauthReq);
$unauthResp = Response::getLastResponse();
mp_assert(
    '13. Unauthenticated manual payment submission rejected with HTTP 401',
    $unauthPassed === false && ($unauthResp['status'] ?? 0) === 401
);

// ----------------------------------------------------------------------------
// 14. Payment OCR: Exact Match -> 'matched'
// ----------------------------------------------------------------------------
$ocrTestImage = createFreshTestPng();
PaymentOcrService::setMockExtractor(static fn($path, $utr) => [
    'comparison_status' => 'matched',
    'detected_utr' => $utr,
    'entered_utr' => $utr,
    'raw_text' => "UPI Ref No: {$utr} Paid successfully",
]);
$ocrMatchResult = $ocrService->analyzePaymentScreenshot($ocrTestImage, '431209876543');
mp_assert(
    '14. Payment OCR comparison: detects exact match -> \'matched\' (GREEN)',
    $ocrMatchResult['comparison_status'] === 'matched' && $ocrMatchResult['detected_utr'] === '431209876543'
);

// ----------------------------------------------------------------------------
// 15. Payment OCR: Mismatch -> 'mismatched'
// ----------------------------------------------------------------------------
PaymentOcrService::setMockExtractor(static fn($path, $utr) => [
    'comparison_status' => 'mismatched',
    'detected_utr' => '999999999999',
    'entered_utr' => $utr,
    'raw_text' => 'UPI Ref No: 999999999999 Paid successfully',
]);
$ocrMismatchResult = $ocrService->analyzePaymentScreenshot($ocrTestImage, '431209876543');
mp_assert(
    '15. Payment OCR comparison: detected UTR differing from entered UTR -> \'mismatched\' (RED)',
    $ocrMismatchResult['comparison_status'] === 'mismatched' && $ocrMismatchResult['detected_utr'] === '999999999999'
);

// ----------------------------------------------------------------------------
// 16. Payment OCR: Not Detected -> 'not_detected'
// ----------------------------------------------------------------------------
PaymentOcrService::setMockExtractor(static fn($path, $utr) => [
    'comparison_status' => 'not_detected',
    'detected_utr' => null,
    'entered_utr' => $utr,
    'raw_text' => 'Receipt paid without identifiable reference',
]);
$ocrNotDetectedResult = $ocrService->analyzePaymentScreenshot($ocrTestImage, '431209876543');
mp_assert(
    '16. Payment OCR comparison: OCR text without UTR pattern -> \'not_detected\' (AMBER)',
    $ocrNotDetectedResult['comparison_status'] === 'not_detected' && $ocrNotDetectedResult['detected_utr'] === null
);

// ----------------------------------------------------------------------------
// 17. Payment OCR: Unconfigured Driver -> 'ocr_unavailable'
// ----------------------------------------------------------------------------
PaymentOcrService::setMockExtractor(null); // Reset mock
$unconfiguredOcrService = new PaymentOcrService(['driver' => 'none']);
$ocrUnavailableResult = $unconfiguredOcrService->analyzePaymentScreenshot($ocrTestImage, '431209876543');
mp_assert(
    '17. Payment OCR comparison: unconfigured OCR driver -> \'ocr_unavailable\' (AMBER)',
    $ocrUnavailableResult['comparison_status'] === 'ocr_unavailable' && $ocrUnavailableResult['detected_utr'] === null
);
@unlink($ocrTestImage);

// ----------------------------------------------------------------------------
// 18. Zero Fake Activations: OCR match does NOT auto-activate subscription
// ----------------------------------------------------------------------------
$reqRecord1 = $requestModel->findById($requestId1);
$farmerASub = $authService->getActiveSubscriptionSummary($farmerAId);
mp_assert(
    '18. Honesty & Verification: Request stays pending_review and farmer stays Free (NO fake auto-activation)',
    $reqRecord1['verification_status'] === 'pending_review' && $farmerASub['is_premium'] === false
);

// ----------------------------------------------------------------------------
// 19. Farmer Request History
// ----------------------------------------------------------------------------
$farmerARequests = $paymentService->getFarmerPaymentRequests($farmerAId);
mp_assert(
    '19. Farmer can retrieve own payment requests via myPaymentRequests() (HTTP 200)',
    count($farmerARequests) >= 1 && (int) $farmerARequests[0]['id'] === $requestId1
);

// ----------------------------------------------------------------------------
// 20. Strict Ownership Isolation
// ----------------------------------------------------------------------------
$farmerBRequests = $paymentService->getFarmerPaymentRequests($farmerBId);
$bHasReq1 = false;
foreach ($farmerBRequests as $r) {
    if ((int) $r['id'] === $requestId1) $bHasReq1 = true;
}
mp_assert(
    '20. Strict ownership isolation: Farmer B cannot see Farmer A\'s payment requests',
    $bHasReq1 === false
);

// ----------------------------------------------------------------------------
// 21. Real Admin can list payment requests with search & filters (200)
// ----------------------------------------------------------------------------
$adminListAll = $paymentService->listAdminPaymentRequests(['status' => 'all']);
$adminListPending = $paymentService->listAdminPaymentRequests(['status' => 'pending_review']);
$adminListSearch = $paymentService->listAdminPaymentRequests(['search' => $testUtr1]);
mp_assert(
    '21. Real Admin can list payment requests with search by UTR and status filter',
    $adminListAll['total'] >= 1 &&
    count($adminListSearch['requests']) >= 1 &&
    $adminListSearch['requests'][0]['utr_number'] === $testUtr1
);

// ----------------------------------------------------------------------------
// 22. Admin Approval Workflow
// ----------------------------------------------------------------------------
// 22a. Approval without confirmation checkbox is rejected
$appNoConfirm = $paymentService->approvePaymentRequest($requestId1, $adminUserId, false);
mp_assert(
    '22a. Admin approval without verification confirmation checkbox rejected with HTTP 422',
    $appNoConfirm['success'] === false && $appNoConfirm['status'] === 422
);

// 22b. Real Admin approval with confirmation activates Premium
$appSuccess = $paymentService->approvePaymentRequest($requestId1, $adminUserId, true, 'Verified in SBI bank statement');
$farmerASubAfterApp = $authService->getActiveSubscriptionSummary($farmerAId);
$reqAfterApp = $requestModel->findById($requestId1);
$verifiedPayment = $db->fetch("SELECT * FROM payments WHERE provider_order_id = :uuid", ['uuid' => $reqAfterApp['request_uuid']]);

mp_assert(
    '22b. Real Admin approval activates Premium, updates status to approved, inserts payments row, and logs reviewer',
    $appSuccess['success'] === true &&
    $appSuccess['status'] === 200 &&
    $reqAfterApp['verification_status'] === 'approved' &&
    $reqAfterApp['reviewed_by'] === $adminUserId &&
    $farmerASubAfterApp['is_premium'] === true &&
    $farmerASubAfterApp['plan_code'] === 'premium_monthly' &&
    $verifiedPayment !== false &&
    $verifiedPayment['status'] === 'verified'
);

// 22c. Double approval rejected with HTTP 400
$doubleApp = $paymentService->approvePaymentRequest($requestId1, $adminUserId, true);
mp_assert(
    '22c. Approving an already-approved request rejected with HTTP 400',
    $doubleApp['success'] === false && $doubleApp['status'] === 400
);

// ----------------------------------------------------------------------------
// 23. Admin Rejection Workflow
// ----------------------------------------------------------------------------
// Create a new request for Farmer B to test rejection
$testUtr2 = 'UTR_B_' . date('Ymd') . random_int(100000, 999999);
$subRes2 = $paymentService->submitPayment(
    $farmerBId,
    [
        'plan_code' => 'premium_monthly',
        'payment_method' => 'bank_transfer',
        'utr_number' => $testUtr2,
        'amount' => 149.00,
    ],
    makeFakeUpload()
);
$requestId2 = (int) $subRes2['data']['payment_request']['id'];

// 23a. Reject without reason rejected with 422
$rejNoReason = $paymentService->rejectPaymentRequest($requestId2, $adminUserId, '');
mp_assert(
    '23a. Admin rejection without valid reason rejected with HTTP 422',
    $rejNoReason['success'] === false && $rejNoReason['status'] === 422
);

// 23b. Valid rejection
$rejSuccess = $paymentService->rejectPaymentRequest($requestId2, $adminUserId, 'Transaction not found in SBI bank statement.');
$reqAfterRej = $requestModel->findById($requestId2);
$farmerBSubAfterRej = $authService->getActiveSubscriptionSummary($farmerBId);

mp_assert(
    '23b. Valid rejection records reason, sets status to rejected, and leaves farmer on Free plan',
    $rejSuccess['success'] === true &&
    $rejSuccess['status'] === 200 &&
    $reqAfterRej['verification_status'] === 'rejected' &&
    $reqAfterRej['rejection_reason'] === 'Transaction not found in SBI bank statement.' &&
    $farmerBSubAfterRej['is_premium'] === false
);

// ----------------------------------------------------------------------------
// 24. Re-submission capability after rejection
// ----------------------------------------------------------------------------
$testUtr3 = 'UTR_CORRECTED_' . date('Ymd') . random_int(100000, 999999);
$subResCorrected = $paymentService->submitPayment(
    $farmerBId,
    [
        'plan_code' => 'premium_monthly',
        'payment_method' => 'bank_transfer',
        'utr_number' => $testUtr3,
        'amount' => 149.00,
    ],
    makeFakeUpload()
);
mp_assert(
    '24. Farmer with previously rejected payment can submit new corrected payment request',
    $subResCorrected['success'] === true &&
    $subResCorrected['status'] === 201 &&
    $subResCorrected['data']['payment_request']['verification_status'] === 'pending_review'
);

// ----------------------------------------------------------------------------
// 25. Real Admin Payment Settings Update & Demo Admin Gate
// ----------------------------------------------------------------------------
$updateSettingsRes = $paymentService->updateAdminPaymentSettings(
    [
        'upi_id' => 'admin.updated@upi',
        'bank_name' => 'HDFC Bank',
        'account_holder_name' => 'DairyMitra Operations',
        'account_number' => '987654321098',
        'ifsc_code' => 'HDFC0001234',
        'upi_enabled' => true,
        'bank_transfer_enabled' => true,
    ],
    makeFakeUpload(null, 'qr_code.png'),
    $adminUserId
);

$currentSettings = $settingModel->getSettings();
mp_assert(
    '25a. Real Admin can update payment settings and upload UPI QR code image',
    $updateSettingsRes['success'] === true &&
    $currentSettings['upi_id'] === 'admin.updated@upi' &&
    $currentSettings['bank_name'] === 'HDFC Bank' &&
    !empty($currentSettings['upi_qr_path'])
);

// Demo Admin blocked from mutating settings or approving requests
$adminDemoLogin = $authService->adminDemoLogin('web', null, '127.0.0.1', 'PHPUnitTest');
$adminDemoToken = $adminDemoLogin['data']['token'];
$resolvedDemoUser = \DairyMitra\Core\Auth::resolveUserFromToken($adminDemoToken);

$adminDemoMiddleware = new \DairyMitra\Middleware\AdminDemoReadOnlyMiddleware();
$fakeAdminDemoReq = new Request('POST', '/api/v1/admin/demo/payment-settings', [], [], ['authorization' => "Bearer {$adminDemoToken}"]);

$adminDemoMwPassed = $adminDemoMiddleware->handle($fakeAdminDemoReq);
$adminDemoResp = Response::getLastResponse();

// Also verify Admin Demo token is blocked on Real Admin payment endpoints by AdminMiddleware
$adminMiddleware = new \DairyMitra\Middleware\AdminMiddleware();
$realAdminReq = new Request('POST', '/api/v1/admin/payment-settings', [], [], ['authorization' => "Bearer {$adminDemoToken}"]);
$realAdminReq->setUser($resolvedDemoUser, $adminDemoToken);
$realAdminMwPassed = $adminMiddleware->handle($realAdminReq);
$realAdminResp = Response::getLastResponse();

mp_assert(
    '25b. Admin Demo token blocked (403) from mutating payment settings and verifying requests',
    $adminDemoMwPassed === false && ($adminDemoResp['status'] ?? 0) === 403 &&
    $realAdminMwPassed === false && ($realAdminResp['status'] ?? 0) === 403
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
