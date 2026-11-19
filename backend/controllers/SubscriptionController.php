<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Validator;
use DairyMitra\Models\Subscription;
use DairyMitra\Services\AuthService;
use DairyMitra\Services\PaymentService;

/**
 * SubscriptionController: Plans, Status, Payment History, Order Creation & Signature Verification
 * Never activates subscriptions or fakes payment success without verified payment provider callbacks.
 */
class SubscriptionController
{
    private Subscription $subscriptionModel;
    private AuthService $authService;
    private PaymentService $paymentService;

    public function __construct(
        ?Subscription $subscriptionModel = null,
        ?AuthService $authService = null,
        ?PaymentService $paymentService = null
    ) {
        $this->subscriptionModel = $subscriptionModel ?? new Subscription();
        $this->authService = $authService ?? new AuthService();
        $this->paymentService = $paymentService ?? new PaymentService(null, null, $this->authService);
    }

    public function plans(Request $request): void
    {
        Response::success('Subscription plans retrieved successfully.', [
            'plans' => $this->subscriptionModel->listActivePlans(),
            'payment_gateway_configured' => $this->paymentService->isConfigured(),
            'payment_provider' => $this->paymentService->getProvider(),
        ]);
    }

    public function status(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        Response::success('Subscription status retrieved successfully.', [
            'subscription' => $this->authService->getActiveSubscriptionSummary($farmerId),
            'payment_gateway_configured' => $this->paymentService->isConfigured(),
        ]);
    }

    public function payments(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        Response::success('Payment history retrieved successfully.', [
            'payments' => $this->subscriptionModel->getPaymentHistory($farmerId),
        ]);
    }

    /**
     * POST /api/v1/subscriptions/orders
     * Guarded by AuthMiddleware + DemoReadOnlyMiddleware.
     */
    public function createOrder(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $body = $request->body();
        $validator = Validator::make($body, [
            'plan_code' => 'required|string|min_len:2|max_len:50',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->paymentService->createOrder($farmerId, (string) $body['plan_code']);
        if (!$result['success']) {
            Response::error($result['message'], (int) $result['status'], $result['errors'] ?? []);
            return;
        }

        Response::success($result['message'], $result['data'] ?? [], (int) $result['status']);
    }

    /**
     * POST /api/v1/subscriptions/verify-payment
     * Guarded by AuthMiddleware + DemoReadOnlyMiddleware.
     * Verifies HMAC-SHA256 signature before activating Premium.
     */
    public function verifyPayment(Request $request): void
    {
        $farmerId = $request->farmerId();
        $userId = $request->userId();
        if ($farmerId === null || $userId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $body = $request->body();
        $validator = Validator::make($body, [
            'order_id' => 'required|string|min_len:5|max_len:120',
            'payment_id' => 'required|string|min_len:5|max_len:120',
            'signature' => 'required|string|min_len:16|max_len:255',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $result = $this->paymentService->verifyPayment(
            $farmerId,
            $userId,
            (string) $body['order_id'],
            (string) $body['payment_id'],
            (string) $body['signature']
        );

        if (!$result['success']) {
            Response::error($result['message'], (int) $result['status'], $result['errors'] ?? []);
            return;
        }

        Response::success($result['message'], $result['data'] ?? [], (int) $result['status']);
    }

    /**
     * POST /api/v1/subscriptions/webhook
     * Cryptographically verified provider webhook callback.
     */
    public function webhook(Request $request): void
    {
        $rawBody = file_get_contents('php://input');
        if (!is_string($rawBody) || $rawBody === '') {
            $rawBody = json_encode($request->body()) ?: '';
        }
        $signatureHeader = (string) ($request->header('X-Razorpay-Signature') ?? '');

        $result = $this->paymentService->handleWebhook($rawBody, $signatureHeader);
        if (!$result['success']) {
            Response::error($result['message'], (int) $result['status'], $result['errors'] ?? []);
            return;
        }

        Response::success($result['message'], $result['data'] ?? [], (int) $result['status']);
    }
}
