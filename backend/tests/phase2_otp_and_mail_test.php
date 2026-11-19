<?php
declare(strict_types=1);

/**
 * Phase 2 Automated Verification Suite
 * Verifies:
 *  - Migration 002 columns & tables
 *  - PHPMailer Composer installation
 *  - All 3 HTML + plain-text email templates
 *  - MailService honest failure when SMTP is unconfigured
 *  - OtpService hashing, cooldown, invalidation, expiry, max attempts, verification & replay protection
 */

$backendRoot = dirname(__DIR__);
require_once $backendRoot . '/vendor/autoload.php';
require_once $backendRoot . '/config/app.php';
require_once $backendRoot . '/helpers/response_helper.php';
require_once $backendRoot . '/helpers/security_helper.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;
use DairyMitra\Models\EmailOtp;
use DairyMitra\Services\MailService;
use DairyMitra\Services\OtpService;
use PHPMailer\PHPMailer\PHPMailer;

$passed = 0;
$failed = 0;

function p2_assert(string $name, bool $condition, string $details = ''): void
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

echo "=== DairyMitra Phase 2: Migrations & Secure Email OTP Test Suite ===\n\n";

$db = Database::getInstance();

// 1. Verify Migration 002 Schema
$userCols = array_column($db->fetchAll('DESCRIBE users'), 'Field');
p2_assert(
    'users table has email_verified, email_verified_at, pending_email, is_demo',
    in_array('email_verified', $userCols, true)
        && in_array('email_verified_at', $userCols, true)
        && in_array('pending_email', $userCols, true)
        && in_array('is_demo', $userCols, true)
);

$tokenCols = array_column($db->fetchAll('DESCRIBE auth_tokens'), 'Field');
p2_assert('auth_tokens table has is_demo column', in_array('is_demo', $tokenCols, true));

$tables = array_map(static fn(array $r): string => (string) array_values($r)[0], $db->fetchAll('SHOW TABLES'));
p2_assert(
    'New tables exist (email_otps, password_reset_tokens, demo_sessions, system_settings)',
    in_array('email_otps', $tables, true)
        && in_array('password_reset_tokens', $tables, true)
        && in_array('demo_sessions', $tables, true)
        && in_array('system_settings', $tables, true)
);

$demoSetting = $db->fetch("SELECT setting_value FROM system_settings WHERE setting_key = 'demo_login_enabled'");
p2_assert('system_settings seeded with demo_login_enabled = 1', ($demoSetting['setting_value'] ?? null) === '1');

// 2. PHPMailer via Composer
p2_assert('PHPMailer loaded via Composer autoloader', class_exists(PHPMailer::class));

// 3. Email Templates
$tplVerify = (require $backendRoot . '/templates/emails/account_verification_otp.php')('Suresh Jadhav', '482913', 5);
$tplReset = (require $backendRoot . '/templates/emails/password_recovery_otp.php')('Suresh Jadhav', '719204', 5);
$tplChange = (require $backendRoot . '/templates/emails/email_change_otp.php')('Suresh Jadhav', '334891', 5, 'new.suresh@example.com');

p2_assert(
    'Account verification template contains DairyMitra branding, OTP, expiry & security notice',
    str_contains($tplVerify['html'], 'DairyMitra')
        && str_contains($tplVerify['html'], '482913')
        && str_contains($tplVerify['html'], '5 minutes')
        && str_contains($tplVerify['html'], 'Security Notice')
        && str_contains($tplVerify['text'], '482913')
);
p2_assert(
    'Password recovery template renders properly',
    str_contains($tplReset['subject'], 'Password Reset') && str_contains($tplReset['html'], '719204')
);
p2_assert(
    'Email change template renders properly with new email',
    str_contains($tplChange['html'], 'new.suresh@example.com') && str_contains($tplChange['html'], '334891')
);

// 4. MailService unconfigured honesty check
$unconfiguredMailer = new MailService([
    'host' => 'smtp.example.com',
    'port' => 587,
    'username' => 'your_smtp_username',
    'password' => 'your_smtp_password_or_app_password',
    'encryption' => 'tls',
    'from_address' => 'no-reply@dairymitra.example.com',
    'from_name' => 'DairyMitra',
]);
p2_assert('MailService detects placeholder SMTP config as unconfigured', !$unconfiguredMailer->isConfigured());
$failSend = $unconfiguredMailer->send('farmer@example.com', 'Farmer', 'Test', '<p>Test</p>', 'Test');
p2_assert(
    'MailService never fakes success when SMTP is unconfigured',
    $failSend['sent'] === false && $failSend['code'] === 'smtp_not_configured'
);

// 5. Email masking helper
p2_assert('Email masking works (ramesh.patil@gmail.com)', OtpService::maskEmail('ramesh.patil@gmail.com') === 'ra******l@gmail.com');

// 6. Full OtpService DB lifecycle tests using an isolated temporary test user
$testMobile = '9000099991';
$testEmail = 'phase2.otp.test@example.com';
$testUserId = null;

try {
    $db->execute('DELETE FROM users WHERE mobile = :mobile OR email = :email', [
        'mobile' => $testMobile,
        'email' => $testEmail,
    ]);

    $db->execute(
        "INSERT INTO users (full_name, mobile, email, email_verified, password_hash, role, is_demo, status)
         VALUES ('Phase2 Test Farmer', :mobile, :email, 0, :hash, 'farmer', 0, 'pending_verification')",
        [
            'mobile' => $testMobile,
            'email' => $testEmail,
            'hash' => Auth::hashPassword('SecurePass@123'),
        ]
    );
    $testUserId = (int) $db->lastInsertId();

    // Clear any leftover rate limits for this user
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE :pat", ['pat' => "%u{$testUserId}%"]);

    // 6a. SMTP failure must fail cleanly and invalidate OTP in DB
    $failingOtpService = new OtpService(new EmailOtp($db), $unconfiguredMailer);
    $resFail = $failingOtpService->issueAndSend($testUserId, 'Phase2 Test Farmer', $testEmail, OtpService::PURPOSE_REGISTRATION, '127.0.0.1');
    $activeAfterFail = (new EmailOtp($db))->findLatestActive($testUserId, OtpService::PURPOSE_REGISTRATION);
    p2_assert(
        'SMTP delivery failure returns success=false and invalidates OTP in DB',
        $resFail['success'] === false && $activeAfterFail === null
    );

    // 6b. Capture outbound emails in memory via test transport
    $capturedEmails = [];
    $mockTransport = static function (array $mail) use (&$capturedEmails): array {
        $capturedEmails[] = $mail;
        return ['sent' => true, 'code' => null, 'error' => null];
    };
    $otpService = new OtpService(new EmailOtp($db), new MailService(null, $mockTransport));

    // Delete failed row so cooldown doesn't interfere with initial send
    $db->execute('DELETE FROM email_otps WHERE user_id = :uid', ['uid' => $testUserId]);

    $res1 = $otpService->issueAndSend($testUserId, 'Phase2 Test Farmer', $testEmail, OtpService::PURPOSE_REGISTRATION, '127.0.0.1');
    preg_match('/OTP:\s*(\d{6})/', $capturedEmails[0]['text'] ?? '', $m1);
    $otp1 = $m1[1] ?? '';

    $dbRow1 = (new EmailOtp($db))->findLatestActive($testUserId, OtpService::PURPOSE_REGISTRATION);
    p2_assert(
        'OTP issued: 6 digits, hashed in DB (not plaintext), not exposed in response payload',
        $res1['success'] === true
            && preg_match('/^\d{6}$/', $otp1) === 1
            && !str_contains(json_encode($res1), $otp1)
            && $dbRow1 !== null
            && strlen((string) $dbRow1['otp_hash']) === 64
            && $dbRow1['otp_hash'] !== $otp1
    );

    // 6c. Immediate resend blocked by 60-second cooldown
    $resCooldown = $otpService->issueAndSend($testUserId, 'Phase2 Test Farmer', $testEmail, OtpService::PURPOSE_REGISTRATION, '127.0.0.1');
    p2_assert(
        'Immediate resend blocked by 60-second cooldown',
        $resCooldown['success'] === false && ($resCooldown['code'] ?? '') === 'cooldown_active'
    );

    // 6d. Backdate first OTP created_at by 65s and resend -> previous OTP invalidated
    $db->execute('UPDATE email_otps SET created_at = DATE_SUB(NOW(), INTERVAL 65 SECOND) WHERE id = :id', ['id' => $dbRow1['id']]);
    $res2 = $otpService->issueAndSend($testUserId, 'Phase2 Test Farmer', $testEmail, OtpService::PURPOSE_REGISTRATION, '127.0.0.1');
    preg_match('/OTP:\s*(\d{6})/', $capturedEmails[1]['text'] ?? '', $m2);
    $otp2 = $m2[1] ?? '';

    $oldRowCheck = $db->fetch('SELECT invalidated_at FROM email_otps WHERE id = :id', ['id' => $dbRow1['id']]);
    p2_assert(
        'Resending OTP invalidates previous active OTP',
        $res2['success'] === true && !empty($oldRowCheck['invalidated_at']) && $otp2 !== ''
    );

    // Old OTP must fail verification (assuming $otp1 !== $otp2, which is 99.9999% certain)
    $wrongOtp = ($otp2 === '000000') ? '111111' : '000000';
    $vWrong = $otpService->verify($testUserId, $testEmail, OtpService::PURPOSE_REGISTRATION, $wrongOtp, '127.0.0.1');
    p2_assert(
        'Incorrect OTP rejected with remaining attempt count (4 left)',
        $vWrong['verified'] === false
            && ($vWrong['code'] ?? '') === 'otp_invalid'
            && ($vWrong['attempts_remaining'] ?? -1) === 4
    );

    // 6e. Valid OTP verifies & prevents replay
    $vGood = $otpService->verify($testUserId, $testEmail, OtpService::PURPOSE_REGISTRATION, $otp2, '127.0.0.1');
    $vReplay = $otpService->verify($testUserId, $testEmail, OtpService::PURPOSE_REGISTRATION, $otp2, '127.0.0.1');
    p2_assert(
        'Valid OTP verifies successfully and blocks replay',
        $vGood['verified'] === true && $vReplay['verified'] === false
    );

    // 6f. Expired OTP rejection
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE :pat", ['pat' => "%u{$testUserId}%"]);
    $resExp = $otpService->issueAndSend($testUserId, 'Phase2 Test Farmer', $testEmail, OtpService::PURPOSE_PASSWORD_RESET, '127.0.0.1', true);
    preg_match('/OTP:\s*(\d{6})/', $capturedEmails[2]['text'] ?? '', $mExp);
    $otpExp = $mExp[1] ?? '';
    $expRow = (new EmailOtp($db))->findLatestActive($testUserId, OtpService::PURPOSE_PASSWORD_RESET);
    $db->execute('UPDATE email_otps SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = :id', ['id' => $expRow['id']]);
    $vExp = $otpService->verify($testUserId, $testEmail, OtpService::PURPOSE_PASSWORD_RESET, $otpExp, '127.0.0.1');
    p2_assert(
        'Expired OTP is rejected with otp_expired',
        $vExp['verified'] === false && ($vExp['code'] ?? '') === 'otp_expired'
    );

    // 6g. Max attempts lockout (5 wrong tries)
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE :pat", ['pat' => "%u{$testUserId}%"]);
    $otpService->issueAndSend($testUserId, 'Phase2 Test Farmer', $testEmail, OtpService::PURPOSE_EMAIL_CHANGE, '127.0.0.1', true);
    preg_match('/OTP:\s*(\d{6})/', $capturedEmails[3]['text'] ?? '', $mLock);
    $otpLock = $mLock[1] ?? '';
    $badTry = ($otpLock === '999999') ? '888888' : '999999';
    $lastRes = null;
    for ($i = 0; $i < 5; $i++) {
        $lastRes = $otpService->verify($testUserId, $testEmail, OtpService::PURPOSE_EMAIL_CHANGE, $badTry, '127.0.0.1');
    }
    $afterLock = $otpService->verify($testUserId, $testEmail, OtpService::PURPOSE_EMAIL_CHANGE, $otpLock, '127.0.0.1');
    p2_assert(
        '5 failed attempts lock & invalidate OTP even if correct OTP is tried next',
        ($lastRes['code'] ?? '') === 'otp_max_attempts' && $afterLock['verified'] === false
    );
} finally {
    if ($testUserId !== null) {
        $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE :pat", ['pat' => "%u{$testUserId}%"]);
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $testUserId]);
    }
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'otp_send:%'");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
