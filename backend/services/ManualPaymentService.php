<?php
declare(strict_types=1);

namespace DairyMitra\Services;

use DairyMitra\Core\Database;
use DairyMitra\Models\ManualPaymentRequest;
use DairyMitra\Models\Notification;
use DairyMitra\Models\PaymentSetting;
use Throwable;

/**
 * ManualPaymentService: Business Logic for Farmer Manual UPI/Bank Submissions & Admin Verification
 *
 * Enforces:
 * - Real plan lookup & exact price matching against MySQL database records
 * - Global UTR uniqueness across all farmers & transactions
 * - Secure screenshot upload validation & storage
 * - Dedicated Payment OCR comparison (without auto-activation)
 * - Atomic DB transactions for Subscription Activation & Payment creation
 * - Notification dispatch on approval & rejection
 */
class ManualPaymentService
{
    private Database $db;
    private ManualPaymentRequest $requestModel;
    private PaymentSetting $settingModel;
    private PaymentOcrService $ocrService;
    private Notification $notificationModel;

    public function __construct(
        ?Database $db = null,
        ?ManualPaymentRequest $requestModel = null,
        ?PaymentSetting $settingModel = null,
        ?PaymentOcrService $ocrService = null,
        ?Notification $notificationModel = null
    ) {
        $this->db = $db ?? Database::getInstance();
        $this->requestModel = $requestModel ?? new ManualPaymentRequest($this->db);
        $this->settingModel = $settingModel ?? new PaymentSetting($this->db);
        $this->ocrService = $ocrService ?? new PaymentOcrService();
        $this->notificationModel = $notificationModel ?? new Notification($this->db);
    }

    /**
     * Get active payment details for farmers (QR code, UPI ID, bank details, instructions).
     */
    public function getPaymentDetails(): array
    {
        return $this->settingModel->getPublicDetails();
    }

    /**
     * Process a farmer's manual payment request submission.
     */
    public function submitPayment(int $farmerId, array $body, ?array $file): array
    {
        $planCode = trim((string) ($body['plan_code'] ?? ''));
        $paymentMethod = strtolower(trim((string) ($body['payment_method'] ?? 'upi')));
        $utrNumber = trim((string) ($body['utr_number'] ?? ''));
        $submittedAmount = isset($body['amount']) ? (float) $body['amount'] : null;

        // 1. Validate payment method
        if (!in_array($paymentMethod, ['upi', 'bank_transfer'], true)) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Payment method must be either "upi" or "bank_transfer".',
                'errors' => ['payment_method' => 'Invalid payment method.'],
            ];
        }

        // 2. Validate plan existence & price in DB
        $plan = $this->db->fetch(
            'SELECT * FROM subscription_plans WHERE code = :code AND is_active = 1 LIMIT 1',
            ['code' => $planCode]
        );

        if (!$plan) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Selected subscription plan is invalid or inactive.',
                'errors' => ['plan_code' => 'Invalid subscription plan.'],
            ];
        }

        if ((int) $plan['is_premium'] !== 1 || (float) $plan['price_inr'] <= 0) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Manual payment can only be submitted for paid Premium plans.',
                'errors' => ['plan_code' => 'Free plan does not require payment.'],
            ];
        }

        $expectedPrice = (float) $plan['price_inr'];
        if ($submittedAmount === null || abs($submittedAmount - $expectedPrice) > 0.01) {
            return [
                'success' => false,
                'status' => 422,
                'message' => sprintf(
                    'Submitted amount (₹%.2f) does not match the required plan amount (₹%.2f).',
                    (float) ($submittedAmount ?? 0),
                    $expectedPrice
                ),
                'errors' => ['amount' => 'Amount mismatch with plan price.'],
            ];
        }

        // 3. Validate UTR number format (alphanumeric, length between 6 and 30 characters)
        $cleanUtr = preg_replace('/[^a-zA-Z0-9]/', '', $utrNumber);
        if ($cleanUtr === null || strlen($cleanUtr) < 6 || strlen($cleanUtr) > 30) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Please provide a valid UTR or Transaction Reference number (minimum 6 alphanumeric characters).',
                'errors' => ['utr_number' => 'Invalid UTR format.'],
            ];
        }

        // 4. Check for duplicate UTR globally across all farmers
        $existingReq = $this->requestModel->findByUtr($utrNumber);
        if ($existingReq !== null) {
            $isSameFarmer = (int) $existingReq['farmer_id'] === $farmerId;
            $msg = $isSameFarmer
                ? 'You have already submitted a payment request with this UTR number.'
                : 'This UTR / Transaction Reference number has already been submitted by another account.';
            return [
                'success' => false,
                'status' => 409,
                'message' => $msg,
                'errors' => ['utr_number' => 'Duplicate UTR number.'],
            ];
        }

        // Check verified payments table for duplicate reference
        $existingPayment = $this->db->fetch(
            'SELECT id FROM payments WHERE LOWER(TRIM(provider_payment_id)) = LOWER(TRIM(:utr)) LIMIT 1',
            ['utr' => $utrNumber]
        );
        if ($existingPayment) {
            return [
                'success' => false,
                'status' => 409,
                'message' => 'A verified payment with this UTR already exists in the system.',
                'errors' => ['utr_number' => 'Payment already verified previously.'],
            ];
        }

        // 5. Validate and handle screenshot upload
        if ($file === null || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Payment screenshot is required. Please upload your transaction receipt.',
                'errors' => ['payment_screenshot' => 'Screenshot file is required.'],
            ];
        }

        $upload = handle_secure_image_upload($file, 'payment_screenshots');
        if (!$upload['success']) {
            return [
                'success' => false,
                'status' => 422,
                'message' => $upload['error'] ?? 'Screenshot upload failed.',
                'errors' => ['payment_screenshot' => $upload['error'] ?? 'Invalid file upload.'],
            ];
        }

        $screenshotPath = (string) $upload['relative_path'];
        $absolutePath = (string) $upload['absolute_path'];
        $screenshotMime = (string) $upload['mime_type'];
        $screenshotSize = (int) $upload['size'];

        // 6. Run Payment OCR comparison (non-blocking)
        $ocrResult = $this->ocrService->analyzePaymentScreenshot($absolutePath, $utrNumber);

        // 7. Store manual payment request in database
        $created = $this->requestModel->create([
            'farmer_id' => $farmerId,
            'plan_id' => (int) $plan['id'],
            'payment_method' => $paymentMethod,
            'expected_amount' => $expectedPrice,
            'submitted_amount' => $submittedAmount,
            'utr_number' => $utrNumber,
            'detected_utr_number' => $ocrResult['detected_utr'] ?? null,
            'utr_comparison_status' => $ocrResult['comparison_status'] ?? 'ocr_unavailable',
            'ocr_raw_text' => $ocrResult['raw_text'] ?? null,
            'screenshot_path' => $screenshotPath,
            'screenshot_mime' => $screenshotMime,
            'screenshot_size' => $screenshotSize,
        ]);

        return [
            'success' => true,
            'status' => 201,
            'message' => 'Your payment request has been submitted successfully. Your subscription will be activated after admin verification.',
            'data' => [
                'payment_request' => $created,
            ],
        ];
    }

    /**
     * Get payment requests history for a farmer.
     */
    public function getFarmerPaymentRequests(int $farmerId): array
    {
        return $this->requestModel->listByFarmer($farmerId);
    }

    /**
     * List payment requests for Admin with search, filter, and pagination.
     */
    public function listAdminPaymentRequests(array $filters): array
    {
        $requests = $this->requestModel->listForAdmin($filters);
        $total = $this->requestModel->countForAdmin($filters);

        return [
            'requests' => $requests,
            'total' => $total,
            'limit' => max(1, min(100, (int) ($filters['limit'] ?? 50))),
            'offset' => max(0, (int) ($filters['offset'] ?? 0)),
        ];
    }

    /**
     * Get details of a single payment request for Admin.
     */
    public function getAdminPaymentRequest(int $id): ?array
    {
        return $this->requestModel->findById($id);
    }

    /**
     * Approve a payment request, activate subscription, record verified payment, and notify farmer.
     */
    public function approvePaymentRequest(
        int $requestId,
        int $adminUserId,
        bool $confirmVerified,
        ?string $adminNotes = null
    ): array {
        if (!$confirmVerified) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'You must confirm that you have checked the bank account / UPI statement before approving.',
                'errors' => ['confirm_verified' => 'Verification confirmation is required.'],
            ];
        }

        $this->db->beginTransaction();
        try {
            // Lock row FOR UPDATE
            $req = $this->db->fetch(
                'SELECT r.*, sp.duration_days, sp.code AS plan_code, sp.name AS plan_name, f.user_id
                 FROM manual_payment_requests r
                 INNER JOIN subscription_plans sp ON sp.id = r.plan_id
                 INNER JOIN farmers f ON f.id = r.farmer_id
                 WHERE r.id = :id
                 FOR UPDATE',
                ['id' => $requestId]
            );

            if (!$req) {
                $this->db->rollBack();
                return [
                    'success' => false,
                    'status' => 404,
                    'message' => 'Payment request not found.',
                ];
            }

            if ($req['verification_status'] !== 'pending_review') {
                $this->db->rollBack();
                return [
                    'success' => false,
                    'status' => 400,
                    'message' => "Payment request cannot be approved because its current status is '{$req['verification_status']}'.",
                ];
            }

            $farmerId = (int) $req['farmer_id'];
            $planId = (int) $req['plan_id'];
            $userId = (int) $req['user_id'];
            $durationDays = max(1, (int) $req['duration_days']);
            $expiryDate = date('Y-m-d H:i:s', time() + ($durationDays * 86400));

            // 1. Update manual_payment_requests row to approved
            $this->db->execute(
                "UPDATE manual_payment_requests
                 SET verification_status = 'approved',
                     admin_notes = :notes,
                     reviewed_by = :reviewer,
                     reviewed_at = NOW()
                 WHERE id = :id",
                [
                    'notes' => $adminNotes !== null ? trim($adminNotes) : null,
                    'reviewer' => $adminUserId,
                    'id' => $requestId,
                ]
            );

            // 2. Cancel existing active subscriptions for this farmer
            $this->db->execute(
                "UPDATE subscriptions SET status = 'cancelled' WHERE farmer_id = :fid AND status = 'active'",
                ['fid' => $farmerId]
            );

            // 3. Create active subscription
            $this->db->execute(
                "INSERT INTO subscriptions (farmer_id, plan_id, status, start_date, expiry_date, auto_renew, activated_by, admin_notes)
                 VALUES (:fid, :pid, 'active', NOW(), :exp, 0, 'admin', :sub_notes)",
                [
                    'fid' => $farmerId,
                    'pid' => $planId,
                    'exp' => $expiryDate,
                    'sub_notes' => sprintf('Manual payment approved (Request: %s, UTR: %s)', $req['request_uuid'], $req['utr_number']),
                ]
            );
            $subscriptionId = (int) $this->db->lastInsertId();

            // 4. Create verified payment transaction record
            $provider = 'manual_' . ($req['payment_method'] === 'bank_transfer' ? 'bank' : 'upi');
            $this->db->execute(
                "INSERT INTO payments (
                    farmer_id, subscription_id, plan_id, provider, provider_order_id,
                    provider_payment_id, provider_signature, amount_inr, currency,
                    status, callback_payload, verified_at, created_at
                 ) VALUES (
                    :fid, :sub_id, :pid, :provider, :order_id,
                    :pay_id, 'manual_verified_by_admin', :amount, 'INR',
                    'verified', :payload, NOW(), NOW()
                 )",
                [
                    'fid' => $farmerId,
                    'sub_id' => $subscriptionId,
                    'pid' => $planId,
                    'provider' => $provider,
                    'order_id' => $req['request_uuid'],
                    'pay_id' => $req['utr_number'],
                    'amount' => (float) $req['submitted_amount'],
                    'payload' => json_encode([
                        'request_id' => $requestId,
                        'reviewed_by' => $adminUserId,
                        'payment_method' => $req['payment_method'],
                        'admin_notes' => $adminNotes,
                    ]),
                ]
            );

            // 5. Send notification to farmer
            $this->notificationModel->create(
                $userId,
                'payment',
                'Premium Subscription Activated',
                sprintf(
                    'Your manual payment of ₹%.2f (UTR: %s) for %s has been verified. Your subscription is active until %s.',
                    (float) $req['submitted_amount'],
                    $req['utr_number'],
                    $req['plan_name'],
                    date('d/m/Y', strtotime($expiryDate))
                ),
                [
                    'request_uuid' => $req['request_uuid'],
                    'utr_number' => $req['utr_number'],
                    'plan_code' => $req['plan_code'],
                    'expiry_date' => $expiryDate,
                ]
            );

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Payment request approved and Premium subscription activated successfully.',
            'data' => [
                'payment_request' => $this->requestModel->findById($requestId),
            ],
        ];
    }

    /**
     * Reject a payment request, record reason, and notify farmer.
     */
    public function rejectPaymentRequest(
        int $requestId,
        int $adminUserId,
        string $rejectionReason,
        ?string $adminNotes = null
    ): array {
        $reason = trim($rejectionReason);
        if (strlen($reason) < 5) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'A valid rejection reason is required (minimum 5 characters).',
                'errors' => ['rejection_reason' => 'Reason is required and must be clear.'],
            ];
        }

        $this->db->beginTransaction();
        try {
            // Lock row FOR UPDATE
            $req = $this->db->fetch(
                'SELECT r.*, f.user_id, sp.name AS plan_name
                 FROM manual_payment_requests r
                 INNER JOIN farmers f ON f.id = r.farmer_id
                 INNER JOIN subscription_plans sp ON sp.id = r.plan_id
                 WHERE r.id = :id
                 FOR UPDATE',
                ['id' => $requestId]
            );

            if (!$req) {
                $this->db->rollBack();
                return [
                    'success' => false,
                    'status' => 404,
                    'message' => 'Payment request not found.',
                ];
            }

            if ($req['verification_status'] !== 'pending_review') {
                $this->db->rollBack();
                return [
                    'success' => false,
                    'status' => 400,
                    'message' => "Payment request cannot be rejected because its current status is '{$req['verification_status']}'.",
                ];
            }

            $userId = (int) $req['user_id'];

            // 1. Update status to rejected
            $this->db->execute(
                "UPDATE manual_payment_requests
                 SET verification_status = 'rejected',
                     rejection_reason = :reason,
                     admin_notes = :notes,
                     reviewed_by = :reviewer,
                     reviewed_at = NOW()
                 WHERE id = :id",
                [
                    'reason' => $reason,
                    'notes' => $adminNotes !== null ? trim($adminNotes) : null,
                    'reviewer' => $adminUserId,
                    'id' => $requestId,
                ]
            );

            // 2. Notify farmer
            $this->notificationModel->create(
                $userId,
                'payment',
                'Payment Verification Update',
                sprintf(
                    'Your payment request (UTR: %s) for %s could not be verified: "%s". Please review your payment details and submit a new request if needed.',
                    $req['utr_number'],
                    $req['plan_name'],
                    $reason
                ),
                [
                    'request_uuid' => $req['request_uuid'],
                    'utr_number' => $req['utr_number'],
                    'rejection_reason' => $reason,
                ]
            );

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Payment request rejected.',
            'data' => [
                'payment_request' => $this->requestModel->findById($requestId),
            ],
        ];
    }

    /**
     * Get payment settings for Real Admin.
     */
    public function getAdminPaymentSettings(): array
    {
        return $this->settingModel->getSettings();
    }

    /**
     * Update payment settings for Real Admin, with optional QR code image upload.
     */
    public function updateAdminPaymentSettings(array $data, ?array $qrFile, int $adminUserId): array
    {
        $payload = [];

        if (isset($data['upi_id'])) {
            $payload['upi_id'] = trim((string) $data['upi_id']);
        }
        if (isset($data['account_holder_name'])) {
            $payload['account_holder_name'] = trim((string) $data['account_holder_name']);
        }
        if (isset($data['bank_name'])) {
            $payload['bank_name'] = trim((string) $data['bank_name']);
        }
        if (isset($data['account_number'])) {
            $payload['account_number'] = trim((string) $data['account_number']);
        }
        if (isset($data['ifsc_code'])) {
            $payload['ifsc_code'] = strtoupper(trim((string) $data['ifsc_code']));
        }
        if (isset($data['payment_instructions'])) {
            $payload['payment_instructions'] = trim((string) $data['payment_instructions']);
        }
        if (isset($data['upi_enabled'])) {
            $payload['upi_enabled'] = filter_var($data['upi_enabled'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($data['bank_transfer_enabled'])) {
            $payload['bank_transfer_enabled'] = filter_var($data['bank_transfer_enabled'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($data['razorpay_enabled'])) {
            $payload['razorpay_enabled'] = filter_var($data['razorpay_enabled'], FILTER_VALIDATE_BOOLEAN);
        }

        // Handle QR code image upload if provided
        if ($qrFile !== null && is_array($qrFile) && ($qrFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $upload = handle_secure_image_upload($qrFile, 'payment_qr');
            if (!$upload['success']) {
                return [
                    'success' => false,
                    'status' => 422,
                    'message' => $upload['error'] ?? 'QR code image upload failed.',
                    'errors' => ['upi_qr' => $upload['error'] ?? 'Invalid QR image.'],
                ];
            }
            $payload['upi_qr_path'] = (string) $upload['relative_path'];
        }

        $this->settingModel->updateSettings($payload, $adminUserId);

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Payment settings updated successfully.',
            'data' => [
                'settings' => $this->settingModel->getSettings(),
            ],
        ];
    }
}
