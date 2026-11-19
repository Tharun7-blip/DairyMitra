<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * MilkRecord Model: Ownership-scoped PDO queries for `milk_records`
 */
class MilkRecord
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

        if (!empty($filters['session']) && in_array($filters['session'], ['morning', 'evening'], true)) {
            $where[] = 'session = :session';
            $params['session'] = $filters['session'];
        }
        if (!empty($filters['from_date'])) {
            $where[] = 'record_date >= :from_date';
            $params['from_date'] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[] = 'record_date <= :to_date';
            $params['to_date'] = $filters['to_date'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(notes LIKE :search OR record_date LIKE :search2 OR session LIKE :search3)';
            $like = '%' . $filters['search'] . '%';
            $params['search'] = $like;
            $params['search2'] = $like;
            $params['search3'] = $like;
        }

        $limit = max(1, min(200, (int) ($filters['limit'] ?? 50)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));

        $whereSql = implode(' AND ', $where);
        $countRow = $this->db->fetch(
            "SELECT COUNT(*) AS total FROM milk_records WHERE {$whereSql}",
            $params
        );

        $rows = $this->db->fetchAll(
            "SELECT * FROM milk_records
             WHERE {$whereSql}
             ORDER BY record_date DESC, FIELD(session, 'evening', 'morning'), id DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        return [
            'records' => array_map([self::class, 'formatRow'], $rows),
            'total' => (int) ($countRow['total'] ?? 0),
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    public function findByIdForFarmer(int $id, int $farmerId): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM milk_records WHERE id = :id AND farmer_id = :farmer_id LIMIT 1',
            ['id' => $id, 'farmer_id' => $farmerId]
        );
        return $row ? self::formatRow($row) : null;
    }

    public function findByClientUuid(int $farmerId, string $clientUuid): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM milk_records WHERE farmer_id = :farmer_id AND client_uuid = :client_uuid LIMIT 1',
            ['farmer_id' => $farmerId, 'client_uuid' => $clientUuid]
        );
        return $row ? self::formatRow($row) : null;
    }

    public function create(int $farmerId, array $data): int
    {
        $this->db->execute(
            'INSERT INTO milk_records
                (farmer_id, record_date, session, quantity_litres, fat_percentage, snf_percentage, rate_per_litre, total_amount, source, notes, client_uuid)
             VALUES
                (:farmer_id, :record_date, :session, :quantity_litres, :fat_percentage, :snf_percentage, :rate_per_litre, :total_amount, :source, :notes, :client_uuid)',
            [
                'farmer_id' => $farmerId,
                'record_date' => $data['record_date'],
                'session' => $data['session'],
                'quantity_litres' => $data['quantity_litres'],
                'fat_percentage' => $data['fat_percentage'] ?? null,
                'snf_percentage' => $data['snf_percentage'] ?? null,
                'rate_per_litre' => $data['rate_per_litre'],
                'total_amount' => $data['total_amount'],
                'source' => $data['source'] ?? 'direct',
                'notes' => $data['notes'] ?? null,
                'client_uuid' => $data['client_uuid'] ?? null,
            ]
        );

        return (int) $this->db->lastInsertId();
    }

    public function updateForFarmer(int $id, int $farmerId, array $data): bool
    {
        $affected = $this->db->execute(
            'UPDATE milk_records
             SET record_date = :record_date,
                 session = :session,
                 quantity_litres = :quantity_litres,
                 fat_percentage = :fat_percentage,
                 snf_percentage = :snf_percentage,
                 rate_per_litre = :rate_per_litre,
                 total_amount = :total_amount,
                 notes = :notes
             WHERE id = :id AND farmer_id = :farmer_id',
            [
                'record_date' => $data['record_date'],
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
        );

        return $affected >= 0;
    }

    public function deleteForFarmer(int $id, int $farmerId): bool
    {
        return $this->db->execute(
            'DELETE FROM milk_records WHERE id = :id AND farmer_id = :farmer_id',
            ['id' => $id, 'farmer_id' => $farmerId]
        ) > 0;
    }

    public function getDashboardAggregates(int $farmerId): array
    {
        $monthStart = date('Y-m-01');
        $today = date('Y-m-d');

        $overall = $this->db->fetch(
            "SELECT
                COALESCE(SUM(quantity_litres), 0) AS total_litres,
                COALESCE(SUM(CASE WHEN session = 'morning' THEN quantity_litres ELSE 0 END), 0) AS morning_litres,
                COALESCE(SUM(CASE WHEN session = 'evening' THEN quantity_litres ELSE 0 END), 0) AS evening_litres,
                COALESCE(SUM(total_amount), 0) AS total_income_inr,
                COALESCE(AVG(fat_percentage), 0) AS avg_fat,
                COALESCE(AVG(snf_percentage), 0) AS avg_snf,
                COUNT(*) AS total_entries
             FROM milk_records
             WHERE farmer_id = :farmer_id",
            ['farmer_id' => $farmerId]
        );

        $todayRow = $this->db->fetch(
            "SELECT
                COALESCE(SUM(quantity_litres), 0) AS today_litres,
                COALESCE(SUM(CASE WHEN session = 'morning' THEN quantity_litres ELSE 0 END), 0) AS today_morning_litres,
                COALESCE(SUM(CASE WHEN session = 'evening' THEN quantity_litres ELSE 0 END), 0) AS today_evening_litres,
                COALESCE(SUM(total_amount), 0) AS today_income_inr
             FROM milk_records
             WHERE farmer_id = :farmer_id AND record_date = :today",
            ['farmer_id' => $farmerId, 'today' => $today]
        );

        $monthRow = $this->db->fetch(
            "SELECT
                COALESCE(SUM(quantity_litres), 0) AS month_litres,
                COALESCE(SUM(CASE WHEN session = 'morning' THEN quantity_litres ELSE 0 END), 0) AS month_morning_litres,
                COALESCE(SUM(CASE WHEN session = 'evening' THEN quantity_litres ELSE 0 END), 0) AS month_evening_litres,
                COALESCE(SUM(total_amount), 0) AS month_income_inr
             FROM milk_records
             WHERE farmer_id = :farmer_id AND record_date >= :month_start",
            ['farmer_id' => $farmerId, 'month_start' => $monthStart]
        );

        return [
            'total_litres' => round((float) ($overall['total_litres'] ?? 0), 2),
            'morning_litres' => round((float) ($overall['morning_litres'] ?? 0), 2),
            'evening_litres' => round((float) ($overall['evening_litres'] ?? 0), 2),
            'total_income_inr' => round((float) ($overall['total_income_inr'] ?? 0), 2),
            'avg_fat' => round((float) ($overall['avg_fat'] ?? 0), 2),
            'avg_snf' => round((float) ($overall['avg_snf'] ?? 0), 2),
            'total_entries' => (int) ($overall['total_entries'] ?? 0),
            'today_litres' => round((float) ($todayRow['today_litres'] ?? 0), 2),
            'today_morning_litres' => round((float) ($todayRow['today_morning_litres'] ?? 0), 2),
            'today_evening_litres' => round((float) ($todayRow['today_evening_litres'] ?? 0), 2),
            'today_income_inr' => round((float) ($todayRow['today_income_inr'] ?? 0), 2),
            'month_litres' => round((float) ($monthRow['month_litres'] ?? 0), 2),
            'month_morning_litres' => round((float) ($monthRow['month_morning_litres'] ?? 0), 2),
            'month_evening_litres' => round((float) ($monthRow['month_evening_litres'] ?? 0), 2),
            'month_income_inr' => round((float) ($monthRow['month_income_inr'] ?? 0), 2),
        ];
    }

    public static function formatRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'farmer_id' => (int) $row['farmer_id'],
            'record_date' => $row['record_date'],
            'session' => $row['session'],
            'quantity_litres' => (float) $row['quantity_litres'],
            'fat_percentage' => $row['fat_percentage'] !== null ? (float) $row['fat_percentage'] : null,
            'snf_percentage' => $row['snf_percentage'] !== null ? (float) $row['snf_percentage'] : null,
            'rate_per_litre' => (float) $row['rate_per_litre'],
            'total_amount' => (float) $row['total_amount'],
            'source' => $row['source'],
            'notes' => $row['notes'],
            'client_uuid' => $row['client_uuid'] ?? null,
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
