<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Validator;
use DairyMitra\Services\ManualPaymentService;

/**
 * ManualPaymentController: REST Endpoints for Farmer Manual Payments & Admin Verification Workflow
 */
class ManualPaymentController
{
    private ManualPaymentService $service;

    public function __construct(?ManualPaymentService $service = null)
    {
        $this->service = $service ?? new ManualPaymentService();
    }

    /**
     * GET /api/v1/subscriptions/payment-details
     * Public / Farmer endpoint returning active UPI & Bank transfer payment information.
     */
    public function paymentDetails(Request $request): void
    {
        Response::success(
            'Payment details retrieved successfully.',
            $this->service->getPaymentDetails()
        );
    }

    /**
     * POST /api/v1/subscriptions/manual-payment
     * Guarded by AuthMiddleware + DemoReadOnlyMiddleware.
     * Allows registered farmers to submit manual UPI/bank transaction proofs.
     */
    public function submit(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $body = $request->body();
        $validator = Validator::make($body, [
            'plan_code' => 'required|string|min_len:2|max_len:50',
            'payment_method' => 'required|in:upi,bank_transfer',
            'utr_number' => 'required|string|min_len:6|max_len:50',
            'amount' => 'required|numeric|min:1',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $file = $request->file('payment_screenshot');
        if ($file === null && isset($_FILES['payment_screenshot'])) {
            $file = $_FILES['payment_screenshot'];
        }

        $result = $this->service->submitPayment($farmerId, $body, $file);

        if (!$result['success']) {
            Response::error($result['message'], (int) $result['status'], $result['errors'] ?? []);
            return;
        }

        Response::success($result['message'], $result['data'] ?? [], (int) $result['status']);
    }

    /**
     * GET /api/v1/subscriptions/my-payment-requests
     * Guarded by AuthMiddleware.
     * Returns history of manual payment submissions made by the authenticated farmer.
     */
    public function myRequests(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $requests = $this->service->getFarmerPaymentRequests($farmerId);
        Response::success('Payment requests retrieved successfully.', [
            'requests' => $requests,
        ]);
    }

    /**
     * GET /api/v1/admin/payment-requests
     * Guarded by AuthMiddleware + AdminMiddleware.
     * Filterable list of payment requests.
     */
    public function adminList(Request $request): void
    {
        $filters = [
            'status' => $request->query('status'),
            'ocr_status' => $request->query('ocr_status'),
            'search' => $request->query('search'),
            'limit' => $request->query('limit', 50),
            'offset' => $request->query('offset', 0),
        ];

        $data = $this->service->listAdminPaymentRequests($filters);
        Response::success('Payment requests retrieved successfully.', $data);
    }

    /**
     * GET /api/v1/admin/payment-requests/{id}
     * Guarded by AuthMiddleware + AdminMiddleware.
     * Detailed view of a single payment request.
     */
    public function adminShow(Request $request): void
    {
        $id = (int) $request->param('id', 0);
        if ($id <= 0) {
            Response::error('Payment request not found.', 404);
            return;
        }

        $req = $this->service->getAdminPaymentRequest($id);
        if (!$req) {
            Response::error('Payment request not found.', 404);
            return;
        }

        Response::success('Payment request retrieved successfully.', [
            'payment_request' => $req,
        ]);
    }

    /**
     * POST /api/v1/admin/payment-requests/{id}/approve
     * Guarded by AuthMiddleware + AdminMiddleware.
     * Requires explicit confirmation that bank/UPI account was verified.
     */
    public function adminApprove(Request $request): void
    {
        $id = (int) $request->param('id', 0);
        if ($id <= 0) {
            Response::error('Payment request not found.', 404);
            return;
        }

        $adminUserId = $request->userId();
        if ($adminUserId === null) {
            Response::error('Authentication required.', 401);
            return;
        }

        $body = $request->body();
        $confirmVerified = filter_var($body['confirm_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $adminNotes = isset($body['admin_notes']) ? (string) $body['admin_notes'] : null;

        $result = $this->service->approvePaymentRequest($id, $adminUserId, $confirmVerified, $adminNotes);

        if (!$result['success']) {
            Response::error($result['message'], (int) $result['status'], $result['errors'] ?? []);
            return;
        }

        Response::success($result['message'], $result['data'] ?? [], (int) $result['status']);
    }

    /**
     * POST /api/v1/admin/payment-requests/{id}/reject
     * Guarded by AuthMiddleware + AdminMiddleware.
     * Requires a rejection reason to inform the farmer.
     */
    public function adminReject(Request $request): void
    {
        $id = (int) $request->param('id', 0);
        if ($id <= 0) {
            Response::error('Payment request not found.', 404);
            return;
        }

        $adminUserId = $request->userId();
        if ($adminUserId === null) {
            Response::error('Authentication required.', 401);
            return;
        }

        $body = $request->body();
        $validator = Validator::make($body, [
            'rejection_reason' => 'required|string|min_len:5|max_len:500',
            'admin_notes' => 'nullable|string|max_len:500',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $reason = (string) $body['rejection_reason'];
        $adminNotes = isset($body['admin_notes']) ? (string) $body['admin_notes'] : null;

        $result = $this->service->rejectPaymentRequest($id, $adminUserId, $reason, $adminNotes);

        if (!$result['success']) {
            Response::error($result['message'], (int) $result['status'], $result['errors'] ?? []);
            return;
        }

        Response::success($result['message'], $result['data'] ?? [], (int) $result['status']);
    }

    /**
     * GET /api/v1/admin/payment-settings
     * Guarded by AuthMiddleware + AdminMiddleware.
     * Retrieves current payment gateway & manual bank/UPI settings.
     */
    public function adminGetSettings(Request $request): void
    {
        Response::success(
            'Payment settings retrieved successfully.',
            $this->service->getAdminPaymentSettings()
        );
    }

    /**
     * POST /api/v1/admin/payment-settings
     * Guarded by AuthMiddleware + AdminMiddleware.
     * Updates manual payment settings and optional QR code image upload.
     */
    public function adminUpdateSettings(Request $request): void
    {
        $adminUserId = $request->userId();
        if ($adminUserId === null) {
            Response::error('Authentication required.', 401);
            return;
        }

        $body = $request->body();
        $qrFile = $request->file('upi_qr');
        if ($qrFile === null && isset($_FILES['upi_qr'])) {
            $qrFile = $_FILES['upi_qr'];
        }

        $result = $this->service->updateAdminPaymentSettings($body, $qrFile, $adminUserId);

        if (!$result['success']) {
            Response::error($result['message'], (int) $result['status'], $result['errors'] ?? []);
            return;
        }

        Response::success($result['message'], $result['data'] ?? [], (int) $result['status']);
    }
}
