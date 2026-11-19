<?php
declare(strict_types=1);

/**
 * Phase 3 Automated Test Suite: Email OTP Verification, Password Recovery & Email Change
 *
 * Tests every required scenario:
 *  - SMTP failure honesty (registration reports otp_sent=false, resend/forgot return 503)
 *  - Registration OTP dispatch (no OTP leaked in API response, pending_verification blocks login)
 *  - Resend cooldown (60s -> 429)
 *  - Previous OTP invalidation on resend
 *  - Incorrect OTP, Expired OTP, Maximum verification attempts (5 -> lockout)
 *  - Correct OTP verifies & activates account, blocks OTP reuse, allows normal login
 *  - Password recovery safe non-enumerating forgot-password response
 *  - Invalid reset OTP & invalid reset_token rejection
 *  - Valid reset OTP -> reset_token -> reset-password -> OTP/token reuse blocked
 *  - Session revocation after password reset (existing bearer token returns 401)
 *  - Login works with new password and rejects old password
 *  - Email change: unauthorized (401), duplicate email (409), existing email preserved until verified, verified email updated
 */

$backendRoot = dirname(__DIR__);
require_once $backendRoot . '/vendor/autoload.php';
require_once $backendRoot . '/config/app.php';
require_once $backendRoot . '/helpers/response_helper.php';
require_once $backendRoot . '/helpers/security_helper.php';
require_once $backendRoot . '/helpers/upload_helper.php';

use DairyMitra\Controllers\AuthController;
use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;
use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Router;
use DairyMitra\Middleware\AuthMiddleware;
use DairyMitra\Middleware\DemoReadOnlyMiddleware;
use DairyMitra\Models\EmailOtp;
use DairyMitra\Models\Farmer;
use DairyMitra\Models\PasswordResetToken;
use DairyMitra\Models\User;
use DairyMitra\Services\AuthService;
use DairyMitra\Services\MailService;
use DairyMitra\Services\OtpService;

$passed = 0;
$failed = 0;

function p3_assert(string $name, bool $condition, string $details = ''): void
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

function extract_otp(array $mail): string
{
    if (preg_match('/OTP:\s*(\d{6})/', (string) ($mail['text'] ?? ''), $m) === 1) {
        return $m[1];
    }
    return '';
}

echo "=== DairyMitra Phase 3: Email OTP Verification, Recovery & Email Change Test Suite ===\n\n";

$db = Database::getInstance();
Response::enableCaptureMode(true);

$buildRouterWithMailer = static function (MailService $mailer) use ($db): Router {
    $otpService = new OtpService(new EmailOtp($db), $mailer);
    $authService = new AuthService($db, new User($db), new Farmer($db), $otpService, new PasswordResetToken($db), $mailer);
    $controller = new AuthController($authService);

    $router = new Router();
    $router->group('/api/v1/auth', static function (Router $r) use ($controller): void {
        $r->post('/register', static fn(Request $req) => $controller->register($req));
        $r->post('/verify-email', static fn(Request $req) => $controller->verifyEmail($req));
        $r->post('/resend-email-otp', static fn(Request $req) => $controller->resendEmailOtp($req));
        $r->post('/login', static fn(Request $req) => $controller->login($req));
        $r->post('/forgot-password', static fn(Request $req) => $controller->forgotPassword($req));
        $r->post('/verify-reset-otp', static fn(Request $req) => $controller->verifyResetOtp($req));
        $r->post('/reset-password', static fn(Request $req) => $controller->resetPassword($req));
        $r->post('/logout', static fn(Request $req) => $controller->logout($req), [AuthMiddleware::class]);
        $r->get('/me', static fn(Request $req) => $controller->me($req), [AuthMiddleware::class]);
        $r->post('/change-email', static fn(Request $req) => $controller->changeEmail($req), [AuthMiddleware::class, DemoReadOnlyMiddleware::class]);
        $r->post('/verify-new-email', static fn(Request $req) => $controller->verifyNewEmail($req), [AuthMiddleware::class, DemoReadOnlyMiddleware::class]);
    });
    return $router;
};

$dispatch = static function (Router $router, string $method, string $path, array $body = [], array $headers = []): array {
    $req = new Request($method, $path, [], $body, $headers);
    $router->dispatch($req);
    return Response::getLastResponse() ?? ['status' => 0, 'body' => []];
};

$mobile1 = '9833311101';
$email1 = 'phase3.farmer1@example.com';
$newEmail1 = 'phase3.farmer1.updated@example.com';
$mobile2 = '9833311102';
$email2 = 'phase3.farmer2@example.com';
$pass1 = 'DairyPass2026';
$passNew = 'NewDairyPass2027';
$createdIds = [];

try {
    $db->execute('DELETE FROM users WHERE mobile IN (:m1, :m2) OR email IN (:e1, :e2, :e3)', [
        'm1' => $mobile1,
        'm2' => $mobile2,
        'e1' => $email1,
        'e2' => $newEmail1,
        'e3' => $email2,
    ]);
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%' OR rate_key LIKE 'otp_%'");

    // --- A. SMTP Failure Handling (unconfigured SMTP must NEVER fake success) ---
    $unconfiguredMailer = new MailService([
        'host' => 'smtp.example.com',
        'port' => 587,
        'username' => 'your_smtp_username',
        'password' => 'your_smtp_password_or_app_password',
        'encryption' => 'tls',
        'from_address' => 'no-reply@dairymitra.example.com',
        'from_name' => 'DairyMitra',
    ]);
    $failRouter = $buildRouterWithMailer($unconfiguredMailer);

    $resRegSmtpFail = $dispatch($failRouter, 'POST', '/api/v1/auth/register', [
        'full_name' => 'SMTP Fail Farmer',
        'mobile' => $mobile2,
        'email' => $email2,
        'password' => $pass1,
        'confirm_password' => $pass1,
    ]);
    $user2Id = (int) ($resRegSmtpFail['body']['data']['user']['id'] ?? 0);
    if ($user2Id > 0) {
        $createdIds[] = $user2Id;
    }

    $resResendSmtpFail = $dispatch($failRouter, 'POST', '/api/v1/auth/resend-email-otp', ['email' => $email2]);
    $resForgotSmtpFail = $dispatch($failRouter, 'POST', '/api/v1/auth/forgot-password', ['email' => $email2]);

    p3_assert(
        'SMTP failure handled honestly: register reports otp_sent=false; resend & forgot-password return 503',
        $resRegSmtpFail['status'] === 201
            && ($resRegSmtpFail['body']['data']['otp_sent'] ?? true) === false
            && $resResendSmtpFail['status'] === 503
            && $resForgotSmtpFail['status'] === 503,
        json_encode([$resRegSmtpFail['body']['data']['otp_sent'] ?? null, $resResendSmtpFail['status'], $resForgotSmtpFail['status']])
    );

    // --- B. Configured Mail Transport (captures outbound emails in memory) ---
    $outbox = [];
    $captureMailer = new MailService(null, static function (array $mail) use (&$outbox): array {
        $outbox[] = $mail;
        return ['sent' => true, 'code' => null, 'error' => null];
    });
    $router = $buildRouterWithMailer($captureMailer);

    // 1. Register Farmer 1 -> sends 6-digit registration OTP, never exposes OTP in response
    $resReg = $dispatch($router, 'POST', '/api/v1/auth/register', [
        'full_name' => 'Mahesh Kulkarni',
        'mobile' => $mobile1,
        'email' => $email1,
        'password' => $pass1,
        'confirm_password' => $pass1,
    ]);
    $user1Id = (int) ($resReg['body']['data']['user']['id'] ?? 0);
    if ($user1Id > 0) {
        $createdIds[] = $user1Id;
    }
    $otp1 = extract_otp($outbox[0] ?? []);

    p3_assert(
        'Registration creates pending account, sends 6-digit OTP via template, never leaks OTP in response',
        $resReg['status'] === 201
            && ($resReg['body']['data']['otp_sent'] ?? false) === true
            && ($resReg['body']['data']['user']['status'] ?? '') === 'pending_verification'
            && ($resReg['body']['data']['user']['email_verified'] ?? true) === false
            && preg_match('/^\d{6}$/', $otp1) === 1
            && !str_contains(json_encode($resReg), $otp1),
        json_encode($resReg)
    );

    // 2. Resend Cooldown (60 seconds -> 429)
    $resCooldown = $dispatch($router, 'POST', '/api/v1/auth/resend-email-otp', ['email' => $email1]);
    p3_assert(
        'Immediate resend-email-otp blocked by 60s cooldown (429)',
        $resCooldown['status'] === 429 && ($resCooldown['body']['errors']['code'] ?? '') === 'cooldown_active',
        json_encode($resCooldown)
    );

    // 3. Resend after cooldown -> invalidates previous OTP
    $db->execute('UPDATE email_otps SET created_at = DATE_SUB(NOW(), INTERVAL 65 SECOND) WHERE user_id = :uid', ['uid' => $user1Id]);
    $resResend = $dispatch($router, 'POST', '/api/v1/auth/resend-email-otp', ['email' => $email1]);
    $otp2 = extract_otp($outbox[1] ?? []);

    $oldOtpAttempt = ($otp1 !== $otp2)
        ? $dispatch($router, 'POST', '/api/v1/auth/verify-email', ['email' => $email1, 'otp' => $otp1])
        : ['status' => 400];

    p3_assert(
        'Resend after cooldown issues new OTP and invalidates previous OTP',
        $resResend['status'] === 200
            && preg_match('/^\d{6}$/', $otp2) === 1
            && $oldOtpAttempt['status'] === 400,
        json_encode([$resResend['status'], $oldOtpAttempt['status']])
    );

    // 4. Expired OTP test
    $db->execute('UPDATE email_otps SET expires_at = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE user_id = :uid AND invalidated_at IS NULL', ['uid' => $user1Id]);
    $resExpired = $dispatch($router, 'POST', '/api/v1/auth/verify-email', ['email' => $email1, 'otp' => $otp2]);
    p3_assert(
        'Expired OTP rejected with code=otp_expired (400)',
        $resExpired['status'] === 400 && ($resExpired['body']['errors']['code'] ?? '') === 'otp_expired',
        json_encode($resExpired)
    );

    // 5. Max verification attempts lockout
    $db->execute('UPDATE email_otps SET created_at = DATE_SUB(NOW(), INTERVAL 65 SECOND) WHERE user_id = :uid', ['uid' => $user1Id]);
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'otp_%'");
    $dispatch($router, 'POST', '/api/v1/auth/resend-email-otp', ['email' => $email1]);
    $otp3 = extract_otp($outbox[2] ?? []);
    $wrongOtp = ($otp3 === '111111') ? '222222' : '111111';

    $resWrong1 = $dispatch($router, 'POST', '/api/v1/auth/verify-email', ['email' => $email1, 'otp' => $wrongOtp]);
    for ($i = 0; $i < 4; $i++) {
        $resLastWrong = $dispatch($router, 'POST', '/api/v1/auth/verify-email', ['email' => $email1, 'otp' => $wrongOtp]);
    }
    $resAfterMax = $dispatch($router, 'POST', '/api/v1/auth/verify-email', ['email' => $email1, 'otp' => $otp3]);

    p3_assert(
        'Incorrect OTP tracked & 5 failed attempts lock/invalidate OTP even against real OTP',
        $resWrong1['status'] === 400
            && ($resWrong1['body']['errors']['attempts_remaining'] ?? -1) === 4
            && ($resLastWrong['body']['errors']['code'] ?? '') === 'otp_max_attempts'
            && $resAfterMax['status'] === 400
    );

    // 6. Valid registration OTP verifies & activates account, blocks OTP reuse, allows login
    $db->execute('UPDATE email_otps SET created_at = DATE_SUB(NOW(), INTERVAL 65 SECOND) WHERE user_id = :uid', ['uid' => $user1Id]);
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'otp_%'");
    $dispatch($router, 'POST', '/api/v1/auth/resend-email-otp', ['email' => $email1]);
    $otp4 = extract_otp($outbox[3] ?? []);

    $resVerifyOk = $dispatch($router, 'POST', '/api/v1/auth/verify-email', ['email' => $email1, 'otp' => $otp4]);
    $resLoginOk = $dispatch($router, 'POST', '/api/v1/auth/login', ['mobile' => $mobile1, 'password' => $pass1]);
    $activeToken = (string) ($resLoginOk['body']['data']['token'] ?? '');

    p3_assert(
        'Valid OTP activates account (email_verified=true, status=active) and unlocks normal login',
        $resVerifyOk['status'] === 200
            && ($resVerifyOk['body']['data']['user']['email_verified'] ?? false) === true
            && ($resVerifyOk['body']['data']['user']['status'] ?? '') === 'active'
            && $resLoginOk['status'] === 200
            && strlen($activeToken) >= 64,
        json_encode([$resVerifyOk['status'], $resLoginOk['status']])
    );

    // 7. Password Recovery: non-enumerating forgot-password response for unknown vs registered email
    $countBeforeUnknown = count($outbox);
    $resForgotUnknown = $dispatch($router, 'POST', '/api/v1/auth/forgot-password', ['email' => 'not.registered.anywhere@example.com']);
    $countAfterUnknown = count($outbox);
    $resForgotKnown = $dispatch($router, 'POST', '/api/v1/auth/forgot-password', ['email' => $email1]);
    $resetOtp = extract_otp($outbox[4] ?? []);

    p3_assert(
        'Forgot password uses identical safe 200 message for unknown & registered emails (and only emails registered user)',
        $resForgotUnknown['status'] === 200
            && $resForgotKnown['status'] === 200
            && $resForgotUnknown['body']['message'] === $resForgotKnown['body']['message']
            && $countBeforeUnknown === $countAfterUnknown
            && preg_match('/^\d{6}$/', $resetOtp) === 1
    );

    // 8. Invalid password reset OTP & bogus reset_token rejected
    $badResetOtp = ($resetOtp === '000000') ? '999999' : '000000';
    $resBadResetOtp = $dispatch($router, 'POST', '/api/v1/auth/verify-reset-otp', ['email' => $email1, 'otp' => $badResetOtp]);
    $resBogusToken = $dispatch($router, 'POST', '/api/v1/auth/reset-password', [
        'email' => $email1,
        'reset_token' => str_repeat('a', 64),
        'new_password' => $passNew,
        'confirm_password' => $passNew,
    ]);
    p3_assert(
        'Invalid password reset OTP and unverified reset_token rejected (400)',
        $resBadResetOtp['status'] === 400 && $resBogusToken['status'] === 400
    );

    // 9. Valid reset OTP -> issues reset_token; blocks OTP reuse
    $resVerifyReset = $dispatch($router, 'POST', '/api/v1/auth/verify-reset-otp', ['email' => $email1, 'otp' => $resetOtp]);
    $resetToken = (string) ($resVerifyReset['body']['data']['reset_token'] ?? '');
    $resReuseResetOtp = $dispatch($router, 'POST', '/api/v1/auth/verify-reset-otp', ['email' => $email1, 'otp' => $resetOtp]);

    p3_assert(
        'Valid password reset OTP returns single-use reset_token and prevents OTP reuse',
        $resVerifyReset['status'] === 200
            && strlen($resetToken) === 64
            && $resReuseResetOtp['status'] === 400
    );

    // 10. Reset password -> updates password, blocks token reuse, revokes active sessions
    $resResetOk = $dispatch($router, 'POST', '/api/v1/auth/reset-password', [
        'email' => $email1,
        'reset_token' => $resetToken,
        'new_password' => $passNew,
        'confirm_password' => $passNew,
    ]);
    $resReuseResetToken = $dispatch($router, 'POST', '/api/v1/auth/reset-password', [
        'email' => $email1,
        'reset_token' => $resetToken,
        'new_password' => 'AnotherPass999',
        'confirm_password' => 'AnotherPass999',
    ]);
    $resOldSessionRevoked = $dispatch($router, 'GET', '/api/v1/auth/me', [], ['Authorization' => "Bearer {$activeToken}"]);
    $resLoginOldPass = $dispatch($router, 'POST', '/api/v1/auth/login', ['mobile' => $mobile1, 'password' => $pass1]);
    $resLoginNewPass = $dispatch($router, 'POST', '/api/v1/auth/login', ['mobile' => $mobile1, 'password' => $passNew]);
    $newSessionToken = (string) ($resLoginNewPass['body']['data']['token'] ?? '');

    p3_assert(
        'Password reset updates password, prevents token reuse, revokes existing sessions (401), and enables login with new password',
        $resResetOk['status'] === 200
            && $resReuseResetToken['status'] === 400
            && $resOldSessionRevoked['status'] === 401
            && $resLoginOldPass['status'] === 401
            && $resLoginNewPass['status'] === 200
            && strlen($newSessionToken) >= 64
    );

    // 11. Unauthorized email change blocked (401)
    $resUnauthChange = $dispatch($router, 'POST', '/api/v1/auth/change-email', ['new_email' => $newEmail1]);
    $resUnauthVerifyChange = $dispatch($router, 'POST', '/api/v1/auth/verify-new-email', ['otp' => '123456']);
    p3_assert(
        'Unauthenticated change-email and verify-new-email blocked with 401',
        $resUnauthChange['status'] === 401 && $resUnauthVerifyChange['status'] === 401
    );

    // 12. Duplicate email change rejected (409)
    $resDupChange = $dispatch($router, 'POST', '/api/v1/auth/change-email', [
        'new_email' => $email2,
    ], ['Authorization' => "Bearer {$newSessionToken}"]);
    p3_assert(
        'Email change to already-registered email rejected with 409',
        $resDupChange['status'] === 409
    );

    // 13. Valid email change preserves existing verified email until OTP verified
    $resReqChange = $dispatch($router, 'POST', '/api/v1/auth/change-email', [
        'new_email' => $newEmail1,
    ], ['Authorization' => "Bearer {$newSessionToken}"]);
    $changeOtp = extract_otp($outbox[5] ?? []);
    $userBeforeVerify = $db->fetch('SELECT email, pending_email, email_verified FROM users WHERE id = :id', ['id' => $user1Id]);

    p3_assert(
        'change-email sends OTP to new email and keeps existing verified email untouched in DB',
        $resReqChange['status'] === 200
            && preg_match('/^\d{6}$/', $changeOtp) === 1
            && $userBeforeVerify['email'] === $email1
            && $userBeforeVerify['pending_email'] === $newEmail1
            && (int) $userBeforeVerify['email_verified'] === 1
    );

    // 14. Verify new email -> updates email, clears pending_email, blocks OTP reuse
    $resVerifyNewEmail = $dispatch($router, 'POST', '/api/v1/auth/verify-new-email', [
        'otp' => $changeOtp,
        'new_email' => $newEmail1,
    ], ['Authorization' => "Bearer {$newSessionToken}"]);
    $resReuseChangeOtp = $dispatch($router, 'POST', '/api/v1/auth/verify-new-email', [
        'otp' => $changeOtp,
    ], ['Authorization' => "Bearer {$newSessionToken}"]);
    $userAfterVerify = $db->fetch('SELECT email, pending_email, email_verified FROM users WHERE id = :id', ['id' => $user1Id]);

    p3_assert(
        'verify-new-email updates email atomically, clears pending_email, and prevents OTP reuse',
        $resVerifyNewEmail['status'] === 200
            && $userAfterVerify['email'] === $newEmail1
            && $userAfterVerify['pending_email'] === null
            && (int) $userAfterVerify['email_verified'] === 1
            && $resReuseChangeOtp['status'] === 400
    );
} finally {
    foreach ($createdIds as $uid) {
        $db->execute('DELETE FROM users WHERE id = :id', ['id' => $uid]);
    }
    $db->execute("DELETE FROM rate_limits WHERE rate_key LIKE 'auth_%' OR rate_key LIKE 'otp_%'");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
