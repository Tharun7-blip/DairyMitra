<?php
declare(strict_types=1);

namespace DairyMitra\Services;

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;
use DairyMitra\Models\EmailOtp;
use DairyMitra\Models\Farmer;
use DairyMitra\Models\PasswordResetToken;
use DairyMitra\Models\User;
use Throwable;

/**
 * Authentication, Email OTP Verification, Password Recovery & Email Change Service
 */
class AuthService
{
    private Database $db;
    private User $userModel;
    private Farmer $farmerModel;
    private EmailOtp $otpModel;
    private PasswordResetToken $resetTokenModel;
    private MailService $mailService;
    private OtpService $otpService;
    private array $securityConfig;

    public function __construct(
        ?Database $db = null,
        ?User $userModel = null,
        ?Farmer $farmerModel = null,
        ?OtpService $otpService = null,
        ?PasswordResetToken $resetTokenModel = null,
        ?MailService $mailService = null
    ) {
        $appConfig = require dirname(__DIR__) . '/config/app.php';
        $this->db = $db ?? Database::getInstance();
        $this->userModel = $userModel ?? new User($this->db);
        $this->farmerModel = $farmerModel ?? new Farmer($this->db);
        $this->otpModel = new EmailOtp($this->db);
        $this->resetTokenModel = $resetTokenModel ?? new PasswordResetToken($this->db);
        $this->mailService = $mailService ?? new MailService();
        $this->otpService = $otpService ?? new OtpService($this->otpModel, $this->mailService);
        $this->securityConfig = $appConfig['security'];
    }

    /**
     * Registers a new farmer account in pending_verification state and attempts to send a 6-digit OTP.
     * Never marks email as verified without actual OTP verification.
     * Never claims SMTP delivery succeeded if sending failed.
     *
     * @return array{success: bool, status: int, message: string, data?: array, errors?: array}
     */
    public function registerFarmer(array $input, string $ipAddress): array
    {
        $rateKey = 'auth_register:ip:' . sha1($ipAddress);
        $maxAttempts = max(10, (int) $this->securityConfig['rate_limit_max_attempts'] * 2);
        $windowSeconds = (int) $this->securityConfig['rate_limit_window_seconds'];

        $limit = check_rate_limit($rateKey, $maxAttempts, $windowSeconds);
        if (!$limit['allowed']) {
            return [
                'success' => false,
                'status' => 429,
                'message' => 'Too many registration attempts. Please try again later.',
                'errors' => ['retry_after' => $limit['retry_after']],
            ];
        }

        $fullName = sanitize_string($input['full_name'] ?? '', 120);
        $mobile = normalize_indian_mobile($input['mobile'] ?? '');
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');

        if ($mobile === null) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['mobile' => 'Mobile must be a valid 10-digit Indian mobile number'],
            ];
        }

        $dupErrors = [];
        if ($this->userModel->mobileExists($mobile, 'farmer')) {
            $dupErrors['mobile'] = 'This mobile number is already registered for a farmer account.';
        }
        if ($this->userModel->emailExistsExcludingUser($email, null, 'farmer')) {
            $dupErrors['email'] = 'This email address is already registered for a farmer account.';
        }
        if (!empty($dupErrors)) {
            record_rate_limit_attempt($rateKey, $maxAttempts, $windowSeconds);
            return [
                'success' => false,
                'status' => 409,
                'message' => 'An account with these details already exists.',
                'errors' => $dupErrors,
            ];
        }

        $passwordHash = Auth::hashPassword($password);

        try {
            $this->db->beginTransaction();

            $userId = $this->userModel->createFarmerUser($fullName, $mobile, $email, $passwordHash);

            $farmerProfile = [
                'village' => $input['village'] ?? null,
                'taluka' => $input['taluka'] ?? null,
                'district' => $input['district'] ?? null,
                'state' => $input['state'] ?? null,
                'pincode' => $input['pincode'] ?? null,
                'dairy_name' => $input['dairy_name'] ?? null,
                'preferred_language' => $input['preferred_language'] ?? 'en',
            ];
            $this->farmerModel->createForUser($userId, $farmerProfile);

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            app_log('error', 'Farmer registration transaction failed', [
                'error' => $e->getMessage(),
            ]);
            return [
                'success' => false,
                'status' => 500,
                'message' => 'Unable to complete registration right now. Please try again.',
            ];
        }

        record_rate_limit_attempt($rateKey, $maxAttempts, $windowSeconds);

        // Attempt to generate and send the initial registration verification OTP
        $otpResult = $this->otpService->issueAndSend(
            $userId,
            $fullName,
            $email,
            OtpService::PURPOSE_REGISTRATION,
            $ipAddress,
            true
        );

        $created = $this->userModel->findById($userId);

        $responseData = [
            'user' => User::sanitizeForApi($created ?? []),
            'requires_email_verification' => true,
            'masked_email' => OtpService::maskEmail($email),
            'otp_sent' => (bool) $otpResult['success'],
        ];

        if ($otpResult['success']) {
            $responseData['expires_in_seconds'] = $otpResult['expires_in_seconds'] ?? 300;
            $responseData['resend_cooldown_seconds'] = $otpResult['resend_cooldown_seconds'] ?? 60;
            $message = 'Registration successful. A 6-digit verification OTP has been sent to your email address.';
        } else {
            $responseData['otp_delivery_code'] = $otpResult['code'] ?? 'smtp_send_failed';
            $responseData['otp_delivery_error'] = $otpResult['message'] ?? 'Verification email could not be delivered.';
            $message = 'Account created (pending verification), but the verification email could not be sent. Please check SMTP configuration or request a new OTP.';
        }

        return [
            'success' => true,
            'status' => 201,
            'message' => $message,
            'data' => $responseData,
        ];
    }

    /**
     * Verifies registration email OTP and activates the farmer account.
     */
    public function verifyRegistrationEmail(string $email, string $otp, string $ipAddress): array
    {
        $normalizedEmail = strtolower(trim($email));
        $user = $this->userModel->findByEmail($normalizedEmail);

        if (!$user || !empty($user['is_demo'])) {
            return [
                'success' => false,
                'status' => 400,
                'message' => 'Invalid verification request or OTP.',
                'errors' => ['otp' => 'invalid_request'],
            ];
        }

        if ($user['status'] === 'suspended' || $user['status'] === 'inactive') {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'This account is not eligible for email verification.',
                'errors' => ['account_status' => $user['status']],
            ];
        }

        if ((int) $user['email_verified'] === 1 && $user['status'] === 'active') {
            return [
                'success' => true,
                'status' => 200,
                'message' => 'Your email address is already verified. You can log in now.',
                'data' => [
                    'already_verified' => true,
                    'user' => User::sanitizeForApi($user),
                ],
            ];
        }

        $verifyResult = $this->otpService->verify(
            (int) $user['id'],
            $normalizedEmail,
            OtpService::PURPOSE_REGISTRATION,
            $otp,
            $ipAddress
        );

        if (!$verifyResult['verified']) {
            return $this->mapOtpVerifyFailure($verifyResult);
        }

        try {
            $this->db->beginTransaction();
            $this->userModel->markEmailVerifiedAndActivate((int) $user['id']);
            $this->otpModel->invalidateActiveForUser((int) $user['id'], OtpService::PURPOSE_REGISTRATION);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            app_log('error', 'Failed to activate account after email verification', [
                'user_id' => $user['id'],
                'error' => $e->getMessage(),
            ]);
            return [
                'success' => false,
                'status' => 500,
                'message' => 'Verification succeeded but account activation failed. Please try again.',
            ];
        }

        $activatedUser = $this->userModel->findById((int) $user['id']);

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Email verified successfully. Your DairyMitra account is now active and you can log in.',
            'data' => [
                'email_verified' => true,
                'user' => User::sanitizeForApi($activatedUser ?? $user),
            ],
        ];
    }

    /**
     * Resends registration verification OTP with 60s cooldown, prior OTP invalidation & rate limiting.
     */
    public function resendRegistrationOtp(string $email, string $ipAddress): array
    {
        $normalizedEmail = strtolower(trim($email));
        $user = $this->userModel->findByEmail($normalizedEmail);

        if (!$user || !empty($user['is_demo'])) {
            return [
                'success' => false,
                'status' => 400,
                'message' => 'Unable to resend verification OTP for this email address.',
                'errors' => ['email' => 'not_eligible'],
            ];
        }

        if ((int) $user['email_verified'] === 1 && $user['status'] === 'active') {
            return [
                'success' => false,
                'status' => 400,
                'message' => 'This email address is already verified. Please log in.',
                'errors' => ['email_verification' => 'already_verified'],
            ];
        }

        if ($user['status'] !== 'pending_verification') {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'This account is not eligible for email verification.',
                'errors' => ['account_status' => $user['status']],
            ];
        }

        $result = $this->otpService->issueAndSend(
            (int) $user['id'],
            (string) $user['full_name'],
            $normalizedEmail,
            OtpService::PURPOSE_REGISTRATION,
            $ipAddress
        );

        if (!$result['success']) {
            return $this->mapOtpSendFailure($result);
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => $result['message'],
            'data' => [
                'masked_email' => $result['masked_email'],
                'expires_in_seconds' => $result['expires_in_seconds'],
                'resend_cooldown_seconds' => $result['resend_cooldown_seconds'],
            ],
        ];
    }

    /**
     * Initiates password recovery via Email OTP.
     * Uses safe non-enumerating responses so attackers cannot probe whether an email is registered.
     */
    public function forgotPassword(string $email, string $ipAddress): array
    {
        $normalizedEmail = strtolower(trim($email));

        // Rate limit by IP before touching accounts
        $ipKey = 'auth_forgot:ip:' . sha1($ipAddress);
        $maxAttempts = max(5, (int) $this->securityConfig['rate_limit_max_attempts'] * 2);
        $windowSeconds = (int) $this->securityConfig['rate_limit_window_seconds'];
        $ipLimit = check_rate_limit($ipKey, $maxAttempts, $windowSeconds);
        if (!$ipLimit['allowed']) {
            return [
                'success' => false,
                'status' => 429,
                'message' => 'Too many password recovery requests. Please try again later.',
                'errors' => ['retry_after' => $ipLimit['retry_after']],
            ];
        }

        // Verify SMTP capability before account lookup so unconfigured mail never leaks account existence or fakes delivery
        if (!$this->mailService->canAttemptDelivery()) {
            return [
                'success' => false,
                'status' => 503,
                'message' => 'Email delivery is not configured on this server. Password recovery emails cannot be sent right now.',
                'errors' => ['code' => 'smtp_not_configured'],
            ];
        }

        record_rate_limit_attempt($ipKey, $maxAttempts, $windowSeconds);

        $genericMessage = 'If an active DairyMitra account is registered with this email address, a 6-digit password recovery OTP has been sent.';
        $appConfig = require dirname(__DIR__) . '/config/app.php';
        $expirySeconds = (int) $appConfig['otp']['expiry_minutes'] * 60;
        $cooldownSeconds = (int) $appConfig['otp']['resend_cooldown_seconds'];

        $user = $this->userModel->findByEmail($normalizedEmail);
        if (
            !$user
            || !empty($user['is_demo'])
            || $user['status'] !== 'active'
            || (int) $user['email_verified'] !== 1
        ) {
            // Safe identical response without revealing account existence
            return [
                'success' => true,
                'status' => 200,
                'message' => $genericMessage,
                'data' => [
                    'masked_email' => OtpService::maskEmail($normalizedEmail),
                    'expires_in_seconds' => $expirySeconds,
                    'resend_cooldown_seconds' => $cooldownSeconds,
                ],
            ];
        }

        $sendResult = $this->otpService->issueAndSend(
            (int) $user['id'],
            (string) $user['full_name'],
            $normalizedEmail,
            OtpService::PURPOSE_PASSWORD_RESET,
            $ipAddress
        );

        if (!$sendResult['success']) {
            $code = $sendResult['code'] ?? '';
            if ($code === 'smtp_not_configured' || $code === 'smtp_send_failed' || $code === 'phpmailer_missing') {
                return [
                    'success' => false,
                    'status' => 503,
                    'message' => 'Unable to deliver password recovery email right now. Please try again later.',
                    'errors' => ['code' => $code],
                ];
            }
            if ($code === 'cooldown_active' || $code === 'rate_limited') {
                return $this->mapOtpSendFailure($sendResult);
            }
            return [
                'success' => false,
                'status' => 400,
                'message' => $sendResult['message'],
                'errors' => ['code' => $code],
            ];
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => $genericMessage,
            'data' => [
                'masked_email' => $sendResult['masked_email'],
                'expires_in_seconds' => $sendResult['expires_in_seconds'],
                'resend_cooldown_seconds' => $sendResult['resend_cooldown_seconds'],
            ],
        ];
    }

    /**
     * Verifies password recovery OTP and issues a short-lived single-use hashed reset_token.
     */
    public function verifyResetOtp(string $email, string $otp, string $ipAddress): array
    {
        $normalizedEmail = strtolower(trim($email));
        $user = $this->userModel->findByEmail($normalizedEmail);

        if (!$user || !empty($user['is_demo']) || $user['status'] !== 'active') {
            return [
                'success' => false,
                'status' => 400,
                'message' => 'Invalid or expired password recovery OTP.',
                'errors' => ['code' => 'otp_invalid'],
            ];
        }

        $verifyResult = $this->otpService->verify(
            (int) $user['id'],
            $normalizedEmail,
            OtpService::PURPOSE_PASSWORD_RESET,
            $otp,
            $ipAddress
        );

        if (!$verifyResult['verified']) {
            return $this->mapOtpVerifyFailure($verifyResult);
        }

        $plainResetToken = bin2hex(random_bytes(32));
        $resetTokenHash = hash('sha256', $plainResetToken);
        $ttlSeconds = 900; // 15 minutes to complete password reset
        $expiresAt = date('Y-m-d H:i:s', time() + $ttlSeconds);

        $this->resetTokenModel->create((int) $user['id'], $resetTokenHash, $expiresAt, $ipAddress);

        return [
            'success' => true,
            'status' => 200,
            'message' => 'OTP verified successfully. You may now set a new password.',
            'data' => [
                'reset_token' => $plainResetToken,
                'expires_in_seconds' => $ttlSeconds,
            ],
        ];
    }

    /**
     * Resets password using a verified single-use reset_token.
     * Hashes new password, invalidates reset authorization & OTPs, and revokes all active sessions.
     */
    public function resetPassword(string $email, string $resetToken, string $newPassword): array
    {
        $normalizedEmail = strtolower(trim($email));
        $user = $this->userModel->findByEmail($normalizedEmail);

        if (!$user || !empty($user['is_demo']) || $user['status'] !== 'active') {
            return [
                'success' => false,
                'status' => 400,
                'message' => 'Invalid or expired password reset authorization.',
                'errors' => ['reset_token' => 'invalid_or_expired'],
            ];
        }

        $tokenRecord = $this->resetTokenModel->findValid((int) $user['id'], $resetToken);
        if (!$tokenRecord) {
            return [
                'success' => false,
                'status' => 400,
                'message' => 'Invalid or expired password reset authorization. Please verify a new OTP.',
                'errors' => ['reset_token' => 'invalid_or_expired'],
            ];
        }

        $newHash = Auth::hashPassword($newPassword);

        try {
            $this->db->beginTransaction();

            $this->userModel->updatePassword((int) $user['id'], $newHash);
            $this->resetTokenModel->markUsed((int) $tokenRecord['id']);
            $this->resetTokenModel->invalidateActiveForUser((int) $user['id']);
            $this->otpModel->invalidateActiveForUser((int) $user['id'], OtpService::PURPOSE_PASSWORD_RESET);
            $revokedSessions = Auth::revokeAllUserTokens((int) $user['id']);

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            app_log('error', 'Password reset transaction failed', [
                'user_id' => $user['id'],
                'error' => $e->getMessage(),
            ]);
            return [
                'success' => false,
                'status' => 500,
                'message' => 'Unable to reset password right now. Please try again.',
            ];
        }

        // Clear any prior login rate limit for this user's mobile
        if (!empty($user['mobile'])) {
            clear_rate_limit('auth_login:mobile:' . sha1((string) $user['mobile']));
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Password reset successfully. All existing sessions have been signed out. Please log in with your new password.',
            'data' => [
                'password_updated' => true,
                'revoked_sessions' => $revokedSessions,
            ],
        ];
    }

    /**
     * Initiates an authenticated email change by sending a 6-digit OTP to the new email.
     * Preserves the existing verified email until the new address is verified.
     */
    public function requestEmailChange(int $userId, string $newEmail, string $ipAddress): array
    {
        $normalizedNew = strtolower(trim($newEmail));
        $user = $this->userModel->findById($userId);

        if (!$user || !empty($user['is_demo'])) {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Account is not authorized to change email address.',
            ];
        }

        $currentEmail = strtolower(trim((string) ($user['email'] ?? '')));
        if ($normalizedNew === $currentEmail) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Validation failed',
                'errors' => ['new_email' => 'New email address must be different from your current email address.'],
            ];
        }

        if ($this->userModel->emailExistsExcludingUser($normalizedNew, $userId)) {
            return [
                'success' => false,
                'status' => 409,
                'message' => 'This email address is already associated with another DairyMitra account.',
                'errors' => ['new_email' => 'This email address is already registered.'],
            ];
        }

        $sendResult = $this->otpService->issueAndSend(
            $userId,
            (string) $user['full_name'],
            $normalizedNew,
            OtpService::PURPOSE_EMAIL_CHANGE,
            $ipAddress
        );

        if (!$sendResult['success']) {
            return $this->mapOtpSendFailure($sendResult);
        }

        $this->userModel->setPendingEmail($userId, $normalizedNew);

        return [
            'success' => true,
            'status' => 200,
            'message' => 'A 6-digit verification OTP has been sent to your new email address. Your current verified email remains active until verification completes.',
            'data' => [
                'current_email' => $currentEmail,
                'masked_new_email' => $sendResult['masked_email'],
                'expires_in_seconds' => $sendResult['expires_in_seconds'],
                'resend_cooldown_seconds' => $sendResult['resend_cooldown_seconds'],
            ],
        ];
    }

    /**
     * Completes an authenticated email change after verifying the OTP sent to `pending_email`.
     */
    public function verifyNewEmail(int $userId, string $otp, ?string $submittedNewEmail, string $ipAddress): array
    {
        $user = $this->userModel->findById($userId);
        if (!$user || !empty($user['is_demo'])) {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Account is not authorized to change email address.',
            ];
        }

        $pendingEmail = strtolower(trim((string) ($user['pending_email'] ?? '')));
        if ($pendingEmail === '') {
            return [
                'success' => false,
                'status' => 400,
                'message' => 'No pending email change request found. Please request a new email change first.',
                'errors' => ['pending_email' => 'none'],
            ];
        }

        if ($submittedNewEmail !== null && trim($submittedNewEmail) !== '') {
            if (strtolower(trim($submittedNewEmail)) !== $pendingEmail) {
                return [
                    'success' => false,
                    'status' => 400,
                    'message' => 'The submitted email does not match your pending email change request.',
                    'errors' => ['new_email' => 'mismatch'],
                ];
            }
        }

        $verifyResult = $this->otpService->verify(
            $userId,
            $pendingEmail,
            OtpService::PURPOSE_EMAIL_CHANGE,
            $otp,
            $ipAddress
        );

        if (!$verifyResult['verified']) {
            return $this->mapOtpVerifyFailure($verifyResult);
        }

        try {
            $this->db->beginTransaction();

            // Re-check uniqueness atomically inside transaction
            if ($this->userModel->emailExistsExcludingUser($pendingEmail, $userId)) {
                $this->db->rollBack();
                return [
                    'success' => false,
                    'status' => 409,
                    'message' => 'This email address is already registered to another account.',
                    'errors' => ['new_email' => 'already_registered'],
                ];
            }

            $this->userModel->confirmPendingEmail($userId, $pendingEmail);
            $this->otpModel->invalidateActiveForUser($userId, OtpService::PURPOSE_EMAIL_CHANGE);

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            app_log('error', 'Failed to finalize email change', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
            return [
                'success' => false,
                'status' => 500,
                'message' => 'Unable to update email address right now. Please try again.',
            ];
        }

        $updatedUser = $this->userModel->findById($userId);

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Your email address has been verified and updated successfully.',
            'data' => [
                'user' => User::sanitizeForApi($updatedUser ?? $user),
            ],
        ];
    }

    /**
     * Authenticates a user using phone or email and password, strictly enforcing portal role separation.
     * When portal is 'admin', checks ONLY admin accounts. Never falls back to farmer.
     * When portal is 'farmer', checks ONLY farmer accounts. Never falls back to admin.
     *
     * @return array{success: bool, status: int, message: string, data?: array, errors?: array}
     */
    public function login(
        string $rawIdentifier,
        string $password,
        string $clientType = 'web',
        ?string $deviceName = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = '',
        string $portalRole = 'farmer'
    ): array {
        $portal = strtolower(trim($portalRole)) === 'admin' ? 'admin' : 'farmer';
        $identifier = trim($rawIdentifier);

        $maxAttempts = (int) $this->securityConfig['rate_limit_max_attempts'];
        $windowSeconds = (int) $this->securityConfig['rate_limit_window_seconds'];

        $ipKey = 'auth_login:ip:' . sha1($ipAddress . ':' . $portal);
        $identKey = $identifier !== '' ? 'auth_login:ident:' . sha1($portal . ':' . strtolower($identifier)) : null;

        $ipLimit = check_rate_limit($ipKey, $maxAttempts * 3, $windowSeconds);
        if (!$ipLimit['allowed']) {
            return [
                'success' => false,
                'status' => 429,
                'message' => 'Too many failed login attempts. Please wait before trying again.',
                'errors' => ['retry_after' => $ipLimit['retry_after']],
            ];
        }

        if ($identKey !== null) {
            $identLimit = check_rate_limit($identKey, $maxAttempts, $windowSeconds);
            if (!$identLimit['allowed']) {
                return [
                    'success' => false,
                    'status' => 429,
                    'message' => 'Too many failed login attempts for this account. Please try again later.',
                    'errors' => ['retry_after' => $identLimit['retry_after']],
                ];
            }
        }

        if ($identifier === '' || $password === '') {
            record_rate_limit_attempt($ipKey, $maxAttempts * 3, $windowSeconds);
            return [
                'success' => false,
                'status' => 401,
                'message' => 'Invalid mobile number/email or password.',
            ];
        }

        // Strictly query ONLY by the target portal role. Zero fallback to other roles!
        $user = $this->userModel->findByIdentifier($identifier, $portal);

        if (!$user || !empty($user['is_demo']) || !Auth::verifyPassword($password, (string) $user['password_hash'])) {
            record_rate_limit_attempt($ipKey, $maxAttempts * 3, $windowSeconds);
            if ($identKey !== null) {
                record_rate_limit_attempt($identKey, $maxAttempts, $windowSeconds);
            }
            return [
                'success' => false,
                'status' => 401,
                'message' => 'Invalid mobile number/email or password.',
            ];
        }

        if (Auth::needsRehash((string) $user['password_hash'])) {
            $this->userModel->updatePassword((int) $user['id'], Auth::hashPassword($password));
        }

        if ($user['status'] === 'suspended') {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Your account has been suspended. Please contact DairyMitra support.',
                'errors' => ['account_status' => 'suspended'],
            ];
        }

        if ($user['status'] === 'inactive') {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Your account is currently inactive. Please contact DairyMitra support.',
                'errors' => ['account_status' => 'inactive'],
            ];
        }

        if (
            $user['role'] === 'farmer'
            && ($user['status'] === 'pending_verification' || empty($user['email_verified']))
        ) {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Please verify your email address before logging in.',
                'errors' => [
                    'email_verification' => 'pending',
                    'masked_email' => !empty($user['email']) ? OtpService::maskEmail((string) $user['email']) : null,
                ],
            ];
        }

        $tokenData = Auth::issueToken(
            (int) $user['id'],
            $clientType,
            $deviceName,
            $ipAddress,
            $userAgent,
            false
        );

        $this->userModel->updateLastLogin((int) $user['id']);
        clear_rate_limit($ipKey);
        if ($identKey !== null) {
            clear_rate_limit($identKey);
        }

        $freshUser = $this->userModel->findById((int) $user['id']);
        $subscription = ($portal === 'farmer' && isset($freshUser['farmer_id']) && $freshUser['farmer_id'] !== null)
            ? $this->getActiveSubscriptionSummary((int) $freshUser['farmer_id'])
            : ['plan_code' => 'none', 'plan_name' => 'N/A', 'is_premium' => false, 'status' => 'none'];

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Login successful.',
            'data' => [
                'token' => $tokenData['token'],
                'token_type' => $tokenData['token_type'],
                'expires_at' => $tokenData['expires_at'],
                'portal' => $portal,
                'user' => User::sanitizeForApi($freshUser ?? $user),
                'subscription' => $subscription,
            ],
        ];
    }

    /**
     * Revokes only the current bearer token by default, or all sessions when $logoutAll = true.
     */
    public function logout(int $userId, string $currentToken, bool $logoutAll = false): array
    {
        if ($logoutAll) {
            $revokedCount = Auth::revokeAllUserTokens($userId);
            return [
                'success' => true,
                'status' => 200,
                'message' => 'Logged out from all devices successfully.',
                'data' => ['revoked_sessions' => $revokedCount],
            ];
        }

        Auth::revokeToken($currentToken);
        return [
            'success' => true,
            'status' => 200,
            'message' => 'Logged out successfully.',
            'data' => ['revoked_sessions' => 1],
        ];
    }

    /**
     * Checks whether demo login is enabled (requires both env config and DB system_settings).
     */
    public function isDemoLoginEnabled(): bool
    {
        $appConfig = require dirname(__DIR__) . '/config/app.php';
        if (empty($appConfig['demo']['enabled'])) {
            return false;
        }

        $row = $this->db->fetch(
            "SELECT setting_value FROM system_settings WHERE setting_key = 'demo_login_enabled' LIMIT 1"
        );
        if (!$row) {
            return true;
        }

        return in_array(strtolower(trim((string) $row['setting_value'])), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Allows an administrator to enable or disable Farmer Demo login dynamically.
     */
    public function setDemoLoginEnabled(bool $enabled, int $adminUserId): array
    {
        $value = $enabled ? '1' : '0';
        $this->db->execute(
            "INSERT INTO system_settings (setting_key, setting_value, updated_by)
             VALUES ('demo_login_enabled', :val, :admin_id)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)",
            [
                'val' => $value,
                'admin_id' => $adminUserId,
            ]
        );

        // If disabling farmer demo access, revoke active farmer demo tokens only
        $revokedDemoTokens = 0;
        if (!$enabled) {
            $revokedDemoTokens = $this->db->execute(
                "UPDATE auth_tokens SET revoked_at = NOW() WHERE is_demo = 1 AND demo_scope = 'farmer' AND revoked_at IS NULL"
            );
        }

        return [
            'demo_login_enabled' => $enabled,
            'farmer_demo_enabled' => $enabled,
            'admin_demo_enabled' => $this->isAdminDemoLoginEnabled(),
            'revoked_demo_sessions' => $revokedDemoTokens,
        ];
    }

    /**
     * Checks whether Admin Demo login is enabled (requires both env config and DB system_settings).
     */
    public function isAdminDemoLoginEnabled(): bool
    {
        $appConfig = require dirname(__DIR__) . '/config/app.php';
        if (empty($appConfig['demo']['admin_enabled'])) {
            return false;
        }

        $row = $this->db->fetch(
            "SELECT setting_value FROM system_settings WHERE setting_key = 'admin_demo_login_enabled' LIMIT 1"
        );
        if (!$row) {
            return true;
        }

        return in_array(strtolower(trim((string) $row['setting_value'])), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Allows an administrator to enable or disable Admin Demo login dynamically.
     */
    public function setAdminDemoLoginEnabled(bool $enabled, int $adminUserId): array
    {
        $value = $enabled ? '1' : '0';
        $this->db->execute(
            "INSERT INTO system_settings (setting_key, setting_value, updated_by)
             VALUES ('admin_demo_login_enabled', :val, :admin_id)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)",
            [
                'val' => $value,
                'admin_id' => $adminUserId,
            ]
        );

        // If disabling admin demo access, revoke active admin demo tokens only
        $revokedAdminDemoTokens = 0;
        if (!$enabled) {
            $revokedAdminDemoTokens = $this->db->execute(
                "UPDATE auth_tokens SET revoked_at = NOW() WHERE is_demo = 1 AND demo_scope = 'admin' AND revoked_at IS NULL"
            );
        }

        return [
            'demo_login_enabled' => $this->isDemoLoginEnabled(),
            'farmer_demo_enabled' => $this->isDemoLoginEnabled(),
            'admin_demo_enabled' => $enabled,
            'revoked_admin_demo_sessions' => $revokedAdminDemoTokens,
        ];
    }

    /**
     * Authenticates a visitor into the isolated, read-only Demo Farmer account.
     * Issues a short-lived hashed demo bearer token (`is_demo = 1`, `demo_scope = 'farmer'`) with rate limiting.
     */
    public function demoLogin(
        string $clientType,
        ?string $deviceName,
        string $ipAddress,
        string $userAgent
    ): array {
        $maxAttempts = max(5, (int) $this->securityConfig['rate_limit_max_attempts'] * 2);
        $windowSeconds = (int) $this->securityConfig['rate_limit_window_seconds'];
        $rateKey = 'auth_demo:ip:' . sha1($ipAddress);

        $limit = check_rate_limit($rateKey, $maxAttempts, $windowSeconds);
        if (!$limit['allowed']) {
            return [
                'success' => false,
                'status' => 429,
                'message' => 'Too many demo login requests. Please wait before trying again.',
                'errors' => ['retry_after' => $limit['retry_after']],
            ];
        }

        if (!$this->isDemoLoginEnabled()) {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Demo access is currently disabled by the administrator. Please create a free DairyMitra account.',
                'errors' => ['demo_login' => 'disabled'],
            ];
        }

        $demoUser = $this->userModel->findDemoUser();
        if (!$demoUser || empty($demoUser['farmer_id'])) {
            app_log('warning', 'Demo login requested but demo farmer account is not seeded');
            return [
                'success' => false,
                'status' => 503,
                'message' => 'Demo account is not initialized on this server yet.',
                'errors' => ['demo_login' => 'not_initialized'],
            ];
        }

        record_rate_limit_attempt($rateKey, $maxAttempts, $windowSeconds);

        try {
            $this->db->beginTransaction();

            $tokenData = Auth::issueToken(
                (int) $demoUser['id'],
                $clientType,
                $deviceName ?: 'Demo Farmer Explorer',
                $ipAddress,
                $userAgent,
                true,
                null,
                'farmer'
            );

            $this->db->execute(
                "INSERT INTO demo_sessions (auth_token_id, user_id, demo_scope, client_type, ip_address, user_agent, expires_at)
                 VALUES (:token_id, :user_id, 'farmer', :client_type, :ip_address, :user_agent, :expires_at)",
                [
                    'token_id' => $tokenData['token_id'],
                    'user_id' => (int) $demoUser['id'],
                    'client_type' => in_array($clientType, ['web', 'mobile', 'api'], true) ? $clientType : 'web',
                    'ip_address' => $ipAddress,
                    'user_agent' => substr($userAgent, 0, 255),
                    'expires_at' => $tokenData['expires_at'],
                ]
            );

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            app_log('error', 'Failed to issue demo login session', ['error' => $e->getMessage()]);
            return [
                'success' => false,
                'status' => 500,
                'message' => 'Unable to start demo session right now. Please try again.',
            ];
        }

        $subscription = $this->getActiveSubscriptionSummary((int) $demoUser['farmer_id']);

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Signed in to the DairyMitra Demo Account (read-only mode).',
            'data' => [
                'token' => $tokenData['token'],
                'token_type' => $tokenData['token_type'],
                'expires_at' => $tokenData['expires_at'],
                'is_demo' => true,
                'demo_scope' => 'farmer',
                'read_only' => true,
                'session_type' => 'demo',
                'demo_notice' => 'You are viewing the DairyMitra Demo Account (read-only). Create a free account to manage your own dairy records.',
                'user' => User::sanitizeForApi($demoUser),
                'subscription' => $subscription,
            ],
        ];
    }

    /**
     * Authenticates a visitor into the isolated, read-only Admin Demo Viewer session.
     * NEVER grants real `role = 'admin'` and NEVER authorizes real `/api/v1/admin/*` endpoints.
     */
    public function adminDemoLogin(
        string $clientType,
        ?string $deviceName,
        string $ipAddress,
        string $userAgent
    ): array {
        $maxAttempts = max(5, (int) $this->securityConfig['rate_limit_max_attempts'] * 2);
        $windowSeconds = (int) $this->securityConfig['rate_limit_window_seconds'];
        $rateKey = 'auth_admin_demo:ip:' . sha1($ipAddress);

        $limit = check_rate_limit($rateKey, $maxAttempts, $windowSeconds);
        if (!$limit['allowed']) {
            return [
                'success' => false,
                'status' => 429,
                'message' => 'Too many admin demo requests. Please wait before trying again.',
                'errors' => ['retry_after' => $limit['retry_after']],
            ];
        }

        if (!$this->isAdminDemoLoginEnabled()) {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Admin Demo access is currently disabled by the platform administrator.',
                'errors' => ['admin_demo_login' => 'disabled'],
            ];
        }

        $demoAdminUser = $this->userModel->findAdminDemoUser();
        if (!$demoAdminUser) {
            app_log('warning', 'Admin demo login requested but demo admin viewer account is not seeded');
            return [
                'success' => false,
                'status' => 503,
                'message' => 'Admin Demo account is not initialized on this server yet. Run php backend/cli/seed_demo.php.',
                'errors' => ['admin_demo_login' => 'not_initialized'],
            ];
        }

        record_rate_limit_attempt($rateKey, $maxAttempts, $windowSeconds);

        try {
            $this->db->beginTransaction();

            $tokenData = Auth::issueToken(
                (int) $demoAdminUser['id'],
                $clientType,
                $deviceName ?: 'Demo Admin Explorer',
                $ipAddress,
                $userAgent,
                true,
                null,
                'admin'
            );

            $this->db->execute(
                "INSERT INTO demo_sessions (auth_token_id, user_id, demo_scope, client_type, ip_address, user_agent, expires_at)
                 VALUES (:token_id, :user_id, 'admin', :client_type, :ip_address, :user_agent, :expires_at)",
                [
                    'token_id' => $tokenData['token_id'],
                    'user_id' => (int) $demoAdminUser['id'],
                    'client_type' => in_array($clientType, ['web', 'mobile', 'api'], true) ? $clientType : 'web',
                    'ip_address' => $ipAddress,
                    'user_agent' => substr($userAgent, 0, 255),
                    'expires_at' => $tokenData['expires_at'],
                ]
            );

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            app_log('error', 'Failed to issue admin demo login session', ['error' => $e->getMessage()]);
            return [
                'success' => false,
                'status' => 500,
                'message' => 'Unable to start Admin Demo session right now. Please try again.',
            ];
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Signed in to the DairyMitra Admin Demo (read-only mode).',
            'data' => [
                'token' => $tokenData['token'],
                'token_type' => $tokenData['token_type'],
                'expires_at' => $tokenData['expires_at'],
                'is_demo' => true,
                'demo_scope' => 'admin',
                'read_only' => true,
                'session_type' => 'admin_demo',
                'demo_notice' => 'DEMO ADMIN (Read-Only): Explore platform statistics and fictional sample data. Live platform records cannot be accessed or modified.',
                'demo_admin' => [
                    'full_name' => $demoAdminUser['full_name'],
                    'email' => $demoAdminUser['email'],
                    'is_demo' => true,
                    'demo_scope' => 'admin',
                ],
            ],
        ];
    }

    /**
     * Fetches full profile + subscription summary for an authenticated user ID.
     */
    public function getAuthenticatedProfile(int $userId): ?array
    {
        $user = $this->userModel->findById($userId);
        if (!$user) {
            return null;
        }

        $farmerId = isset($user['farmer_id']) && $user['farmer_id'] !== null ? (int) $user['farmer_id'] : null;

        return [
            'user' => User::sanitizeForApi($user),
            'subscription' => $this->getActiveSubscriptionSummary($farmerId),
        ];
    }

    public function getActiveSubscriptionSummary(?int $farmerId): array
    {
        if ($farmerId === null) {
            return [
                'plan_code' => 'free',
                'plan_name' => 'Free Plan',
                'is_premium' => false,
                'status' => 'active',
                'expiry_date' => null,
            ];
        }

        $this->db->execute(
            "UPDATE subscriptions
             SET status = 'expired'
             WHERE farmer_id = :farmer_id
               AND status = 'active'
               AND expiry_date IS NOT NULL
               AND expiry_date <= NOW()",
            ['farmer_id' => $farmerId]
        );

        $row = $this->db->fetch(
            "SELECT s.status, s.start_date, s.expiry_date, s.auto_renew, p.code, p.name, p.is_premium
             FROM subscriptions s
             INNER JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.farmer_id = :farmer_id AND s.status = 'active'
             ORDER BY p.is_premium DESC, s.expiry_date DESC, s.id DESC
             LIMIT 1",
            ['farmer_id' => $farmerId]
        );

        if (!$row) {
            return [
                'plan_code' => 'free',
                'plan_name' => 'Free Plan',
                'is_premium' => false,
                'status' => 'active',
                'start_date' => null,
                'expiry_date' => null,
                'auto_renew' => false,
            ];
        }

        return [
            'plan_code' => $row['code'],
            'plan_name' => $row['name'],
            'is_premium' => (int) $row['is_premium'] === 1,
            'status' => $row['status'],
            'start_date' => $row['start_date'],
            'expiry_date' => $row['expiry_date'],
            'auto_renew' => (int) $row['auto_renew'] === 1,
        ];
    }

    private function mapOtpSendFailure(array $otpResult): array
    {
        $code = (string) ($otpResult['code'] ?? 'otp_send_failed');
        $errors = ['code' => $code];
        if (isset($otpResult['retry_after'])) {
            $errors['retry_after'] = $otpResult['retry_after'];
        }

        $status = match ($code) {
            'cooldown_active', 'rate_limited' => 429,
            'smtp_not_configured', 'smtp_send_failed', 'phpmailer_missing' => 503,
            default => 400,
        };

        return [
            'success' => false,
            'status' => $status,
            'message' => (string) ($otpResult['message'] ?? 'Unable to send OTP.'),
            'errors' => $errors,
        ];
    }

    private function mapOtpVerifyFailure(array $verifyResult): array
    {
        $code = (string) ($verifyResult['code'] ?? 'otp_invalid');
        $errors = ['code' => $code];
        if (isset($verifyResult['attempts_remaining'])) {
            $errors['attempts_remaining'] = $verifyResult['attempts_remaining'];
        }
        if (isset($verifyResult['retry_after'])) {
            $errors['retry_after'] = $verifyResult['retry_after'];
        }

        $status = match ($code) {
            'rate_limited' => 429,
            'invalid_otp_format' => 422,
            default => 400,
        };

        return [
            'success' => false,
            'status' => $status,
            'message' => (string) ($verifyResult['message'] ?? 'OTP verification failed.'),
            'errors' => $errors,
        ];
    }
}
