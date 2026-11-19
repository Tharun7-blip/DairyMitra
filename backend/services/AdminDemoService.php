<?php
declare(strict_types=1);

namespace DairyMitra\Services;

/**
 * AdminDemoService: 100% Isolated Fictional Indian Platform Sample Dataset for Admin Demo Mode.
 *
 * Security Guarantee:
 * - NEVER queries real `users`, `farmers`, `milk_records`, `expenses`, `subscriptions`, or `payments` tables.
 * - Zero real farmer PII, real payment transactions, or real administrator credentials can ever leak here.
 */
class AdminDemoService
{
    private function sampleFarmers(): array
    {
        return [
            [
                'farmer_id' => 9001,
                'farmer_code' => 'DM-SAMPLE-101',
                'full_name' => 'Demo Farmer — Sahyadri Dairy',
                'mobile' => '9000010001',
                'email' => 'sample.sahyadri@demo.dairymitra.local',
                'email_verified' => true,
                'status' => 'active',
                'village' => 'Baramati',
                'taluka' => 'Baramati',
                'district' => 'Pune',
                'state' => 'Maharashtra',
                'pincode' => '413102',
                'dairy_name' => 'Sahyadri Dudh Utpadak Sanstha (Sample)',
                'cow_count' => 6,
                'buffalo_count' => 4,
                'default_rate_per_litre' => 48.50,
                'active_plan' => 'Premium Monthly',
                'milk_entries_count' => 58,
                'total_litres' => 1246.50,
                'total_income_inr' => 61845.00,
                'total_expenses_inr' => 19450.00,
                'created_at' => date('Y-m-d H:i:s', strtotime('-42 days')),
            ],
            [
                'farmer_id' => 9002,
                'farmer_code' => 'DM-SAMPLE-102',
                'full_name' => 'Demo Farmer — Krushna Valley Farm',
                'mobile' => '9000010002',
                'email' => 'sample.krushna@demo.dairymitra.local',
                'email_verified' => true,
                'status' => 'active',
                'village' => 'Karad',
                'taluka' => 'Karad',
                'district' => 'Satara',
                'state' => 'Maharashtra',
                'pincode' => '415110',
                'dairy_name' => 'Krushna Sahakari Dairy (Sample)',
                'cow_count' => 8,
                'buffalo_count' => 3,
                'default_rate_per_litre' => 47.00,
                'active_plan' => 'Premium Yearly',
                'milk_entries_count' => 60,
                'total_litres' => 1490.25,
                'total_income_inr' => 72180.00,
                'total_expenses_inr' => 23800.00,
                'created_at' => date('Y-m-d H:i:s', strtotime('-35 days')),
            ],
            [
                'farmer_id' => 9003,
                'farmer_code' => 'DM-SAMPLE-103',
                'full_name' => 'Demo Farmer — Anand Milk Producers',
                'mobile' => '9000010003',
                'email' => 'sample.anand@demo.dairymitra.local',
                'email_verified' => true,
                'status' => 'active',
                'village' => 'Borsad',
                'taluka' => 'Borsad',
                'district' => 'Anand',
                'state' => 'Gujarat',
                'pincode' => '388540',
                'dairy_name' => 'Anand Village Dairy Co-op (Sample)',
                'cow_count' => 4,
                'buffalo_count' => 7,
                'default_rate_per_litre' => 54.00,
                'active_plan' => 'Free Plan',
                'milk_entries_count' => 44,
                'total_litres' => 980.00,
                'total_income_inr' => 52920.00,
                'total_expenses_inr' => 16200.00,
                'created_at' => date('Y-m-d H:i:s', strtotime('-24 days')),
            ],
            [
                'farmer_id' => 9004,
                'farmer_code' => 'DM-SAMPLE-104',
                'full_name' => 'Demo Farmer — Panchganga Cattle Shed',
                'mobile' => '9000010004',
                'email' => 'sample.panchganga@demo.dairymitra.local',
                'email_verified' => false,
                'status' => 'pending_verification',
                'village' => 'Shirol',
                'taluka' => 'Shirol',
                'district' => 'Kolhapur',
                'state' => 'Maharashtra',
                'pincode' => '416103',
                'dairy_name' => 'Panchganga Milk Center (Sample)',
                'cow_count' => 3,
                'buffalo_count' => 2,
                'default_rate_per_litre' => 49.00,
                'active_plan' => 'Free Plan',
                'milk_entries_count' => 0,
                'total_litres' => 0.00,
                'total_income_inr' => 0.00,
                'total_expenses_inr' => 0.00,
                'created_at' => date('Y-m-d H:i:s', strtotime('-3 days')),
            ],
            [
                'farmer_id' => 9005,
                'farmer_code' => 'DM-SAMPLE-105',
                'full_name' => 'Demo Farmer — Karnal Dairy Unit',
                'mobile' => '9000010005',
                'email' => 'sample.karnal@demo.dairymitra.local',
                'email_verified' => true,
                'status' => 'suspended',
                'village' => 'Nilokheri',
                'taluka' => 'Nilokheri',
                'district' => 'Karnal',
                'state' => 'Haryana',
                'pincode' => '132117',
                'dairy_name' => 'Karnal Green Dairy (Sample)',
                'cow_count' => 5,
                'buffalo_count' => 5,
                'default_rate_per_litre' => 52.00,
                'active_plan' => 'Free Plan',
                'milk_entries_count' => 18,
                'total_litres' => 365.40,
                'total_income_inr' => 18980.00,
                'total_expenses_inr' => 6400.00,
                'created_at' => date('Y-m-d H:i:s', strtotime('-19 days')),
            ],
        ];
    }

    public function getDashboard(): array
    {
        $farmers = $this->sampleFarmers();
        return [
            'is_demo' => true,
            'demo_scope' => 'admin',
            'read_only' => true,
            'demo_banner' => 'DEMO ADMIN (Read-Only): Viewing isolated fictional DairyMitra platform metrics. No live farmer records can be accessed or modified.',
            'farmers' => [
                'total' => 248,
                'verified' => 231,
                'active' => 226,
                'pending' => 17,
                'suspended' => 5,
            ],
            'subscriptions' => [
                'active_premium' => 64,
                'free_plan' => 184,
            ],
            'revenue' => [
                'verified_revenue_inr' => 48620.00,
                'verified_payments_count' => 79,
                'total_payments_count' => 84,
            ],
            'dairy' => [
                'total_milk_litres' => 84260.50,
                'total_milk_value_inr' => 4187450.00,
                'total_milk_records' => 4612,
                'total_expenses_inr' => 1192400.00,
            ],
            'recent_farmers' => $farmers,
        ];
    }

    public function getFarmers(array $filters = []): array
    {
        $all = $this->sampleFarmers();
        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $status = (string) ($filters['status'] ?? '');
        $verified = $filters['verified'] ?? '';

        $filtered = array_values(array_filter($all, static function (array $f) use ($search, $status, $verified): bool {
            if ($status !== '' && $f['status'] !== $status) {
                return false;
            }
            if ($verified === '1' && !$f['email_verified']) {
                return false;
            }
            if ($verified === '0' && $f['email_verified']) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    $f['full_name'], $f['mobile'], $f['email'], $f['farmer_code'], $f['village'], $f['district'],
                ]));
                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }
            return true;
        }));

        return [
            'is_demo' => true,
            'farmers' => $filtered,
            'total' => count($filtered),
        ];
    }

    public function getFarmerDetail(int $farmerId): ?array
    {
        foreach ($this->sampleFarmers() as $f) {
            if ((int) $f['farmer_id'] === $farmerId) {
                return [
                    'is_demo' => true,
                    'farmer' => $f,
                    'stats' => [
                        'milk_entries' => $f['milk_entries_count'],
                        'total_litres' => $f['total_litres'],
                        'total_income_inr' => $f['total_income_inr'],
                        'total_expenses_inr' => $f['total_expenses_inr'],
                    ],
                    'subscription' => [
                        'plan_name' => $f['active_plan'],
                        'is_premium' => str_contains($f['active_plan'], 'Premium'),
                        'status' => 'active',
                    ],
                ];
            }
        }
        return null;
    }

    public function getSubscriptionsAndPayments(): array
    {
        return [
            'is_demo' => true,
            'plans' => [
                ['code' => 'free', 'name' => 'Free Plan', 'price_inr' => 0.00, 'duration_days' => 36500, 'is_premium' => false],
                ['code' => 'premium_monthly', 'name' => 'Premium Monthly', 'price_inr' => 149.00, 'duration_days' => 30, 'is_premium' => true],
                ['code' => 'premium_yearly', 'name' => 'Premium Yearly', 'price_inr' => 1499.00, 'duration_days' => 365, 'is_premium' => true],
            ],
            'subscriptions' => [
                [
                    'id' => 8001,
                    'farmer_id' => 9001,
                    'full_name' => 'Demo Farmer — Sahyadri Dairy',
                    'mobile' => '9000010001',
                    'plan_name' => 'Premium Monthly',
                    'status' => 'active',
                    'activated_by' => 'payment_callback',
                    'expiry_date' => date('Y-m-d', strtotime('+22 days')),
                ],
                [
                    'id' => 8002,
                    'farmer_id' => 9002,
                    'full_name' => 'Demo Farmer — Krushna Valley Farm',
                    'mobile' => '9000010002',
                    'plan_name' => 'Premium Yearly',
                    'status' => 'active',
                    'activated_by' => 'payment_callback',
                    'expiry_date' => date('Y-m-d', strtotime('+310 days')),
                ],
                [
                    'id' => 8003,
                    'farmer_id' => 9003,
                    'full_name' => 'Demo Farmer — Anand Milk Producers',
                    'mobile' => '9000010003',
                    'plan_name' => 'Free Plan',
                    'status' => 'active',
                    'activated_by' => 'system',
                    'expiry_date' => null,
                ],
            ],
            'payments' => [
                [
                    'id' => 7001,
                    'created_at' => date('Y-m-d H:i:s', strtotime('-8 days')),
                    'full_name' => 'Demo Farmer — Sahyadri Dairy',
                    'mobile' => '9000010001',
                    'plan_name' => 'Premium Monthly',
                    'provider_order_id' => 'DEMO_ORD_2026_001',
                    'amount_inr' => 149.00,
                    'status' => 'verified',
                ],
                [
                    'id' => 7002,
                    'created_at' => date('Y-m-d H:i:s', strtotime('-15 days')),
                    'full_name' => 'Demo Farmer — Krushna Valley Farm',
                    'mobile' => '9000010002',
                    'plan_name' => 'Premium Yearly',
                    'provider_order_id' => 'DEMO_ORD_2026_002',
                    'amount_inr' => 1499.00,
                    'status' => 'verified',
                ],
                [
                    'id' => 7003,
                    'created_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
                    'full_name' => 'Demo Farmer — Anand Milk Producers',
                    'mobile' => '9000010003',
                    'plan_name' => 'Premium Monthly',
                    'provider_order_id' => 'DEMO_ORD_2026_003',
                    'amount_inr' => 149.00,
                    'status' => 'pending',
                ],
            ],
        ];
    }

    public function getReports(): array
    {
        $m0 = date('Y-m');
        $m1 = date('Y-m', strtotime('-1 month'));
        $m2 = date('Y-m', strtotime('-2 months'));

        return [
            'is_demo' => true,
            'registrations_by_month' => [
                ['month' => $m0, 'registrations' => 68],
                ['month' => $m1, 'registrations' => 94],
                ['month' => $m2, 'registrations' => 86],
            ],
            'milk_by_month' => [
                ['month' => $m0, 'entries' => 1620, 'total_litres' => 29480.50, 'total_income_inr' => 1468200.00],
                ['month' => $m1, 'entries' => 1540, 'total_litres' => 28110.00, 'total_income_inr' => 1396500.00],
                ['month' => $m2, 'entries' => 1452, 'total_litres' => 26670.00, 'total_income_inr' => 1322750.00],
            ],
            'subscriptions_by_plan' => [
                ['code' => 'free', 'name' => 'Free Plan', 'is_premium' => 0, 'active_count' => 184],
                ['code' => 'premium_monthly', 'name' => 'Premium Monthly', 'is_premium' => 1, 'active_count' => 42],
                ['code' => 'premium_yearly', 'name' => 'Premium Yearly', 'is_premium' => 1, 'active_count' => 22],
            ],
            'revenue_by_status' => [
                ['status' => 'verified', 'count' => 79, 'total_inr' => 48620.00],
                ['status' => 'pending', 'count' => 3, 'total_inr' => 447.00],
                ['status' => 'failed', 'count' => 2, 'total_inr' => 298.00],
            ],
        ];
    }

    public function getNotifications(): array
    {
        return [
            'is_demo' => true,
            'announcements' => [
                [
                    'id' => 6001,
                    'title' => 'Sample Announcement: Winter Cattle Nutrition Guide',
                    'message' => 'Ensure mineral mixture and clean drinking water for steady morning and evening Fat % yield.',
                    'target' => 'All Registered Farmers',
                    'recipients_count' => 248,
                    'sent_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
                ],
                [
                    'id' => 6002,
                    'title' => 'Sample Announcement: Free Manual Milk Slip Reminder',
                    'message' => 'All farmers can continue recording unlimited manual milk slips for free on web and Android.',
                    'target' => 'Verified Active Farmers',
                    'recipients_count' => 231,
                    'sent_at' => date('Y-m-d H:i:s', strtotime('-7 days')),
                ],
                [
                    'id' => 6003,
                    'title' => 'Sample Announcement: Premium OCR Tips',
                    'message' => 'Capture well-lit top-down photos of society slips for accurate fat and SNF extraction.',
                    'target' => 'Premium Subscribers',
                    'recipients_count' => 64,
                    'sent_at' => date('Y-m-d H:i:s', strtotime('-14 days')),
                ],
            ],
        ];
    }

    public function getSettingsPreview(): array
    {
        return [
            'is_demo' => true,
            'read_only' => true,
            'settings' => [
                'farmer_demo_login_enabled' => true,
                'admin_demo_login_enabled' => true,
                'otp_expiry_minutes' => 5,
                'otp_resend_cooldown_seconds' => 60,
                'demo_token_ttl_hours' => 2,
            ],
            'notice' => 'Read-only preview. Only an authorized real administrator can change live DairyMitra platform settings.',
        ];
    }

    public function getPaymentRequests(array $filters = []): array
    {
        $requests = [
            [
                'id' => 7001,
                'request_uuid' => 'req_demo_20261118_001',
                'farmer_id' => 9002,
                'farmer_name' => 'Demo Farmer — Krishna Valley Farms',
                'farmer_mobile' => '9000010002',
                'plan_name' => 'Premium Monthly',
                'plan_code' => 'premium_monthly',
                'payment_method' => 'upi',
                'expected_amount' => 149.00,
                'submitted_amount' => 149.00,
                'utr_number' => '431209876543',
                'detected_utr_number' => '431209876543',
                'utr_comparison_status' => 'matched',
                'screenshot_url' => 'https://via.placeholder.com/600x800.png?text=UPI+Screenshot+Sample',
                'verification_status' => 'pending_review',
                'created_at' => date('Y-m-d H:i:s', strtotime('-2 hours')),
            ],
            [
                'id' => 7002,
                'request_uuid' => 'req_demo_20261118_002',
                'farmer_id' => 9003,
                'farmer_name' => 'Demo Farmer — Baramati Agro Hub',
                'farmer_mobile' => '9000010003',
                'plan_name' => 'Premium Yearly',
                'plan_code' => 'premium_yearly',
                'payment_method' => 'bank_transfer',
                'expected_amount' => 1499.00,
                'submitted_amount' => 1499.00,
                'utr_number' => 'SBIN2411189912',
                'detected_utr_number' => null,
                'utr_comparison_status' => 'ocr_unavailable',
                'screenshot_url' => 'https://via.placeholder.com/600x800.png?text=Bank+Transfer+Sample',
                'verification_status' => 'pending_review',
                'created_at' => date('Y-m-d H:i:s', strtotime('-5 hours')),
            ],
            [
                'id' => 7003,
                'request_uuid' => 'req_demo_20261117_003',
                'farmer_id' => 9001,
                'farmer_name' => 'Demo Farmer — Sahyadri Dairy',
                'farmer_mobile' => '9000010001',
                'plan_name' => 'Premium Monthly',
                'plan_code' => 'premium_monthly',
                'payment_method' => 'upi',
                'expected_amount' => 149.00,
                'submitted_amount' => 149.00,
                'utr_number' => '431108123456',
                'detected_utr_number' => '431108123456',
                'utr_comparison_status' => 'matched',
                'screenshot_url' => 'https://via.placeholder.com/600x800.png?text=Verified+Receipt+Sample',
                'verification_status' => 'approved',
                'created_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
            ],
        ];

        return [
            'is_demo' => true,
            'requests' => $requests,
            'total' => count($requests),
            'limit' => 50,
            'offset' => 0,
        ];
    }

    public function getPaymentSettings(): array
    {
        return [
            'is_demo' => true,
            'read_only' => true,
            'settings' => [
                'id' => 1,
                'upi_id' => 'dairymitra.sample@upi',
                'upi_qr_path' => null,
                'account_holder_name' => 'DairyMitra Solutions (Sample)',
                'bank_name' => 'State Bank of India',
                'account_number' => '123456789012',
                'ifsc_code' => 'SBIN0001234',
                'payment_instructions' => 'Sample payment instructions for demo exploration.',
                'upi_enabled' => true,
                'bank_transfer_enabled' => true,
                'razorpay_enabled' => false,
            ],
            'notice' => 'Read-only preview. Only an authorized real administrator can change live DairyMitra platform settings.',
        ];
    }
}
