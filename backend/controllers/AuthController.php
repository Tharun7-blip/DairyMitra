<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Validator;
use DairyMitra\Services\AuthService;

/**
 * AuthController: Handles /api/v1/auth/* endpoints
 * (Registration, Login, Logout, Profile, Email OTP Verification, Password Recovery, Email Change)
 */
class AuthController
{
    private AuthService $authService;

    public function __construct(?AuthService $authService = null)
    {
        $this->authService = $authService ?? new AuthService();
    }

    /**
     * POST /api/v1/auth/register
     */
    public function register(Request $request): void
    {
        $body = $request->body();

        $validator = Validator::make($body, [
            'full_name' => 'required|string|min_len:2|max_len:120',
            'mobile' => 'required|mobile',
            'email' => 'required|email|max_len:150',
            'password' => 'required|string|min_len:8|max_len:72',
            'confirm_password' => 'required|string',
            'village' => 'nullable|string|max_len:120',
            'taluka' => 'nullable|string|max_len:120',
            'district' => 'nullable|string|max_len:120',
            'state' => 'nullable|string|max_len:100',
            'pincode' => 'nullable|string|max_len:10',
            'dairy_name' => 'nullable|string|max_len:150',
            'preferred_language' => 'nullable|in:en,hi,mr,gu,kn,ta,te,pa',
        ]);

        $errors = $validator->errors();
        $password = (string) ($body['password'] ?? '');
        $confirmPassword = (string) ($body['confirm_password'] ?? '');

        if (!isset($errors['password']) && !$this->isStrongPassword($password)) {
            $errors['password'] = 'Password must be at least 8 characters and include at least one letter and one number.';
        }

        if (!isset($errors['confirm_password']) && $password !== $confirmPassword) {
            $errors['confirm_password'] = 'Confirm password does not match password.';
        }

        if (!empty($errors)) {
            Response::validationError($errors);
            return;
        }

        $result = $this->authService->registerFarmer($body, $request->ip());
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/verify-email
     */
    public function verifyEmail(Request $request): void
    {
        $body = $request->body();

        $validator = Validator::make($body, [
            'email' => 'required|email|max_len:150',
            'otp' => 'required|string|min_len:6|max_len:6',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->authService->verifyRegistrationEmail(
            (string) $body['email'],
            (string) $body['otp'],
            $request->ip()
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/resend-email-otp
     */
    public function resendEmailOtp(Request $request): void
    {
        $body = $request->body();

        $validator = Validator::make($body, [
            'email' => 'required|email|max_len:150',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->authService->resendRegistrationOtp(
            (string) $body['email'],
            $request->ip()
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/forgot-password
     */
    public function forgotPassword(Request $request): void
    {
        $body = $request->body();

        $validator = Validator::make($body, [
            'email' => 'required|email|max_len:150',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->authService->forgotPassword(
            (string) $body['email'],
            $request->ip()
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/verify-reset-otp
     */
    public function verifyResetOtp(Request $request): void
    {
        $body = $request->body();

        $validator = Validator::make($body, [
            'email' => 'required|email|max_len:150',
            'otp' => 'required|string|min_len:6|max_len:6',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->authService->verifyResetOtp(
            (string) $body['email'],
            (string) $body['otp'],
            $request->ip()
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/reset-password
     */
    public function resetPassword(Request $request): void
    {
        $body = $request->body();

        $validator = Validator::make($body, [
            'email' => 'required|email|max_len:150',
            'reset_token' => 'required|string|min_len:32|max_len:128',
            'new_password' => 'required|string|min_len:8|max_len:72',
            'confirm_password' => 'required|string',
        ]);

        $errors = $validator->errors();
        $newPassword = (string) ($body['new_password'] ?? '');
        $confirmPassword = (string) ($body['confirm_password'] ?? '');

        if (!isset($errors['new_password']) && !$this->isStrongPassword($newPassword)) {
            $errors['new_password'] = 'New password must be at least 8 characters and include at least one letter and one number.';
        }

        if (!isset($errors['confirm_password']) && $newPassword !== $confirmPassword) {
            $errors['confirm_password'] = 'Confirm password does not match new password.';
        }

        if (!empty($errors)) {
            Response::validationError($errors);
            return;
        }

        $result = $this->authService->resetPassword(
            (string) $body['email'],
            (string) $body['reset_token'],
            $newPassword
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/change-email (Authenticated)
     */
    public function changeEmail(Request $request): void
    {
        $userId = $request->userId();
        if ($userId === null) {
            Response::error('Authentication required.', 401);
            return;
        }

        $body = $request->body();
        $validator = Validator::make($body, [
            'new_email' => 'required|email|max_len:150',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->authService->requestEmailChange(
            $userId,
            (string) $body['new_email'],
            $request->ip()
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/verify-new-email (Authenticated)
     */
    public function verifyNewEmail(Request $request): void
    {
        $userId = $request->userId();
        if ($userId === null) {
            Response::error('Authentication required.', 401);
            return;
        }

        $body = $request->body();
        $validator = Validator::make($body, [
            'otp' => 'required|string|min_len:6|max_len:6',
            'new_email' => 'nullable|email|max_len:150',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->authService->verifyNewEmail(
            $userId,
            (string) $body['otp'],
            isset($body['new_email']) ? (string) $body['new_email'] : null,
            $request->ip()
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/login
     * Authenticates farmer or admin portal login depending on 'portal' parameter (defaults to 'farmer').
     */
    public function login(Request $request): void
    {
        $body = $request->body();
        $identifier = (string) ($body['identifier'] ?? $body['mobile'] ?? $body['email'] ?? $body['phone'] ?? '');
        $portal = strtolower(trim((string) ($body['portal'] ?? $body['role'] ?? 'farmer')));
        if ($portal !== 'admin') {
            $portal = 'farmer';
        }

        $validator = Validator::make(array_merge($body, ['identifier' => $identifier]), [
            'identifier' => 'required|string|min_len:3|max_len:150',
            'password' => 'required|string|min_len:1|max_len:72',
            'device_name' => 'nullable|string|max_len:100',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->authService->login(
            $identifier,
            (string) $body['password'],
            $request->clientType(),
            isset($body['device_name']) ? (string) $body['device_name'] : null,
            $request->ip(),
            $request->userAgent(),
            $portal
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/admin/login
     * Dedicated Administrator Portal login endpoint.
     */
    public function adminLogin(Request $request): void
    {
        $body = $request->body();
        $identifier = (string) ($body['identifier'] ?? $body['mobile'] ?? $body['email'] ?? $body['phone'] ?? '');

        $validator = Validator::make(array_merge($body, ['identifier' => $identifier]), [
            'identifier' => 'required|string|min_len:3|max_len:150',
            'password' => 'required|string|min_len:1|max_len:72',
            'device_name' => 'nullable|string|max_len:100',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->authService->login(
            $identifier,
            (string) $body['password'],
            $request->clientType(),
            isset($body['device_name']) ? (string) $body['device_name'] : null,
            $request->ip(),
            $request->userAgent(),
            'admin'
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/farmer/login
     * Dedicated Farmer Portal login endpoint.
     */
    public function farmerLogin(Request $request): void
    {
        $body = $request->body();
        $identifier = (string) ($body['identifier'] ?? $body['mobile'] ?? $body['email'] ?? $body['phone'] ?? '');

        $validator = Validator::make(array_merge($body, ['identifier' => $identifier]), [
            'identifier' => 'required|string|min_len:3|max_len:150',
            'password' => 'required|string|min_len:1|max_len:72',
            'device_name' => 'nullable|string|max_len:100',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->authService->login(
            $identifier,
            (string) $body['password'],
            $request->clientType(),
            isset($body['device_name']) ? (string) $body['device_name'] : null,
            $request->ip(),
            $request->userAgent(),
            'farmer'
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/demo-login
     * Dedicated read-only Demo Farmer authentication endpoint (no password in frontend).
     */
    public function demoLogin(Request $request): void
    {
        $deviceName = $request->body('device_name');
        $result = $this->authService->demoLogin(
            $request->clientType(),
            is_string($deviceName) && trim($deviceName) !== '' ? trim($deviceName) : null,
            $request->ip(),
            $request->userAgent()
        );
        $this->emitResult($result);
    }

    /**
     * POST /api/v1/auth/logout
     */
    public function logout(Request $request): void
    {
        $userId = $request->userId();
        $token = $request->authToken();
        if ($userId === null || $token === null) {
            Response::error('Authentication required.', 401);
            return;
        }

        $logoutAll = filter_var($request->body('logout_all', false), FILTER_VALIDATE_BOOLEAN);
        $result = $this->authService->logout($userId, $token, $logoutAll);
        $this->emitResult($result);
    }

    /**
     * GET /api/v1/auth/me
     */
    public function me(Request $request): void
    {
        $userId = $request->userId();
        if ($userId === null) {
            Response::error('Authentication required.', 401);
            return;
        }

        $profile = $this->authService->getAuthenticatedProfile($userId);
        if ($profile === null) {
            Response::error('Account not found.', 404);
            return;
        }

        Response::success('Authenticated user profile fetched successfully.', $profile);
    }

    private function isStrongPassword(string $password): bool
    {
        return strlen($password) >= 8
            && preg_match('/[A-Za-z]/', $password) === 1
            && preg_match('/\d/', $password) === 1;
    }

    private function emitResult(array $result): void
    {
        if (!$result['success']) {
            Response::error($result['message'], (int) $result['status'], $result['errors'] ?? []);
            return;
        }
        Response::success($result['message'], $result['data'] ?? [], (int) $result['status']);
    }
}
