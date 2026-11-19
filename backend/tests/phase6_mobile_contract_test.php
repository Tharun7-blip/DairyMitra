<?php
declare(strict_types=1);

/**
 * Phase 6 Automated Mobile App Structure, Import Integrity & Live Mobile API Contract Test Suite
 */

$projectRoot = dirname(__DIR__, 2);
$mobileRoot = $projectRoot . '/mobile';
$apiBase = 'http://localhost/DairyMitra/backend/public/api/v1';

require_once $projectRoot . '/backend/vendor/autoload.php';
require_once $projectRoot . '/backend/config/app.php';
require_once $projectRoot . '/backend/helpers/response_helper.php';
require_once $projectRoot . '/backend/helpers/security_helper.php';

use DairyMitra\Core\Database;

$passed = 0;
$failed = 0;

function p6_assert(string $name, bool $condition, string $details = ''): void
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

function mobile_http(string $method, string $url, ?array $body = null, array $headers = []): array
{
    $ch = curl_init($url);
    $reqHeaders = array_merge(['X-Client-Type: mobile'], $headers);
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

echo "=== DairyMitra Phase 6: Android Mobile App & API Contract Verification ===\n\n";

// 1. Verify all 17 screens + core mobile files exist
$requiredFiles = [
    'App.js',
    'app.json',
    'package.json',
    'babel.config.js',
    'README.md',
    'src/constants/config.js',
    'src/navigation/AppNavigator.js',
    'src/services/storage.js',
    'src/services/api.js',
    'src/services/auth.js',
    'src/services/sync.js',
    'src/utils/formatting.js',
    'src/utils/validation.js',
    'src/components/Header.js',
    'src/components/BottomNavigation.js',
    'src/components/MilkCard.js',
    'src/components/ExpenseCard.js',
    'src/components/LoadingIndicator.js',
    'src/screens/SplashScreen.js',
    'src/screens/WelcomeScreen.js',
    'src/screens/LoginScreen.js',
    'src/screens/RegisterScreen.js',
    'src/screens/VerifyEmailScreen.js',
    'src/screens/ForgotPasswordScreen.js',
    'src/screens/ResetPasswordScreen.js',
    'src/screens/DashboardScreen.js',
    'src/screens/MilkRecordsScreen.js',
    'src/screens/ManualSlipScreen.js',
    'src/screens/ScanSlipScreen.js',
    'src/screens/ExpensesScreen.js',
    'src/screens/ReportsScreen.js',
    'src/screens/SubscriptionScreen.js',
    'src/screens/ProfileScreen.js',
    'src/screens/NotificationsScreen.js',
    'src/screens/SettingsScreen.js',
];

$missing = [];
foreach ($requiredFiles as $rel) {
    if (!is_file($mobileRoot . '/' . $rel)) {
        $missing[] = $rel;
    }
}
p6_assert('All 17 screens, 5 components, 4 services, utils, navigation & Expo config exist', empty($missing), implode(', ', $missing));

// 2. Verify zero TypeScript files & valid JSON manifests
$tsFiles = [];
$brokenImports = [];
$hardcodedSecrets = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($mobileRoot));
foreach ($it as $file) {
    if (!$file->isFile()) continue;
    $path = str_replace('\\', '/', $file->getPathname());
    if (str_contains($path, '/node_modules/')) continue;
    if (preg_match('/\.tsx?$/', $path) === 1) {
        $tsFiles[] = $path;
    }
    if (str_ends_with($path, '.js')) {
        $code = file_get_contents($path) ?: '';
        if (str_contains($code, '9000000001')) {
            $hardcodedSecrets[] = basename($path);
        }
        preg_match_all("/from\s+['\"](\.\.?\/[^'\"]+)['\"]/", $code, $m);
        foreach ($m[1] ?? [] as $imp) {
            $resolved = realpath(dirname($path) . '/' . $imp . '.js') ?: realpath(dirname($path) . '/' . $imp);
            if ($resolved === false || !is_file($resolved)) {
                $brokenImports[] = basename($path) . " -> {$imp}";
            }
        }
    }
}

$pkgJson = json_decode(file_get_contents($mobileRoot . '/package.json') ?: '', true);
$appJson = json_decode(file_get_contents($mobileRoot . '/app.json') ?: '', true);
$cfgCode = file_get_contents($mobileRoot . '/src/constants/config.js') ?: '';

p6_assert('Zero TypeScript files in mobile/ (pure JavaScript)', empty($tsFiles), implode(', ', $tsFiles));
p6_assert('package.json & app.json valid JSON with Expo, React Navigation, SecureStore, NetInfo & ImagePicker',
    is_array($pkgJson)
    && isset($pkgJson['dependencies']['expo'], $pkgJson['dependencies']['@react-navigation/native'], $pkgJson['dependencies']['expo-secure-store'], $pkgJson['dependencies']['@react-native-community/netinfo'], $pkgJson['dependencies']['expo-image-picker'])
    && is_array($appJson)
    && ($appJson['expo']['android']['usesCleartextTraffic'] ?? false) === true
);
p6_assert('All relative JS imports across mobile/ resolve cleanly to existing files', empty($brokenImports), implode(', ', $brokenImports));
p6_assert('config.js configures emulator (10.0.2.2), physical_device (non-localhost LAN IPv4), production & zero hardcoded demo credentials',
    str_contains($cfgCode, '10.0.2.2')
    && str_contains($cfgCode, 'YOUR_PC_LAN_IPV4')
    && !str_contains($cfgCode, 'http://localhost/')
    && empty($hardcodedSecrets)
);

// 3. Live Apache Mobile API Contract + Offline Duplicate Prevention (client_uuid) Tests
$db = Database::getInstance();
$mobile = '9866611122';
$email = 'phase6.mobiletest@example.com';
$pass = 'MobilePass2026';
$createdUserId = null;

try {
    $db->execute('DELETE FROM users WHERE mobile = :m OR email = :e', ['m' => $mobile, 'e' => $email]);
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");

    // Register & activate mobile farmer
    $rReg = mobile_http('POST', "{$apiBase}/auth/register", [
        'full_name' => 'Ganesh Jadhav',
        'mobile' => $mobile,
        'email' => $email,
        'password' => $pass,
        'confirm_password' => $pass,
    ]);
    $createdUserId = (int) ($rReg['json']['data']['user']['id'] ?? 0);
    $db->execute("UPDATE users SET email_verified = 1, email_verified_at = NOW(), status = 'active' WHERE id = :id", ['id' => $createdUserId]);

    $rLogin = mobile_http('POST', "{$apiBase}/auth/login", [
        'mobile' => $mobile,
        'password' => $pass,
        'device_name' => 'DairyMitra Android App',
    ]);
    $token = (string) ($rLogin['json']['data']['token'] ?? '');
    $authHdr = ["Authorization: Bearer {$token}"];
    $tokRow = $db->fetch('SELECT client_type FROM auth_tokens WHERE token_hash = :h LIMIT 1', ['h' => hash('sha256', $token)]);
    p6_assert(
        'Mobile login records client_type=mobile in auth_tokens and issues Bearer token',
        $rLogin['status'] === 200 && ($tokRow['client_type'] ?? '') === 'mobile'
    );

    // Offline Sync Duplicate Prevention (same client_uuid retried twice -> identical ID, only 1 DB row)
    $milkUuid = 'mob_milk_retry_test_001';
    $milkPayload = [
        'record_date' => date('Y-m-d'),
        'session' => 'morning',
        'quantity_litres' => 16.0,
        'rate_per_litre' => 48.0,
        'client_uuid' => $milkUuid,
    ];
    $m1 = mobile_http('POST', "{$apiBase}/milk", $milkPayload, $authHdr);
    $m2 = mobile_http('POST', "{$apiBase}/milk", $milkPayload, $authHdr);

    $slipUuid = 'mob_slip_retry_test_001';
    $slipPayload = [
        'slip_date' => date('Y-m-d'),
        'session' => 'evening',
        'quantity_litres' => 12.0,
        'rate_per_litre' => 52.0,
        'client_uuid' => $slipUuid,
    ];
    $s1 = mobile_http('POST', "{$apiBase}/slips/manual", $slipPayload, $authHdr);
    $s2 = mobile_http('POST', "{$apiBase}/slips/manual", $slipPayload, $authHdr);

    $expUuid = 'mob_exp_retry_test_001';
    $expPayload = [
        'expense_date' => date('Y-m-d'),
        'category' => 'cattle_feed',
        'amount' => 1400,
        'description' => 'Offline feed bag',
        'client_uuid' => $expUuid,
    ];
    $e1 = mobile_http('POST', "{$apiBase}/expenses", $expPayload, $authHdr);
    $e2 = mobile_http('POST', "{$apiBase}/expenses", $expPayload, $authHdr);

    p6_assert(
        'Offline sync duplicate prevention works idempotently for milk, manual_slip & expense client_uuid retries',
        $m1['status'] === 201 && $m2['status'] === 201
            && ($m1['json']['data']['record']['id'] ?? 0) === ($m2['json']['data']['record']['id'] ?? -1)
            && $s1['status'] === 201 && $s2['status'] === 201
            && ($s1['json']['data']['slip']['id'] ?? 0) === ($s2['json']['data']['slip']['id'] ?? -1)
            && $e1['status'] === 201 && $e2['status'] === 201
            && ($e1['json']['data']['expense']['id'] ?? 0) === ($e2['json']['data']['expense']['id'] ?? -1)
    );

    // Mobile Demo Login + Read-only check
    $rDemo = mobile_http('POST', "{$apiBase}/auth/demo-login", ['device_name' => 'DairyMitra Android Demo']);
    $demoTok = (string) ($rDemo['json']['data']['token'] ?? '');
    $demoHdr = ["Authorization: Bearer {$demoTok}"];
    $rDemoDash = mobile_http('GET', "{$apiBase}/farmers/dashboard", null, $demoHdr);
    $rDemoWrite = mobile_http('POST', "{$apiBase}/milk", $milkPayload, $demoHdr);
    $demoSession = $db->fetch('SELECT client_type FROM demo_sessions ORDER BY id DESC LIMIT 1');
    mobile_http('POST', "{$apiBase}/auth/logout", [], $demoHdr);
    mobile_http('POST', "{$apiBase}/auth/logout", [], $authHdr);

    p6_assert(
        'Mobile Demo Login records client_type=mobile, loads live sample dashboard (200), and blocks writes (403)',
        $rDemo['status'] === 200
            && ($demoSession['client_type'] ?? '') === 'mobile'
            && $rDemoDash['status'] === 200
            && ($rDemoDash['json']['data']['summary']['total_milk_litres'] ?? 0) > 0
            && $rDemoWrite['status'] === 403
    );
} finally {
    if ($createdUserId) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $createdUserId]);
    }
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%'");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
