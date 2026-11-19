<?php
declare(strict_types=1);

namespace DairyMitra\Models;

use DairyMitra\Core\Database;

/**
 * Expense Model: Ownership-scoped PDO queries for `expenses`
 */
class Expense
{
    public const ALLOWED_CATEGORIES = [
        'cattle_feed',
        'veterinary',
        'medicine',
        'labour',
        'transportation',
        'equipment',
        'other',
    ];

    public const CATEGORY_LABELS = [
        'cattle_feed' => 'Cattle Feed',
        'veterinary' => 'Veterinary',
        'medicine' => 'Medicine',
        'labour' => 'Labour',
        'transportation' => 'Transportation',
        'equipment' => 'Equipment',
        'other' => 'Other',
    ];

    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function listByFarmer(int $farmerId, array $filters = []): array
    {
        $where = ['farmer_id = :farmer_id'];
        $params = ['farmer_id' => $farmerId];

        if (!empty($filters['category']) && in_array($filters['category'], self::ALLOWED_CATEGORIES, true)) {
            $where[] = 'category = :category';
            $params['category'] = $filters['category'];
        }
        if (!empty($filters['from_date'])) {
            $where[] = 'expense_date >= :from_date';
            $params['from_date'] = $filters['from_date'];
        }
        if (!empty($filters['to_date'])) {
            $where[] = 'expense_date <= :to_date';
            $params['to_date'] = $filters['to_date'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(description LIKE :search OR category LIKE :search2)';
            $like = '%' . $filters['search'] . '%';
            $params['search'] = $like;
            $params['search2'] = $like;
        }

        $limit = max(1, min(200, (int) ($filters['limit'] ?? 50)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));
        $whereSql = implode(' AND ', $where);

        $countRow = $this->db->fetch(
            "SELECT COUNT(*) AS total, COALESCE(SUM(amount), 0) AS total_amount FROM expenses WHERE {$whereSql}",
            $params
        );

        $rows = $this->db->fetchAll(
            "SELECT * FROM expenses
             WHERE {$whereSql}
             ORDER BY expense_date DESC, id DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        return [
            'expenses' => array_map([self::class, 'formatRow'], $rows),
            'total' => (int) ($countRow['total'] ?? 0),
            'total_amount_inr' => round((float) ($countRow['total_amount'] ?? 0), 2),
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    public function findByIdForFarmer(int $id, int $farmerId): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM expenses WHERE id = :id AND farmer_id = :farmer_id LIMIT 1',
            ['id' => $id, 'farmer_id' => $farmerId]
        );
        return $row ? self::formatRow($row) : null;
    }

    public function findByClientUuid(int $farmerId, string $clientUuid): ?array
    {
        $row = $this->db->fetch(
            'SELECT * FROM expenses WHERE farmer_id = :farmer_id AND client_uuid = :client_uuid LIMIT 1',
            ['farmer_id' => $farmerId, 'client_uuid' => $clientUuid]
        );
        return $row ? self::formatRow($row) : null;
    }

    public function create(int $farmerId, array $data): int
    {
        $this->db->execute(
            'INSERT INTO expenses (farmer_id, expense_date, category, amount, description, payment_mode, client_uuid)
             VALUES (:farmer_id, :expense_date, :category, :amount, :description, :payment_mode, :client_uuid)',
            [
                'farmer_id' => $farmerId,
                'expense_date' => $data['expense_date'],
                'category' => $data['category'],
                'amount' => $data['amount'],
                'description' => $data['description'] ?? null,
                'payment_mode' => $data['payment_mode'] ?? 'cash',
                'client_uuid' => $data['client_uuid'] ?? null,
            ]
        );

        return (int) $this->db->lastInsertId();
    }

    public function updateForFarmer(int $id, int $farmerId, array $data): bool
    {
        return $this->db->execute(
            'UPDATE expenses
             SET expense_date = :expense_date,
                 category = :category,
                 amount = :amount,
                 description = :description,
                 payment_mode = :payment_mode
             WHERE id = :id AND farmer_id = :farmer_id',
            [
                'expense_date' => $data['expense_date'],
                'category' => $data['category'],
                'amount' => $data['amount'],
                'description' => $data['description'] ?? null,
                'payment_mode' => $data['payment_mode'] ?? 'cash',
                'id' => $id,
                'farmer_id' => $farmerId,
            ]
        ) >= 0;
    }

    public function deleteForFarmer(int $id, int $farmerId): bool
    {
        return $this->db->execute(
            'DELETE FROM expenses WHERE id = :id AND farmer_id = :farmer_id',
            ['id' => $id, 'farmer_id' => $farmerId]
        ) > 0;
    }

    public function getDashboardAggregates(int $farmerId): array
    {
        $monthStart = date('Y-m-01');

        $overall = $this->db->fetch(
            'SELECT COALESCE(SUM(amount), 0) AS total_expenses_inr, COUNT(*) AS total_entries
             FROM expenses WHERE farmer_id = :farmer_id',
            ['farmer_id' => $farmerId]
        );

        $monthRow = $this->db->fetch(
            'SELECT COALESCE(SUM(amount), 0) AS month_expenses_inr
             FROM expenses WHERE farmer_id = :farmer_id AND expense_date >= :month_start',
            ['farmer_id' => $farmerId, 'month_start' => $monthStart]
        );

        $byCategory = $this->db->fetchAll(
            'SELECT category, COALESCE(SUM(amount), 0) AS total_inr, COUNT(*) AS count
             FROM expenses
             WHERE farmer_id = :farmer_id AND expense_date >= :month_start
             GROUP BY category
             ORDER BY total_inr DESC',
            ['farmer_id' => $farmerId, 'month_start' => $monthStart]
        );

        return [
            'total_expenses_inr' => round((float) ($overall['total_expenses_inr'] ?? 0), 2),
            'total_entries' => (int) ($overall['total_entries'] ?? 0),
            'month_expenses_inr' => round((float) ($monthRow['month_expenses_inr'] ?? 0), 2),
            'month_by_category' => array_map(static fn(array $r): array => [
                'category' => $r['category'],
                'label' => self::CATEGORY_LABELS[$r['category']] ?? ucfirst($r['category']),
                'total_inr' => round((float) $r['total_inr'], 2),
                'count' => (int) $r['count'],
            ], $byCategory),
        ];
    }

    public static function formatRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'farmer_id' => (int) $row['farmer_id'],
            'expense_date' => $row['expense_date'],
            'category' => $row['category'],
            'category_label' => self::CATEGORY_LABELS[$row['category']] ?? ucfirst((string) $row['category']),
            'amount' => (float) $row['amount'],
            'description' => $row['description'],
            'payment_mode' => $row['payment_mode'],
            'client_uuid' => $row['client_uuid'] ?? null,
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }
}
