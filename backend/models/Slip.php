<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * Slip Model: Ownership-scoped PDO queries for `slips`
 * Manual slip entry is FREE; OCR slip scanning is PREMIUM-only.
 */
class Slip
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function listByFarmer(int $farmerId, array $filters = []): array
    {
        $where = ['farmer_id = :farmer_id'];
        $params = ['farmer_id' => $farmerId];

        if (!empty($filters['entry_type']) && in_array($filters['entry_type'], ['manual', 'ocr'], true)) {
            $where[] = 'entry_type = :entry_type';
            $params['entry_type'] = $filters['entry_type'];
        }
        if (!empty($filters['session']) && in_array($filters['session'], ['morning', 'evening'], true)) {
            $where[] = 'session = :session';
            $params['session'] = $filters['session'];
        }
        if (!empty($filters['from_date'])) {
            $where[] = 'slip_date >= :from_date';
            $params['from_date'] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[] = 'slip_date <= :to_date';
            $params['to_date'] = $filters['to_date'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(notes LIKE :search OR slip_date LIKE :search2)';
            $like = '%' . $filters['search'] . '%';
            $params['search'] = $like;
            $params['search2'] = $like;
        }

        $limit = max(1, min(200, (int) ($filters['limit'] ?? 50)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));
        $whereSql = implode(' AND ', $where);

        $countRow = $this->db->fetch("SELECT COUNT(*) AS total FROM slips WHERE {$whereSql}", $params);
        $rows = $this->db->fetchAll(
            "SELECT * FROM slips
             WHERE {$whereSql}
             ORDER BY slip_date DESC, id DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        return [
            'slips' => array_map([self::class, 'formatRow'], $rows),
            'total' => (int) ($countRow['total'] ?? 0),
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    public function findByIdForFarmer(int $id, int $farmerId): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM slips WHERE id = :id AND farmer_id = :farmer_id LIMIT 1',
            ['id' => $id, 'farmer_id' => $farmerId]
        );
        return $row ? self::formatRow($row) : null;
    }

    public function findByClientUuid(int $farmerId, string $clientUuid): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM slips WHERE farmer_id = :farmer_id AND client_uuid = :client_uuid LIMIT 1',
            ['farmer_id' => $farmerId, 'client_uuid' => $clientUuid]
        );
        return $row ? self::formatRow($row) : null;
    }

    public function create(int $farmerId, array $data): int
    {
        $this->db->execute(
            'INSERT INTO slips
                (farmer_id, milk_record_id, entry_type, slip_date, session, quantity_litres, fat_percentage, snf_percentage,
                 rate_per_litre, total_amount, notes, image_path, ocr_raw_text, ocr_extracted_json, ocr_confidence, verification_status, client_uuid)
             VALUES
                (:farmer_id, :milk_record_id, :entry_type, :slip_date, :session, :quantity_litres, :fat_percentage, :snf_percentage,
                 :rate_per_litre, :total_amount, :notes, :image_path, :ocr_raw_text, :ocr_extracted_json, :ocr_confidence, :verification_status, :client_uuid)',
            [
                'farmer_id' => $farmerId,
                'milk_record_id' => $data['milk_record_id'] ?? null,
                'entry_type' => $data['entry_type'] ?? 'manual',
                'slip_date' => $data['slip_date'],
                'session' => $data['session'],
                'quantity_litres' => $data['quantity_litres'],
                'fat_percentage' => $data['fat_percentage'] ?? null,
                'snf_percentage' => $data['snf_percentage'] ?? null,
                'rate_per_litre' => $data['rate_per_litre'],
                'total_amount' => $data['total_amount'],
                'notes' => $data['notes'] ?? null,
                'image_path' => $data['image_path'] ?? null,
                'ocr_raw_text' => $data['ocr_raw_text'] ?? null,
                'ocr_extracted_json' => $data['ocr_extracted_json'] ?? null,
                'ocr_confidence' => $data['ocr_confidence'] ?? null,
                'verification_status' => $data['verification_status'] ?? 'verified',
                'client_uuid' => $data['client_uuid'] ?? null,
            ]
        );

        return (int) $this->db->lastInsertId();
    }

    public function updateForFarmer(int $id, int $farmerId, array $data): bool
    {
        return $this->db->execute(
            'UPDATE slips
             SET slip_date = :slip_date,
                 session = :session,
                 quantity_litres = :quantity_litres,
                 fat_percentage = :fat_percentage,
                 snf_percentage = :snf_percentage,
                 rate_per_litre = :rate_per_litre,
                 total_amount = :total_amount,
                 notes = :notes
             WHERE id = :id AND farmer_id = :farmer_id',
            [
                'slip_date' => $data['slip_date'],
                'session' => $data['session'],
                'quantity_litres' => $data['quantity_litres'],
                'fat_percentage' => $data['fat_percentage'] ?? null,
                'snf_percentage' => $data['snf_percentage'] ?? null,
                'rate_per_litre' => $data['rate_per_litre'],
                'total_amount' => $data['total_amount'],
                'notes' => $data['notes'] ?? null,
                'id' => $id,
                'farmer_id' => $farmerId,
            ]
        ) >= 0;
    }

    public function deleteForFarmer(int $id, int $farmerId): bool
    {
        return $this->db->execute(
            'DELETE FROM slips WHERE id = :id AND farmer_id = :farmer_id',
            ['id' => $id, 'farmer_id' => $farmerId]
        ) > 0;
    }

    public static function formatRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'farmer_id' => (int) $row['farmer_id'],
            'milk_record_id' => $row['milk_record_id'] !== null ? (int) $row['milk_record_id'] : null,
            'entry_type' => $row['entry_type'],
            'slip_date' => $row['slip_date'],
            'session' => $row['session'],
            'quantity_litres' => (float) $row['quantity_litres'],
            'fat_percentage' => $row['fat_percentage'] !== null ? (float) $row['fat_percentage'] : null,
            'snf_percentage' => $row['snf_percentage'] !== null ? (float) $row['snf_percentage'] : null,
            'rate_per_litre' => (float) $row['rate_per_litre'],
            'total_amount' => (float) $row['total_amount'],
            'notes' => $row['notes'],
            'image_path' => $row['image_path'],
            'ocr_confidence' => $row['ocr_confidence'] !== null ? (float) $row['ocr_confidence'] : null,
            'verification_status' => $row['verification_status'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
