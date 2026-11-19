<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * ManualPaymentRequest Model: Farmer Manual UPI/Bank Transfer submissions & Admin verification workflow
 */
class ManualPaymentRequest
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * Create a new manual payment request in pending_review status.
     */
    public function create(array $data): array
    {
        $uuid = $data['request_uuid'] ?? sprintf(
            'req_%s_%s',
            date('YmdHis'),
            bin2hex(random_bytes(6))
        );

        $sql = 'INSERT INTO manual_payment_requests (
                    request_uuid, farmer_id, plan_id, payment_method, expected_amount,
                    submitted_amount, utr_number, detected_utr_number, utr_comparison_status,
                    ocr_raw_text, screenshot_path, screenshot_mime, screenshot_size,
                    verification_status, rejection_reason, admin_notes, created_at
                ) VALUES (
                    :uuid, :farmer_id, :plan_id, :method, :expected_amount,
                    :submitted_amount, :utr, :detected_utr, :ocr_status,
                    :raw_text, :screenshot, :mime, :size,
                    :status, :rejection_reason, :admin_notes, NOW()
                )';

        $this->db->execute($sql, [
            'uuid' => $uuid,
            'farmer_id' => (int) $data['farmer_id'],
            'plan_id' => (int) $data['plan_id'],
            'method' => (string) ($data['payment_method'] ?? 'upi'),
            'expected_amount' => (float) $data['expected_amount'],
            'submitted_amount' => (float) $data['submitted_amount'],
            'utr' => trim((string) $data['utr_number']),
            'detected_utr' => isset($data['detected_utr_number']) ? trim((string) $data['detected_utr_number']) : null,
            'ocr_status' => (string) ($data['utr_comparison_status'] ?? 'ocr_unavailable'),
            'raw_text' => isset($data['ocr_raw_text']) ? (string) $data['ocr_raw_text'] : null,
            'screenshot' => (string) $data['screenshot_path'],
            'mime' => (string) $data['screenshot_mime'],
            'size' => (int) $data['screenshot_size'],
            'status' => 'pending_review',
            'rejection_reason' => null,
            'admin_notes' => isset($data['admin_notes']) ? (string) $data['admin_notes'] : null,
        ]);

        $id = (int) $this->db->lastInsertId();
        return $this->findById($id);
    }

    /**
     * Find a manual payment request by ID.
     */
    public function findById(int $id): ?array
    {
        $sql = 'SELECT r.*,
                       f.user_id, f.dairy_name, f.state, f.district,
                       u.full_name AS farmer_name, u.mobile AS farmer_mobile, u.email AS farmer_email,
                       sp.code AS plan_code, sp.name AS plan_name, sp.duration_days, sp.is_premium,
                       sp.price_inr AS plan_price,
                       adm.full_name AS reviewer_name
                FROM manual_payment_requests r
                INNER JOIN farmers f ON f.id = r.farmer_id
                INNER JOIN users u ON u.id = f.user_id
                INNER JOIN subscription_plans sp ON sp.id = r.plan_id
                LEFT JOIN users adm ON adm.id = r.reviewed_by
                WHERE r.id = :id
                LIMIT 1';

        $row = $this->db->fetch($sql, ['id' => $id]);
        return $row ? $this->formatRow($row) : null;
    }

    /**
     * Find a manual payment request by UUID.
     */
    public function findByUuid(string $uuid): ?array
    {
        $sql = 'SELECT r.*,
                       f.user_id, f.dairy_name, f.state, f.district,
                       u.full_name AS farmer_name, u.mobile AS farmer_mobile, u.email AS farmer_email,
                       sp.code AS plan_code, sp.name AS plan_name, sp.duration_days, sp.is_premium,
                       sp.price_inr AS plan_price,
                       adm.full_name AS reviewer_name
                FROM manual_payment_requests r
                INNER JOIN farmers f ON f.id = r.farmer_id
                INNER JOIN users u ON u.id = f.user_id
                INNER JOIN subscription_plans sp ON sp.id = r.plan_id
                LEFT JOIN users adm ON adm.id = r.reviewed_by
                WHERE r.request_uuid = :uuid
                LIMIT 1';

        $row = $this->db->fetch($sql, ['uuid' => $uuid]);
        return $row ? $this->formatRow($row) : null;
    }

    /**
     * Check if a UTR number is already recorded in the system.
     */
    public function findByUtr(string $utr): ?array
    {
        $sql = 'SELECT id, request_uuid, farmer_id, verification_status, created_at
                FROM manual_payment_requests
                WHERE LOWER(TRIM(utr_number)) = LOWER(TRIM(:utr))
                LIMIT 1';

        $row = $this->db->fetch($sql, ['utr' => trim($utr)]);
        return $row ?: null;
    }

    /**
     * List all payment requests for a specific farmer.
     */
    public function listByFarmer(int $farmerId): array
    {
        $sql = 'SELECT r.*,
                       sp.code AS plan_code, sp.name AS plan_name, sp.duration_days, sp.is_premium
                FROM manual_payment_requests r
                INNER JOIN subscription_plans sp ON sp.id = r.plan_id
                WHERE r.farmer_id = :farmer_id
                ORDER BY r.created_at DESC, r.id DESC';

        $rows = $this->db->fetchAll($sql, ['farmer_id' => $farmerId]);
        return array_map([$this, 'formatRow'], $rows);
    }

    /**
     * List payment requests for Admin with flexible search, filtering, and pagination.
     */
    public function listForAdmin(array $filters = []): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = 'r.verification_status = :status';
            $params['status'] = (string) $filters['status'];
        }

        if (!empty($filters['ocr_status']) && $filters['ocr_status'] !== 'all') {
            if ($filters['ocr_status'] === 'manual_check') {
                $where[] = "r.utr_comparison_status IN ('not_detected', 'ocr_unavailable')";
            } else {
                $where[] = 'r.utr_comparison_status = :ocr_status';
                $params['ocr_status'] = (string) $filters['ocr_status'];
            }
        }

        if (!empty($filters['search'])) {
            $search = '%' . trim((string) $filters['search']) . '%';
            $where[] = '(r.utr_number LIKE :s1 OR r.request_uuid LIKE :s2 OR u.full_name LIKE :s3 OR u.mobile LIKE :s4)';
            $params['s1'] = $search;
            $params['s2'] = $search;
            $params['s3'] = $search;
            $params['s4'] = $search;
        }

        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        $limit = max(1, min(100, (int) ($filters['limit'] ?? 50)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));

        $sql = "SELECT r.*,
                       f.user_id, f.dairy_name,
                       u.full_name AS farmer_name, u.mobile AS farmer_mobile, u.email AS farmer_email,
                       sp.code AS plan_code, sp.name AS plan_name, sp.duration_days, sp.is_premium,
                       adm.full_name AS reviewer_name
                FROM manual_payment_requests r
                INNER JOIN farmers f ON f.id = r.farmer_id
                INNER JOIN users u ON u.id = f.user_id
                INNER JOIN subscription_plans sp ON sp.id = r.plan_id
                LEFT JOIN users adm ON adm.id = r.reviewed_by
                {$whereClause}
                ORDER BY r.created_at DESC, r.id DESC
                LIMIT {$limit} OFFSET {$offset}";

        $rows = $this->db->fetchAll($sql, $params);
        return array_map([$this, 'formatRow'], $rows);
    }

    /**
     * Count payment requests for Admin matching filters.
     */
    public function countForAdmin(array $filters = []): int
    {
        $where = [];
        $params = [];

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = 'r.verification_status = :status';
            $params['status'] = (string) $filters['status'];
        }

        if (!empty($filters['ocr_status']) && $filters['ocr_status'] !== 'all') {
            if ($filters['ocr_status'] === 'manual_check') {
                $where[] = "r.utr_comparison_status IN ('not_detected', 'ocr_unavailable')";
            } else {
                $where[] = 'r.utr_comparison_status = :ocr_status';
                $params['ocr_status'] = (string) $filters['ocr_status'];
            }
        }

        if (!empty($filters['search'])) {
            $search = '%' . trim((string) $filters['search']) . '%';
            $where[] = '(r.utr_number LIKE :s1 OR r.request_uuid LIKE :s2 OR u.full_name LIKE :s3 OR u.mobile LIKE :s4)';
            $params['s1'] = $search;
            $params['s2'] = $search;
            $params['s3'] = $search;
            $params['s4'] = $search;
        }

        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        $sql = "SELECT COUNT(*) AS total
                FROM manual_payment_requests r
                INNER JOIN farmers f ON f.id = r.farmer_id
                INNER JOIN users u ON u.id = f.user_id
                {$whereClause}";

        $row = $this->db->fetch($sql, $params);
        return (int) ($row['total'] ?? 0);
    }

    /**
     * Format a database row into a structured array.
     */
    public function formatRow(array $row): array
    {
        $baseUrl = rtrim((string) (dm_env('APP_URL', 'http://localhost/DairyMitra/backend/public')), '/');
        $screenshotUrl = null;
        if (!empty($row['screenshot_path'])) {
            $normalized = ltrim(str_replace('\\', '/', (string) $row['screenshot_path']), '/');
            $screenshotUrl = "{$baseUrl}/{$normalized}";
        }

        return [
            'id' => (int) $row['id'],
            'request_uuid' => (string) $row['request_uuid'],
            'farmer_id' => (int) $row['farmer_id'],
            'plan_id' => (int) $row['plan_id'],
            'payment_method' => (string) $row['payment_method'],
            'expected_amount' => (float) $row['expected_amount'],
            'submitted_amount' => (float) $row['submitted_amount'],
            'utr_number' => (string) $row['utr_number'],
            'detected_utr_number' => $row['detected_utr_number'] ? (string) $row['detected_utr_number'] : null,
            'utr_comparison_status' => (string) $row['utr_comparison_status'],
            'screenshot_path' => (string) $row['screenshot_path'],
            'screenshot_url' => $screenshotUrl,
            'screenshot_mime' => (string) $row['screenshot_mime'],
            'screenshot_size' => (int) $row['screenshot_size'],
            'verification_status' => (string) $row['verification_status'],
            'rejection_reason' => $row['rejection_reason'] ? (string) $row['rejection_reason'] : null,
            'admin_notes' => $row['admin_notes'] ? (string) $row['admin_notes'] : null,
            'reviewed_by' => $row['reviewed_by'] ? (int) $row['reviewed_by'] : null,
            'reviewed_at' => $row['reviewed_at'] ? (string) $row['reviewed_at'] : null,
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],

            // Plan details
            'plan_code' => $row['plan_code'] ?? null,
            'plan_name' => $row['plan_name'] ?? null,
            'duration_days' => isset($row['duration_days']) ? (int) $row['duration_days'] : null,
            'is_premium' => isset($row['is_premium']) ? ((int) $row['is_premium'] === 1) : null,

            // Farmer details (when joined)
            'farmer_name' => $row['farmer_name'] ?? null,
            'farmer_mobile' => $row['farmer_mobile'] ?? null,
            'farmer_email' => $row['farmer_email'] ?? null,
            'dairy_name' => $row['dairy_name'] ?? null,
            'reviewer_name' => $row['reviewer_name'] ?? null,
        ];
    }
}
