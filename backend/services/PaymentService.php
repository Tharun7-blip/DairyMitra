<?php
declare(strict_types=1);

namespace DairyMitra\Services;

use DairyMitra\Core\Database;
use DairyMitra\Models\Notification;
use Throwable;

/**
 * PaymentService: Real Payment Gateway Integration & Server-Side Verification
 *
 * Security Guarantees:
 * - Never fabricates payment orders or fake payment IDs when gateway credentials are unconfigured.
 * - Never activates Premium without verified HMAC-SHA256 payment signature or verified webhook signature.
 * - Strictly enforces farmer_id ownership on payment verification.
 * - All SQL queries use PDO prepared statements.
 */
class PaymentService
{
    private Database $db;
    private array $paymentConfig;
    private AuthService $authService;
    private Notification $notificationModel;

    public function __construct(
        ?Database $db = null,
        ?array $paymentConfig = null,
        ?AuthService $authService = null
    ) {
        $this->db = $db ?? Database::getInstance();
        if ($paymentConfig === null) {
            $appConfig = require dirname(__DIR__) . '/config/app.php';
            $paymentConfig = $appConfig['payment'] ?? [];
        }
        $this->paymentConfig = $paymentConfig;
        $this->authService = $authService ?? new AuthService($this->db);
        $this->notificationModel = new Notification($this->db);
    }

    public function isConfigured(): bool
    {
        $keyId = trim((string) ($this->paymentConfig['key_id'] ?? ''));
        $keySecret = trim((string) ($this->paymentConfig['key_secret'] ?? ''));
        return $keyId !== '' && $keySecret !== '';
    }

    public function getProvider(): string
    {
        return strtolower(trim((string) ($this->paymentConfig['provider'] ?? 'razorpay')));
    }

    /**
     * Creates a real payment order with the configured payment gateway (Razorpay).
     * Returns HTTP 503 if credentials are not configured — NEVER fabricates orders.
     */
    public function createOrder(int $farmerId, string $planCode): array
    {
        $plan = $this->db->fetch(
            'SELECT * FROM subscription_plans WHERE code = :code AND is_active = 1 LIMIT 1',
            ['code' => trim($planCode)]
        );

        if (!$plan) {
            return [
                'success' => false,
                'status' => 404,
                'message' => 'Selected subscription plan was not found.',
                'errors' => ['plan_code' => 'Invalid subscription plan code.'],
            ];
        }

        if ((int) $plan['is_premium'] !== 1 || (float) $plan['price_inr'] <= 0) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'The Free Plan does not require payment. Choose Premium Monthly or Premium Yearly to upgrade.',
                'errors' => ['plan_code' => 'Only paid Premium plans require payment orders.'],
            ];
        }

        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'status' => 503,
                'message' => 'Payment processing is not yet configured on this server. Configure payment gateway credentials (PAYMENT_KEY_ID and PAYMENT_KEY_SECRET) in backend/.env to enable Premium upgrades.',
                'errors' => ['code' => 'payment_provider_not_configured'],
            ];
        }

        $provider = $this->getProvider();
        $keyId = trim((string) $this->paymentConfig['key_id']);
        $keySecret = trim((string) $this->paymentConfig['key_secret']);
        $amountInr = round((float) $plan['price_inr'], 2);
        $amountPaise = (int) round($amountInr * 100);
        $receipt = sprintf('dm_%d_%s_%d', $farmerId, $plan['code'], time());

        if ($provider !== 'razorpay') {
            return [
                'success' => false,
                'status' => 503,
                'message' => "Payment provider '{$provider}' is not supported by this installation. Configure Razorpay in backend/.env.",
                'errors' => ['code' => 'unsupported_payment_provider'],
            ];
        }

        if (!function_exists('curl_init')) {
            return [
                'success' => false,
                'status' => 503,
                'message' => 'PHP cURL extension is required to communicate with the payment gateway.',
                'errors' => ['code' => 'curl_unavailable'],
            ];
        }

        $payload = [
            'amount' => $amountPaise,
            'currency' => 'INR',
            'receipt' => substr($receipt, 0, 40),
            'notes' => [
                'farmer_id' => (string) $farmerId,
                'plan_code' => (string) $plan['code'],
            ],
        ];

        $ch = curl_init('https://api.razorpay.com/v1/orders');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => "{$keyId}:{$keySecret}",
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 20,
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if ($raw === false || $httpCode < 200 || $httpCode >= 300 || empty($decoded['id'])) {
            $gatewayMsg = is_array($decoded) && isset($decoded['error']['description'])
                ? (string) $decoded['error']['description']
                : ($curlError !== '' ? $curlError : "HTTP {$httpCode}");

            app_log('error', 'Razorpay order creation failed', [
                'farmer_id' => $farmerId,
                'plan_code' => $plan['code'],
                'http_code' => $httpCode,
                'error' => $gatewayMsg,
            ]);

            return [
                'success' => false,
                'status' => 502,
                'message' => 'Unable to initialize payment order with the payment gateway. Please verify your gateway credentials and try again.',
                'errors' => ['code' => 'payment_gateway_error'],
            ];
        }

        $providerOrderId = (string) $decoded['id'];

        $this->db->execute(
            "INSERT INTO payments
                (farmer_id, subscription_id, plan_id, provider, provider_order_id, amount_inr, currency, status)
             VALUES
                (:farmer_id, NULL, :plan_id, :provider, :provider_order_id, :amount_inr, 'INR', 'created')",
            [
                'farmer_id' => $farmerId,
                'plan_id' => (int) $plan['id'],
                'provider' => $provider,
                'provider_order_id' => $providerOrderId,
                'amount_inr' => $amountInr,
            ]
        );

        return [
            'success' => true,
            'status' => 201,
            'message' => 'Payment order created. Complete checkout to verify and activate your Premium plan.',
            'data' => [
                'provider' => $provider,
                'key_id' => $keyId,
                'order_id' => $providerOrderId,
                'amount_inr' => $amountInr,
                'amount_paise' => $amountPaise,
                'currency' => 'INR',
                'plan' => [
                    'id' => (int) $plan['id'],
                    'code' => $plan['code'],
                    'name' => $plan['name'],
                    'duration_days' => (int) $plan['duration_days'],
                    'price_inr' => $amountInr,
                ],
            ],
        ];
    }

    /**
     * Verifies Razorpay checkout HMAC-SHA256 signature and activates Premium ONLY on cryptographic match.
     */
    public function verifyPayment(
        int $farmerId,
        int $userId,
        string $orderId,
        string $paymentId,
        string $signature
    ): array {
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'status' => 503,
                'message' => 'Payment verification is unavailable because payment gateway credentials are not configured.',
                'errors' => ['code' => 'payment_provider_not_configured'],
            ];
        }

        $payment = $this->db->fetch(
            'SELECT p.*, sp.code AS plan_code, sp.name AS plan_name, sp.duration_days, sp.is_premium
             FROM payments p
             INNER JOIN subscription_plans sp ON sp.id = p.plan_id
             WHERE p.provider_order_id = :order_id AND p.farmer_id = :farmer_id
             LIMIT 1',
            ['order_id' => $orderId, 'farmer_id' => $farmerId]
        );

        if (!$payment) {
            return [
                'success' => false,
                'status' => 404,
                'message' => 'Payment order not found for this farmer account.',
                'errors' => ['order_id' => 'Order not found.'],
            ];
        }

        if ($payment['status'] === 'verified') {
            return [
                'success' => true,
                'status' => 200,
                'message' => 'Payment was already verified and your Premium subscription is active.',
                'data' => [
                    'payment_status' => 'verified',
                    'order_id' => $orderId,
                    'payment_id' => $payment['provider_payment_id'],
                    'subscription' => $this->authService->getActiveSubscriptionSummary($farmerId),
                ],
            ];
        }

        $keySecret = trim((string) $this->paymentConfig['key_secret']);
        $expectedSignature = hash_hmac('sha256', "{$orderId}|{$paymentId}", $keySecret);

        if (!hash_equals($expectedSignature, trim($signature))) {
            $this->db->execute(
                "UPDATE payments SET status = 'failed', callback_payload = :payload WHERE id = :id",
                [
                    'payload' => json_encode(['error' => 'invalid_signature', 'payment_id' => $paymentId]),
                    'id' => (int) $payment['id'],
                ]
            );

            app_log('warning', 'Payment signature verification failed', [
                'farmer_id' => $farmerId,
                'order_id' => $orderId,
            ]);

            return [
                'success' => false,
                'status' => 400,
                'message' => 'Payment signature verification failed. Premium subscription was not activated.',
                'errors' => ['signature' => 'Invalid payment signature.'],
            ];
        }

        $subscription = $this->activateVerifiedPayment($payment, $userId, $paymentId, $signature, [
            'verified_via' => 'checkout_callback',
            'order_id' => $orderId,
            'payment_id' => $paymentId,
        ]);

        return [
            'success' => true,
            'status' => 200,
            'message' => "Payment verified successfully! {$payment['plan_name']} is now active.",
            'data' => [
                'payment_status' => 'verified',
                'order_id' => $orderId,
                'payment_id' => $paymentId,
                'subscription' => $subscription,
            ],
        ];
    }

    /**
     * Handles signed payment provider webhooks (e.g. Razorpay payment.captured).
     */
    public function handleWebhook(string $rawBody, string $signatureHeader): array
    {
        $webhookSecret = trim((string) ($this->paymentConfig['webhook_secret'] ?? ''));
        if ($webhookSecret === '') {
            return [
                'success' => false,
                'status' => 503,
                'message' => 'Payment webhook secret is not configured.',
                'errors' => ['code' => 'webhook_not_configured'],
            ];
        }

        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);
        if ($signatureHeader === '' || !hash_equals($expected, trim($signatureHeader))) {
            return [
                'success' => false,
                'status' => 400,
                'message' => 'Invalid webhook signature.',
                'errors' => ['signature' => 'Webhook signature mismatch.'],
            ];
        }

        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            return [
                'success' => false,
                'status' => 400,
                'message' => 'Invalid webhook JSON payload.',
            ];
        }

        $eventType = (string) ($event['event'] ?? '');
        $entity = $event['payload']['payment']['entity'] ?? null;
        if ($eventType !== 'payment.captured' || !is_array($entity)) {
            return [
                'success' => true,
                'status' => 200,
                'message' => 'Webhook acknowledged.',
                'data' => ['ignored_event' => $eventType],
            ];
        }

        $orderId = (string) ($entity['order_id'] ?? '');
        $paymentId = (string) ($entity['id'] ?? '');
        if ($orderId === '' || $paymentId === '') {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'Missing order_id or payment id in webhook payload.',
            ];
        }

        $payment = $this->db->fetch(
            'SELECT p.*, f.user_id, sp.code AS plan_code, sp.name AS plan_name, sp.duration_days, sp.is_premium
             FROM payments p
             INNER JOIN farmers f ON f.id = p.farmer_id
             INNER JOIN subscription_plans sp ON sp.id = p.plan_id
             WHERE p.provider_order_id = :order_id
             LIMIT 1',
            ['order_id' => $orderId]
        );

        if (!$payment) {
            return [
                'success' => false,
                'status' => 404,
                'message' => 'Referenced payment order not found.',
            ];
        }

        if ($payment['status'] === 'verified') {
            return [
                'success' => true,
                'status' => 200,
                'message' => 'Payment already verified.',
                'data' => ['order_id' => $orderId, 'payment_status' => 'verified'],
            ];
        }

        $this->activateVerifiedPayment($payment, (int) $payment['user_id'], $paymentId, $signatureHeader, [
            'verified_via' => 'webhook',
            'event' => $eventType,
            'order_id' => $orderId,
            'payment_id' => $paymentId,
        ]);

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Webhook processed and subscription activated.',
            'data' => ['order_id' => $orderId, 'payment_id' => $paymentId, 'payment_status' => 'verified'],
        ];
    }

    private function activateVerifiedPayment(
        array $payment,
        int $userId,
        string $paymentId,
        string $signature,
        array $callbackMeta
    ): array {
        $farmerId = (int) $payment['farmer_id'];
        $planId = (int) $payment['plan_id'];
        $durationDays = max(1, (int) $payment['duration_days']);
        $expiryDate = date('Y-m-d H:i:s', time() + ($durationDays * 86400));

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                "UPDATE subscriptions SET status = 'cancelled' WHERE farmer_id = :fid AND status = 'active'",
                ['fid' => $farmerId]
            );

            $this->db->execute(
                "INSERT INTO subscriptions (farmer_id, plan_id, status, start_date, expiry_date, auto_renew, activated_by, admin_notes)
                 VALUES (:fid, :pid, 'active', NOW(), :exp, 0, 'payment_callback', NULL)",
                [
                    'fid' => $farmerId,
                    'pid' => $planId,
                    'exp' => $expiryDate,
                ]
            );
            $subscriptionId = (int) $this->db->lastInsertId();

            $this->db->execute(
                "UPDATE payments
                 SET subscription_id = :sub_id,
                     provider_payment_id = :payment_id,
                     provider_signature = :signature,
                     status = 'verified',
                     callback_payload = :payload,
                     verified_at = NOW()
                 WHERE id = :id",
                [
                    'sub_id' => $subscriptionId,
                    'payment_id' => $paymentId,
                    'signature' => $signature,
                    'payload' => json_encode($callbackMeta),
                    'id' => (int) $payment['id'],
                ]
            );

            $this->notificationModel->create(
                $userId,
                'payment',
                'Premium Subscription Activated',
                sprintf(
                    'Payment of ₹%.2f verified. Your %s is active until %s.',
                    (float) $payment['amount_inr'],
                    (string) $payment['plan_name'],
                    date('d/m/Y', strtotime($expiryDate))
                ),
                ['order_id' => $payment['provider_order_id'], 'plan_code' => $payment['plan_code']]
            );

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $this->authService->getActiveSubscriptionSummary($farmerId);
    }
}
