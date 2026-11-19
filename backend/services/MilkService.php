<?php
declare(strict_types=1);

namespace DairyMitra\Services;

use DairyMitra\Core\Database;
use DairyMitra\Models\MilkRecord;
use DairyMitra\Models\Notification;

/**
 * MilkService: Backend-validated milk collection calculations and ownership-scoped CRUD
 */
class MilkService
{
    private MilkRecord $milkModel;
    private Notification $notificationModel;

    public function __construct(?Database $db = null)
    {
        $database = $db ?? Database::getInstance();
        $this->milkModel = new MilkRecord($database);
        $this->notificationModel = new Notification($database);
    }

    public function listRecords(int $farmerId, array $filters = []): array
    {
        return $this->milkModel->listByFarmer($farmerId, $filters);
    }

    public function getRecord(int $id, int $farmerId): ?array
    {
        return $this->milkModel->findByIdForFarmer($id, $farmerId);
    }

    public function createRecord(int $farmerId, int $userId, array $input): array
    {
        $clientUuid = isset($input['client_uuid']) && trim((string) $input['client_uuid']) !== ''
            ? sanitize_string($input['client_uuid'], 64)
            : null;

        // Offline sync duplicate prevention: return existing record idempotently
        if ($clientUuid !== null) {
            $existing = $this->milkModel->findByClientUuid($farmerId, $clientUuid);
            if ($existing !== null) {
                return $existing;
            }
        }

        $quantity = round((float) $input['quantity_litres'], 2);
        $rate = round((float) $input['rate_per_litre'], 2);
        $totalAmount = round($quantity * $rate, 2);

        $data = [
            'record_date' => (string) $input['record_date'],
            'session' => (string) $input['session'],
            'quantity_litres' => $quantity,
            'fat_percentage' => isset($input['fat_percentage']) && $input['fat_percentage'] !== '' ? round((float) $input['fat_percentage'], 2) : null,
            'snf_percentage' => isset($input['snf_percentage']) && $input['snf_percentage'] !== '' ? round((float) $input['snf_percentage'], 2) : null,
            'rate_per_litre' => $rate,
            'total_amount' => $totalAmount,
            'source' => 'direct',
            'notes' => isset($input['notes']) && trim((string) $input['notes']) !== '' ? sanitize_string($input['notes'], 500) : null,
            'client_uuid' => $clientUuid,
        ];

        $id = $this->milkModel->create($farmerId, $data);
        $record = $this->milkModel->findByIdForFarmer($id, $farmerId);

        $sessionLabel = ucfirst($data['session']);
        $this->notificationModel->create(
            $userId,
            'milk_saved',
            "{$sessionLabel} Milk Record Saved",
            sprintf('Recorded %.2f L at ₹%.2f/L (Total ₹%.2f) for %s.', $quantity, $rate, $totalAmount, $data['record_date']),
            ['milk_record_id' => $id]
        );

        return $record ?? [];
    }

    public function updateRecord(int $id, int $farmerId, array $input): ?array
    {
        $existing = $this->milkModel->findByIdForFarmer($id, $farmerId);
        if (!$existing) {
            return null;
        }

        $quantity = round((float) $input['quantity_litres'], 2);
        $rate = round((float) $input['rate_per_litre'], 2);
        $totalAmount = round($quantity * $rate, 2);

        $this->milkModel->updateForFarmer($id, $farmerId, [
            'record_date' => (string) $input['record_date'],
            'session' => (string) $input['session'],
            'quantity_litres' => $quantity,
            'fat_percentage' => isset($input['fat_percentage']) && $input['fat_percentage'] !== '' ? round((float) $input['fat_percentage'], 2) : null,
            'snf_percentage' => isset($input['snf_percentage']) && $input['snf_percentage'] !== '' ? round((float) $input['snf_percentage'], 2) : null,
            'rate_per_litre' => $rate,
            'total_amount' => $totalAmount,
            'notes' => isset($input['notes']) && trim((string) $input['notes']) !== '' ? sanitize_string($input['notes'], 500) : null,
        ]);

        return $this->milkModel->findByIdForFarmer($id, $farmerId);
    }

    public function deleteRecord(int $id, int $farmerId): bool
    {
        return $this->milkModel->deleteForFarmer($id, $farmerId);
    }

    public function getSummary(int $farmerId): array
    {
        return $this->milkModel->getDashboardAggregates($farmerId);
    }
}
