<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * PaymentSetting Model: Admin-configurable UPI & Bank Details for Manual Subscription Payments
 */
class PaymentSetting
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    /**
     * Retrieve the current payment settings row.
     */
    public function getSettings(): array
    {
        $row = $this->db->fetch('SELECT * FROM payment_settings WHERE id = 1 LIMIT 1');
        if (!$row) {
            return [
                'id' => 1,
                'upi_id' => 'dairymitra@upi',
                'upi_qr_path' => null,
                'account_holder_name' => 'DairyMitra Pvt Ltd',
                'bank_name' => 'State Bank of India',
                'account_number' => '123456789012',
                'ifsc_code' => 'SBIN0001234',
                'payment_instructions' => 'Pay via UPI QR or Bank Transfer and upload the screenshot with UTR number.',
                'upi_enabled' => 1,
                'bank_transfer_enabled' => 1,
                'razorpay_enabled' => 1,
                'updated_by' => null,
                'updated_at' => null,
            ];
        }

        return [
            'id' => (int) $row['id'],
            'upi_id' => (string) $row['upi_id'],
            'upi_qr_path' => $row['upi_qr_path'] ? (string) $row['upi_qr_path'] : null,
            'account_holder_name' => (string) $row['account_holder_name'],
            'bank_name' => (string) $row['bank_name'],
            'account_number' => (string) $row['account_number'],
            'ifsc_code' => (string) $row['ifsc_code'],
            'payment_instructions' => (string) ($row['payment_instructions'] ?? ''),
            'upi_enabled' => (int) $row['upi_enabled'] === 1,
            'bank_transfer_enabled' => (int) $row['bank_transfer_enabled'] === 1,
            'razorpay_enabled' => (int) $row['razorpay_enabled'] === 1,
            'updated_by' => $row['updated_by'] ? (int) $row['updated_by'] : null,
            'updated_at' => $row['updated_at'] ? (string) $row['updated_at'] : null,
        ];
    }

    /**
     * Format public/farmer details, converting relative qr path to full public URL.
     */
    public function getPublicDetails(): array
    {
        $settings = $this->getSettings();
        $qrUrl = null;
        if (!empty($settings['upi_qr_path'])) {
            $qrUrl = $this->formatUrl($settings['upi_qr_path']);
        }

        return [
            'upi_enabled' => (bool) $settings['upi_enabled'],
            'bank_transfer_enabled' => (bool) $settings['bank_transfer_enabled'],
            'razorpay_enabled' => (bool) $settings['razorpay_enabled'],
            'upi_id' => $settings['upi_id'],
            'upi_qr_url' => $qrUrl,
            'account_holder_name' => $settings['account_holder_name'],
            'bank_name' => $settings['bank_name'],
            'account_number' => $settings['account_number'],
            'ifsc_code' => $settings['ifsc_code'],
            'payment_instructions' => $settings['payment_instructions'],
        ];
    }

    /**
     * Update payment settings.
     */
    public function updateSettings(array $data, ?int $adminUserId = null): bool
    {
        $fields = [];
        $params = ['id' => 1];

        if (array_key_exists('upi_id', $data)) {
            $fields[] = 'upi_id = :upi_id';
            $params['upi_id'] = trim((string) $data['upi_id']);
        }
        if (array_key_exists('upi_qr_path', $data)) {
            $fields[] = 'upi_qr_path = :upi_qr_path';
            $params['upi_qr_path'] = $data['upi_qr_path'] !== null ? trim((string) $data['upi_qr_path']) : null;
        }
        if (array_key_exists('account_holder_name', $data)) {
            $fields[] = 'account_holder_name = :account_holder_name';
            $params['account_holder_name'] = trim((string) $data['account_holder_name']);
        }
        if (array_key_exists('bank_name', $data)) {
            $fields[] = 'bank_name = :bank_name';
            $params['bank_name'] = trim((string) $data['bank_name']);
        }
        if (array_key_exists('account_number', $data)) {
            $fields[] = 'account_number = :account_number';
            $params['account_number'] = trim((string) $data['account_number']);
        }
        if (array_key_exists('ifsc_code', $data)) {
            $fields[] = 'ifsc_code = :ifsc_code';
            $params['ifsc_code'] = strtoupper(trim((string) $data['ifsc_code']));
        }
        if (array_key_exists('payment_instructions', $data)) {
            $fields[] = 'payment_instructions = :payment_instructions';
            $params['payment_instructions'] = trim((string) $data['payment_instructions']);
        }
        if (array_key_exists('upi_enabled', $data)) {
            $fields[] = 'upi_enabled = :upi_enabled';
            $params['upi_enabled'] = filter_var($data['upi_enabled'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        if (array_key_exists('bank_transfer_enabled', $data)) {
            $fields[] = 'bank_transfer_enabled = :bank_transfer_enabled';
            $params['bank_transfer_enabled'] = filter_var($data['bank_transfer_enabled'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        if (array_key_exists('razorpay_enabled', $data)) {
            $fields[] = 'razorpay_enabled = :razorpay_enabled';
            $params['razorpay_enabled'] = filter_var($data['razorpay_enabled'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }

        if (empty($fields)) {
            return false;
        }

        $fields[] = 'updated_by = :updated_by';
        $params['updated_by'] = $adminUserId;

        $sql = 'UPDATE payment_settings SET ' . implode(', ', $fields) . ', updated_at = NOW() WHERE id = :id';
        $affected = $this->db->execute($sql, $params);

        return $affected >= 0;
    }

    private function formatUrl(string $relativePath): string
    {
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
        $baseUrl = rtrim((string) (dm_env('APP_URL', 'http://localhost/DairyMitra/backend/public')), '/');
        return "{$baseUrl}/{$normalized}";
    }
}
