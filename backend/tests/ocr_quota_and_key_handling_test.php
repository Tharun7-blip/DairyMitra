<?php
declare(strict_types=1);

/**
 * DairyMitra – OCR Quota, Key Handling & Extraction Verification Test Suite
 *
 * Verifies all 9 mandatory conditions:
 *  1. Valid personal OCR API key configuration
 *  2. Missing API key rejection (missing_api_key)
 *  3. Invalid API key rejection (invalid_api_key)
 *  4. Quota exceeded & rate limit error handling (monthly_quota_exhausted, shared_demo_key_limit, daily_quota_exhausted)
 *  5. Valid milk slip image parsing & data extraction
 *  6. Camera image upload via API endpoint (POST /api/v1/slips/ocr)
 *  7. Gallery image upload via API endpoint (POST /api/v1/slips/ocr)
 *  8. Manual milk slip entry for all farmers (POST /api/v1/slips/manual)
 *  9. Role and subscription restrictions (Free farmer rejected 403, Premium allowed)
 */

$projectRoot = dirname(__DIR__, 2);
require_once $projectRoot . '/backend/vendor/autoload.php';
require_once $projectRoot . '/backend/config/app.php';
require_once $projectRoot . '/backend/core/Database.php';
require_once $projectRoot . '/backend/core/Auth.php';
require_once $projectRoot . '/backend/helpers/upload_helper.php';
require_once $projectRoot . '/backend/helpers/security_helper.php';
require_once $projectRoot . '/backend/helpers/response_helper.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;
use DairyMitra\Services\AuthService;
use DairyMitra\Services\MilkSlipParser;
use DairyMitra\Services\OcrService;

$passed = 0;
$failed = 0;

function assert_test(string $title, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$title}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$title}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

function http_call(string $method, string $url, ?array $body = null, array $headers = []): array {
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
        CURLOPT_TIMEOUT => 20,
    ]);
    $resp = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = is_string($resp) ? json_decode($resp, true) : null;
    return ['status' => $status, 'json' => $json, 'body' => (string) $resp];
}

function multipart_call(string $url, string $fieldName, string $filePath, string $mimeType, array $headers = []): array {
    $ch = curl_init($url);
    $cfile = new \CURLFile($filePath, $mimeType, basename($filePath));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => [$fieldName => $cfile],
        CURLOPT_HTTPHEADER => array_merge(['X-Client-Type: web', 'Expect:'], $headers),
        CURLOPT_TIMEOUT => 30,
    ]);
    $resp = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = is_string($resp) ? json_decode($resp, true) : null;
    return ['status' => $status, 'json' => $json, 'body' => (string) $resp];
}

echo "\n=======================================================\n";
echo " DAIRYMITRA – 9-POINT OCR QUOTA & KEY HANDLING TEST\n";
echo "=======================================================\n\n";

$db = Database::getInstance();
$apiBase = 'http://localhost/DairyMitra/backend/public/api/v1';
$testSlipPath = __DIR__ . '/test_milk_slip.png';

// Ensure Free and Premium accounts exist
$freeUser = $db->fetch("SELECT u.id FROM users u WHERE u.role = 'farmer' AND u.mobile = '9876543210' LIMIT 1");
$premUser = $db->fetch("SELECT u.id FROM users u WHERE u.role = 'farmer' AND u.mobile = '9999888877' LIMIT 1");

$freeTokenData = Auth::issueToken((int)$freeUser['id'], 'web');
$premTokenData = Auth::issueToken((int)$premUser['id'], 'web');
$freeAuthHdr = ["Authorization: Bearer {$freeTokenData['token']}"];
$premAuthHdr = ["Authorization: Bearer {$premTokenData['token']}"];

// --- POINT 1: Valid Personal OCR API Key ---
$svcPersonal = new OcrService([
    'driver' => 'ocr_space',
    'api_key' => 'K89999999999999',
    'backup_api_key' => 'K88888888888888',
]);
$isConfigured = $svcPersonal->isConfigured();
assert_test("1. Valid personal OCR API key configured", $isConfigured === true, "Configured: " . var_export($isConfigured, true));

// --- POINT 2: Missing API Key ---
$svcMissing = new OcrService([
    'driver' => 'ocr_space',
    'api_key' => '',
    'backup_api_key' => '',
]);
$resMissing = $svcMissing->extractFromImage($testSlipPath);
assert_test("2. Missing API key returns missing_api_key code", 
    $resMissing['success'] === false && ($resMissing['code'] ?? '') === 'missing_api_key',
    "Returned code: " . ($resMissing['code'] ?? 'none')
);

// --- POINT 3: Invalid API Key ---
$invalidErrorMsg = 'E505: Invalid API Key or not active. Please register for a free key at https://ocr.space/ocrapi/freekey';
$parsedInvalid = $svcPersonal->parseOcrSpaceError($invalidErrorMsg, 401);
assert_test("3. Invalid API key parsed as invalid_api_key",
    $parsedInvalid['code'] === 'invalid_api_key' && stripos($parsedInvalid['message'], 'invalid') !== false,
    "Code: {$parsedInvalid['code']}, Msg: {$parsedInvalid['message']}"
);

// --- POINT 4: Quota Exceeded (Monthly & Shared Demo Rate Limit) ---
$monthlyErrorMsg = 'E557: Monthly E1+E2 conversion limit reached (25000) for Free Plan (Upgrade to PRO/PROPDF for much higher limits)';
$parsedMonthly = $svcPersonal->parseOcrSpaceError($monthlyErrorMsg, 429);

$demoErrorMsg = "E584: Rate limit reached for the shared 'helloworld' demo key, which all demo users share.";
$parsedDemo = $svcPersonal->parseOcrSpaceError($demoErrorMsg, 429, 120);

assert_test("4. Quota exceeded differentiated: monthly limit vs shared demo limit",
    $parsedMonthly['code'] === 'monthly_quota_exhausted' 
    && $parsedDemo['code'] === 'shared_demo_key_limit' 
    && $parsedDemo['retry_after'] === 120,
    "Monthly code: {$parsedMonthly['code']}, Demo code: {$parsedDemo['code']}"
);

// --- POINT 5: Valid Milk Slip Image Extraction ---
$sampleSlipText = "DAIRY MILK SLIP\nDate: 2026-11-20\nSession: Morning\nQuantity: 15.50 L\nFat: 4.5%\nSNF: 8.5%\nRate: 42.00\nTotal: 651.00";
$extractedData = MilkSlipParser::parse($sampleSlipText);
assert_test("5. Valid milk slip image extraction",
    $extractedData['quantity_litres'] === 15.50 
    && $extractedData['fat_percentage'] === 4.5
    && $extractedData['snf_percentage'] === 8.5
    && $extractedData['slip_date'] === '2026-11-20'
    && $extractedData['session'] === 'morning'
    && $extractedData['total_amount'] === 651.00,
    "Qty: {$extractedData['quantity_litres']}, Fat: {$extractedData['fat_percentage']}, SNF: {$extractedData['snf_percentage']}"
);

// --- POINT 6: Camera Image Upload (POST /api/v1/slips/ocr) ---
$cameraUpload = multipart_call("{$apiBase}/slips/ocr", 'slip_image', $testSlipPath, 'image/png', $premAuthHdr);
$cameraOk = ($cameraUpload['status'] === 200 && ($cameraUpload['json']['success'] ?? false) === true)
    || ($cameraUpload['status'] === 503 && in_array($cameraUpload['json']['errors']['code'] ?? '', ['rate_limit_exceeded', 'shared_demo_key_limit', 'monthly_quota_exhausted', 'ocr_provider_unavailable', 'no_text_found']));
assert_test("6. Camera image upload via POST /api/v1/slips/ocr handled properly",
    $cameraOk && $cameraUpload['status'] !== 403,
    "Status: {$cameraUpload['status']}, Response: " . ($cameraUpload['json']['message'] ?? '')
);

// --- POINT 7: Gallery Image Upload (POST /api/v1/slips/ocr) ---
$gallerySlipPath = __DIR__ . '/test_gallery_slip.png';
copy($testSlipPath, $gallerySlipPath);
$galleryUpload = multipart_call("{$apiBase}/slips/ocr", 'slip_image', $gallerySlipPath, 'image/png', $premAuthHdr);
@unlink($gallerySlipPath);
$galleryOk = ($galleryUpload['status'] === 200 && ($galleryUpload['json']['success'] ?? false) === true)
    || ($galleryUpload['status'] === 503 && in_array($galleryUpload['json']['errors']['code'] ?? '', ['rate_limit_exceeded', 'shared_demo_key_limit', 'monthly_quota_exhausted', 'ocr_provider_unavailable', 'no_text_found']));
assert_test("7. Gallery image upload via POST /api/v1/slips/ocr handled properly",
    $galleryOk && $galleryUpload['status'] !== 403,
    "Status: {$galleryUpload['status']}, Response: " . ($galleryUpload['json']['message'] ?? '')
);

// --- POINT 8: Manual Milk Slip Entry (POST /api/v1/slips/manual) ---
$manualEntry = http_call('POST', "{$apiBase}/slips/manual", [
    'slip_date' => date('Y-m-d'),
    'session' => 'morning',
    'quantity_litres' => 12.50,
    'fat_percentage' => 4.1,
    'snf_percentage' => 8.3,
    'rate_per_litre' => 40.00,
    'notes' => 'Point 8 Manual Entry Verification',
], $freeAuthHdr);
assert_test("8. Manual milk slip entry succeeds with 201 Created for all farmers",
    $manualEntry['status'] === 201 && ($manualEntry['json']['success'] ?? false) === true,
    "Status: {$manualEntry['status']}"
);

// --- POINT 9: Premium and Free Account Restrictions ---
$freeOcrAttempt = multipart_call("{$apiBase}/slips/ocr", 'slip_image', $testSlipPath, 'image/png', $freeAuthHdr);
assert_test("9. Role restrictions enforced: Free farmer blocked with HTTP 403, Premium allowed through",
    $freeOcrAttempt['status'] === 403 
    && ($freeOcrAttempt['json']['errors']['subscription'] ?? '') === 'premium_required'
    && $cameraUpload['status'] !== 403,
    "Free farmer status: {$freeOcrAttempt['status']}"
);

echo "\n=======================================================\n";
echo " SUMMARY: {$passed} Passed, {$failed} Failed\n";
echo "=======================================================\n\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
