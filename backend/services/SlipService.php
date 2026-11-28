<?php
declare(strict_types=1);

namespace DairyMitra\Services;

use DairyMitra\Core\Database;
use DairyMitra\Models\MilkRecord;
use DairyMitra\Models\Notification;
use DairyMitra\Models\Slip;
use Throwable;

/**
 * SlipService: Free Manual Milk Slip Entry & Ownership-Scoped Slip History
 */
class SlipService
{
    private Database $db;
    private Slip $slipModel;
    private MilkRecord $milkModel;
    private Notification $notificationModel;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->slipModel = new Slip($this->db);
        $this->milkModel = new MilkRecord($this->db);
        $this->notificationModel = new Notification($this->db);
    }

    public function listSlips(int $farmerId, array $filters = []): array
    {
        return $this->slipModel->listByFarmer($farmerId, $filters);
    }

    public function getSlip(int $id, int $farmerId): ?array
    {
        return $this->slipModel->findByIdForFarmer($id, $farmerId);
    }

    /**
     * FREE for all verified non-demo farmers. Atomically creates linked milk_record + manual slip.
     */
    public function createManualSlip(int $farmerId, int $userId, array $input): array
    {
        $clientUuid = isset($input['client_uuid']) && trim((string) $input['client_uuid']) !== ''
            ? sanitize_string($input['client_uuid'], 64)
            : null;

        if ($clientUuid !== null) {
            $existing = $this->slipModel->findByClientUuid($farmerId, $clientUuid);
            if ($existing !== null) {
                return $existing;
            }
        }

        $quantity = round((float) $input['quantity_litres'], 2);
        $rate = round((float) $input['rate_per_litre'], 2);
        $totalAmount = round($quantity * $rate, 2);
        $fat = isset($input['fat_percentage']) && $input['fat_percentage'] !== '' ? round((float) $input['fat_percentage'], 2) : null;
        $snf = isset($input['snf_percentage']) && $input['snf_percentage'] !== '' ? round((float) $input['snf_percentage'], 2) : null;
        $notes = isset($input['notes']) && trim((string) $input['notes']) !== '' ? sanitize_string($input['notes'], 500) : null;

        $entryType = (($input['entry_type'] ?? 'manual') === 'ocr') ? 'ocr' : 'manual';
        $recordSource = $entryType === 'ocr' ? 'ocr_slip' : 'manual_slip';

        try {
            $this->db->beginTransaction();

            $milkRecordId = $this->milkModel->create($farmerId, [
                'record_date' => (string) $input['slip_date'],
                'session' => (string) $input['session'],
                'quantity_litres' => $quantity,
                'fat_percentage' => $fat,
                'snf_percentage' => $snf,
                'rate_per_litre' => $rate,
                'total_amount' => $totalAmount,
                'source' => $recordSource,
                'notes' => $notes,
                'client_uuid' => $clientUuid ? "slip_{$clientUuid}" : null,
            ]);

            $slipId = $this->slipModel->create($farmerId, [
                'milk_record_id' => $milkRecordId,
                'entry_type' => $entryType,
                'slip_date' => (string) $input['slip_date'],
                'session' => (string) $input['session'],
                'quantity_litres' => $quantity,
                'fat_percentage' => $fat,
                'snf_percentage' => $snf,
                'rate_per_litre' => $rate,
                'total_amount' => $totalAmount,
                'notes' => $notes,
                'image_path' => isset($input['image_path']) ? sanitize_string($input['image_path'], 255) : null,
                'ocr_raw_text' => isset($input['ocr_raw_text']) ? (string) $input['ocr_raw_text'] : null,
                'ocr_extracted_json' => isset($input['ocr_extracted_json']) ? (string) $input['ocr_extracted_json'] : null,
                'verification_status' => 'verified',
                'client_uuid' => $clientUuid,
            ]);

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        $notifTitle = $entryType === 'ocr' ? 'OCR Milk Slip Verified & Saved' : 'Manual Milk Slip Saved';
        $this->notificationModel->create(
            $userId,
            'milk_saved',
            $notifTitle,
            sprintf('Saved %.2f L (%s) slip for ₹%.2f on %s.', $quantity, $input['session'], $totalAmount, $input['slip_date']),
            ['slip_id' => $slipId, 'milk_record_id' => $milkRecordId]
        );

        return $this->slipModel->findByIdForFarmer($slipId, $farmerId) ?? [];
    }

    public function updateSlip(int $id, int $farmerId, array $input): ?array
    {
        $existing = $this->slipModel->findByIdForFarmer($id, $farmerId);
        if (!$existing) {
            return null;
        }

        $quantity = round((float) $input['quantity_litres'], 2);
        $rate = round((float) $input['rate_per_litre'], 2);
        $totalAmount = round($quantity * $rate, 2);
        $fat = isset($input['fat_percentage']) && $input['fat_percentage'] !== '' ? round((float) $input['fat_percentage'], 2) : null;
        $snf = isset($input['snf_percentage']) && $input['snf_percentage'] !== '' ? round((float) $input['snf_percentage'], 2) : null;
        $notes = isset($input['notes']) && trim((string) $input['notes']) !== '' ? sanitize_string($input['notes'], 500) : null;

        $this->db->beginTransaction();
        try {
            $this->slipModel->updateForFarmer($id, $farmerId, [
                'slip_date' => (string) $input['slip_date'],
                'session' => (string) $input['session'],
                'quantity_litres' => $quantity,
                'fat_percentage' => $fat,
                'snf_percentage' => $snf,
                'rate_per_litre' => $rate,
                'total_amount' => $totalAmount,
                'notes' => $notes,
            ]);

            if (!empty($existing['milk_record_id'])) {
                $this->milkModel->updateForFarmer((int) $existing['milk_record_id'], $farmerId, [
                    'record_date' => (string) $input['slip_date'],
                    'session' => (string) $input['session'],
                    'quantity_litres' => $quantity,
                    'fat_percentage' => $fat,
                    'snf_percentage' => $snf,
                    'rate_per_litre' => $rate,
                    'total_amount' => $totalAmount,
                    'notes' => $notes,
                ]);
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $this->slipModel->findByIdForFarmer($id, $farmerId);
    }

    public function deleteSlip(int $id, int $farmerId): bool
    {
        return $this->slipModel->deleteForFarmer($id, $farmerId);
    }
}
