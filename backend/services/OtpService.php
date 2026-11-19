<?php
declare(strict_types=1);

namespace DairyMitra\Services;

use DairyMitra\Models\EmailOtp;

/**
 * Secure Email OTP Lifecycle Service
 *
 * Enforces:
 * - 6-digit cryptographically random OTP (`random_int`)
 * - HMAC-SHA256 hashed storage only (never plaintext in DB, API responses, or logs)
 * - 5-minute expiration
 * - 60-second resend cooldown
 * - Max 5 verification attempts (auto-invalidates on lockout)
 * - Invalidation of previous active OTPs whenever a new OTP is issued
 * - Per-user and per-IP rate limiting for generation and verification
 * - Immediate invalidation if SMTP delivery fails (never fakes sent status)
 */
class OtpService
{
    public const PURPOSE_REGISTRATION = 'registration';
    public const PURPOSE_PASSWORD_RESET = 'password_reset';
    public const PURPOSE_EMAIL_CHANGE = 'email_change';

    private EmailOtp $otpModel;
    private MailService $mailService;
    private array $otpConfig;
    private string $appSecret;

    public function __construct(?EmailOtp $otpModel = null, ?MailService $mailService = null)
    {
        $appConfig = require dirname(__DIR__) . '/config/app.php';
        $this->otpModel = $otpModel ?? new EmailOtp();
        $this->mailService = $mailService ?? new MailService();
        $this->otpConfig = $appConfig['otp'];
        $this->appSecret = (string) $appConfig['security']['app_secret'];
    }

    public function generateSixDigitOtp(): string
    {
        return sprintf('%06d', random_int(0, 999999));
    }

    public function hashOtp(int $userId, string $purpose, string $email, string $otp): string
    {
        $normalizedEmail = strtolower(trim($email));
        $payload = "{$userId}|{$purpose}|{$normalizedEmail}|{$otp}";
        return hash_hmac('sha256', $payload, $this->appSecret);
    }

    public static function maskEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if (!str_contains($email, '@')) {
            return '***';
        }
        [$local, $domain] = explode('@', $email, 2);
        $len = strlen($local);
        if ($len <= 1) {
            $maskedLocal = '*';
        } elseif ($len === 2) {
            $maskedLocal = $local[0] . '*';
        } elseif ($len <= 4) {
            $maskedLocal = substr($local, 0, 1) . str_repeat('*', $len - 2) . substr($local, -1);
        } else {
            $maskedLocal = substr($local, 0, 2) . str_repeat('*', min(6, $len - 3)) . substr($local, -1);
        }
        return "{$maskedLocal}@{$domain}";
    }

    /**
     * Generates a fresh 6-digit OTP, invalidates previous OTPs, and delivers it via SMTP.
     * Never exposes the raw OTP in the returned array.
     *
     * @return array{
     *   success: bool,
     *   code?: string,
     *   message: string,
     *   masked_email?: string,
     *   expires_in_seconds?: int,
     *   resend_cooldown_seconds?: int,
     *   retry_after?: int
     * }
     */
    public function issueAndSend(
        int $userId,
        string $recipientName,
        string $email,
        string $purpose,
        string $ipAddress = '127.0.0.1',
        bool $bypassCooldown = false
    ): array {
        $email = strtolower(trim($email));
        $validPurposes = [
            self::PURPOSE_REGISTRATION,
            self::PURPOSE_PASSWORD_RESET,
            self::PURPOSE_EMAIL_CHANGE,
        ];
        if (!in_array($purpose, $validPurposes, true)) {
            return ['success' => false, 'code' => 'invalid_purpose', 'message' => 'Invalid OTP purpose.'];
        }

        $maxRequests = (int) $this->otpConfig['rate_limit_max_requests'];
        $windowSeconds = (int) $this->otpConfig['rate_limit_window_seconds'];
        $userRateKey = "otp_send:{$purpose}:u{$userId}";
        $ipRateKey = "otp_send:{$purpose}:ip:" . sha1($ipAddress);

        $userLimit = check_rate_limit($userRateKey, $maxRequests, $windowSeconds);
        if (!$userLimit['allowed']) {
            return [
                'success' => false,
                'code' => 'rate_limited',
                'message' => 'Too many OTP requests. Please wait before requesting another code.',
                'retry_after' => $userLimit['retry_after'],
            ];
        }

        $ipLimit = check_rate_limit($ipRateKey, $maxRequests * 3, $windowSeconds);
        if (!$ipLimit['allowed']) {
            return [
                'success' => false,
                'code' => 'rate_limited',
                'message' => 'Too many OTP requests from this network. Please try again later.',
                'retry_after' => $ipLimit['retry_after'],
            ];
        }

        // Enforce 60-second resend cooldown
        $cooldownSeconds = (int) $this->otpConfig['resend_cooldown_seconds'];
        if (!$bypassCooldown) {
            $latest = $this->otpModel->findLatestCreated($userId, $purpose);
            if ($latest && empty($latest['verified_at'])) {
                $createdTs = strtotime((string) $latest['created_at']);
                if ($createdTs !== false) {
                    $elapsed = time() - $createdTs;
                    if ($elapsed < $cooldownSeconds) {
                        $remaining = max(1, $cooldownSeconds - $elapsed);
                        return [
                            'success' => false,
                            'code' => 'cooldown_active',
                            'message' => "Please wait {$remaining} seconds before requesting a new OTP.",
                            'retry_after' => $remaining,
                        ];
                    }
                }
            }
        }

        // Invalidate all prior active OTPs for this user and purpose
        $this->otpModel->invalidateActiveForUser($userId, $purpose);

        $expiryMinutes = (int) $this->otpConfig['expiry_minutes'];
        $maxAttempts = (int) $this->otpConfig['max_attempts'];
        $otp = $this->generateSixDigitOtp();
        $otpHash = $this->hashOtp($userId, $purpose, $email, $otp);
        $expiresAt = date('Y-m-d H:i:s', time() + ($expiryMinutes * 60));

        $otpId = $this->otpModel->create(
            $userId,
            $email,
            $otpHash,
            $purpose,
            $expiresAt,
            $maxAttempts,
            $ipAddress
        );

        // Render matching professional email template
        $template = $this->renderTemplate($purpose, $recipientName, $otp, $expiryMinutes, $email);

        // Deliver over real SMTP
        $delivery = $this->mailService->send(
            $email,
            $recipientName,
            $template['subject'],
            $template['html'],
            $template['text']
        );

        if (!$delivery['sent']) {
            // Remove undelivered OTP so no ghost code or false resend cooldown remains, and never fake success
            $this->otpModel->deleteById($otpId);
            return [
                'success' => false,
                'code' => $delivery['code'] ?? 'smtp_send_failed',
                'message' => $delivery['error'] ?? 'Failed to send verification email.',
            ];
        }

        record_rate_limit_attempt($userRateKey, $maxRequests, $windowSeconds);
        record_rate_limit_attempt($ipRateKey, $maxRequests * 3, $windowSeconds);

        return [
            'success' => true,
            'message' => 'A 6-digit verification OTP has been sent to your email address.',
            'masked_email' => self::maskEmail($email),
            'expires_in_seconds' => $expiryMinutes * 60,
            'resend_cooldown_seconds' => $cooldownSeconds,
        ];
    }

    /**
     * Verifies a user-submitted 6-digit OTP against the latest active hashed OTP.
     *
     * @return array{
     *   verified: bool,
     *   code?: string,
     *   message: string,
     *   otp_id?: int,
     *   attempts_remaining?: int,
     *   retry_after?: int
     * }
     */
    public function verify(
        int $userId,
        string $email,
        string $purpose,
        string $submittedOtp,
        string $ipAddress = '127.0.0.1'
    ): array {
        $email = strtolower(trim($email));
        $submittedOtp = trim($submittedOtp);

        if (preg_match('/^\d{6}$/', $submittedOtp) !== 1) {
            return [
                'verified' => false,
                'code' => 'invalid_otp_format',
                'message' => 'Please enter a valid 6-digit numeric OTP.',
            ];
        }

        $verifyRateKey = "otp_verify:{$purpose}:u{$userId}";
        $maxVerifyLimit = max(5, (int) $this->otpConfig['max_attempts'] * 2);
        $windowSeconds = (int) $this->otpConfig['rate_limit_window_seconds'];
        $rateStatus = check_rate_limit($verifyRateKey, $maxVerifyLimit, $windowSeconds);
        if (!$rateStatus['allowed']) {
            return [
                'verified' => false,
                'code' => 'rate_limited',
                'message' => 'Too many failed verification attempts. Please wait and request a new OTP.',
                'retry_after' => $rateStatus['retry_after'],
            ];
        }

        $record = $this->otpModel->findLatestActive($userId, $purpose);
        if (!$record) {
            record_rate_limit_attempt($verifyRateKey, $maxVerifyLimit, $windowSeconds);
            return [
                'verified' => false,
                'code' => 'otp_not_found',
                'message' => 'No active OTP found. Please request a new verification code.',
            ];
        }

        // Check email binding
        if (strtolower((string) $record['email']) !== $email) {
            record_rate_limit_attempt($verifyRateKey, $maxVerifyLimit, $windowSeconds);
            return [
                'verified' => false,
                'code' => 'otp_mismatch',
                'message' => 'OTP does not match this email address. Please request a new code.',
            ];
        }

        // Check expiry
        $expiresTs = strtotime((string) $record['expires_at']);
        if ($expiresTs === false || $expiresTs <= time()) {
            $this->otpModel->invalidateById((int) $record['id']);
            return [
                'verified' => false,
                'code' => 'otp_expired',
                'message' => 'This OTP has expired. Please request a new verification code.',
            ];
        }

        // Check max attempts
        if ((int) $record['attempts'] >= (int) $record['max_attempts']) {
            $this->otpModel->invalidateById((int) $record['id']);
            return [
                'verified' => false,
                'code' => 'otp_max_attempts',
                'message' => 'Maximum verification attempts reached. Please request a new OTP.',
            ];
        }

        $expectedHash = $this->hashOtp($userId, $purpose, $email, $submittedOtp);
        if (!hash_equals((string) $record['otp_hash'], $expectedHash)) {
            $updated = $this->otpModel->incrementAttempts((int) $record['id']);
            record_rate_limit_attempt($verifyRateKey, $maxVerifyLimit, $windowSeconds);

            $remaining = max(0, (int) $updated['max_attempts'] - (int) $updated['attempts']);
            if ($remaining === 0) {
                return [
                    'verified' => false,
                    'code' => 'otp_max_attempts',
                    'message' => 'Maximum verification attempts exceeded. This OTP has been invalidated. Please request a new code.',
                    'attempts_remaining' => 0,
                ];
            }

            return [
                'verified' => false,
                'code' => 'otp_invalid',
                'message' => "Incorrect OTP. You have {$remaining} attempt(s) remaining.",
                'attempts_remaining' => $remaining,
            ];
        }

        // Valid OTP: mark verified (single-use) and clear verify throttle
        $this->otpModel->markVerified((int) $record['id']);
        clear_rate_limit($verifyRateKey);

        return [
            'verified' => true,
            'message' => 'OTP verified successfully.',
            'otp_id' => (int) $record['id'],
        ];
    }

    /**
     * @return array{subject: string, html: string, text: string}
     */
    private function renderTemplate(
        string $purpose,
        string $recipientName,
        string $otp,
        int $expiryMinutes,
        string $email
    ): array {
        $templateDir = dirname(__DIR__) . '/templates/emails';

        return match ($purpose) {
            self::PURPOSE_REGISTRATION => (require $templateDir . '/account_verification_otp.php')($recipientName, $otp, $expiryMinutes),
            self::PURPOSE_PASSWORD_RESET => (require $templateDir . '/password_recovery_otp.php')($recipientName, $otp, $expiryMinutes),
            self::PURPOSE_EMAIL_CHANGE => (require $templateDir . '/email_change_otp.php')($recipientName, $otp, $expiryMinutes, $email),
            default => throw new \InvalidArgumentException('Unsupported OTP email template purpose'),
        };
    }
}
