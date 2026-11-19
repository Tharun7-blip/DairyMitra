<?php
declare(strict_types=1);

namespace DairyMitra\Services;

use DairyMitra\Core\Database;
use DairyMitra\Models\Expense;
use DairyMitra\Models\MilkRecord;

/**
 * ReportService: Real-time MySQL Analytics, Period Summaries & CSV Export Data
 */
class ReportService
{
    private Database $db;
    private MilkRecord $milkModel;
    private Expense $expenseModel;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->milkModel = new MilkRecord($this->db);
        $this->expenseModel = new Expense($this->db);
    }

    public function getPeriodReport(int $farmerId, string $fromDate, string $toDate): array
    {
        $milkRow = $this->db->fetch(
            "SELECT
                COALESCE(SUM(quantity_litres), 0) AS total_litres,
                COALESCE(SUM(CASE WHEN session = 'morning' THEN quantity_litres ELSE 0 END), 0) AS morning_litres,
                COALESCE(SUM(CASE WHEN session = 'evening' THEN quantity_litres ELSE 0 END), 0) AS evening_litres,
                COALESCE(SUM(CASE WHEN session = 'morning' THEN total_amount ELSE 0 END), 0) AS morning_income_inr,
                COALESCE(SUM(CASE WHEN session = 'evening' THEN total_amount ELSE 0 END), 0) AS evening_income_inr,
                COALESCE(SUM(total_amount), 0) AS total_income_inr,
                COALESCE(AVG(fat_percentage), 0) AS avg_fat,
                COALESCE(AVG(snf_percentage), 0) AS avg_snf,
                COALESCE(AVG(rate_per_litre), 0) AS avg_rate_inr,
                COUNT(*) AS entries_count
             FROM milk_records
             WHERE farmer_id = :farmer_id
               AND record_date BETWEEN :from_date AND :to_date",
            ['farmer_id' => $farmerId, 'from_date' => $fromDate, 'to_date' => $toDate]
        );

        $expenseRow = $this->db->fetch(
            'SELECT COALESCE(SUM(amount), 0) AS total_expenses_inr, COUNT(*) AS entries_count
             FROM expenses
             WHERE farmer_id = :farmer_id
               AND expense_date BETWEEN :from_date AND :to_date',
            ['farmer_id' => $farmerId, 'from_date' => $fromDate, 'to_date' => $toDate]
        );

        $dailyBreakdown = $this->db->fetchAll(
            "SELECT
                record_date AS date,
                COALESCE(SUM(CASE WHEN session = 'morning' THEN quantity_litres ELSE 0 END), 0) AS morning_litres,
                COALESCE(SUM(CASE WHEN session = 'evening' THEN quantity_litres ELSE 0 END), 0) AS evening_litres,
                COALESCE(SUM(quantity_litres), 0) AS total_litres,
                COALESCE(SUM(total_amount), 0) AS income_inr
             FROM milk_records
             WHERE farmer_id = :farmer_id
               AND record_date BETWEEN :from_date AND :to_date
             GROUP BY record_date
             ORDER BY record_date ASC",
            ['farmer_id' => $farmerId, 'from_date' => $fromDate, 'to_date' => $toDate]
        );

        $expenseByCategory = $this->db->fetchAll(
            'SELECT category, COALESCE(SUM(amount), 0) AS total_inr, COUNT(*) AS count
             FROM expenses
             WHERE farmer_id = :farmer_id
               AND expense_date BETWEEN :from_date AND :to_date
             GROUP BY category
             ORDER BY total_inr DESC',
            ['farmer_id' => $farmerId, 'from_date' => $fromDate, 'to_date' => $toDate]
        );

        $income = round((float) ($milkRow['total_income_inr'] ?? 0), 2);
        $expenses = round((float) ($expenseRow['total_expenses_inr'] ?? 0), 2);

        return [
            'period' => ['from_date' => $fromDate, 'to_date' => $toDate],
            'milk' => [
                'total_litres' => round((float) ($milkRow['total_litres'] ?? 0), 2),
                'morning_litres' => round((float) ($milkRow['morning_litres'] ?? 0), 2),
                'evening_litres' => round((float) ($milkRow['evening_litres'] ?? 0), 2),
                'morning_income_inr' => round((float) ($milkRow['morning_income_inr'] ?? 0), 2),
                'evening_income_inr' => round((float) ($milkRow['evening_income_inr'] ?? 0), 2),
                'avg_fat' => round((float) ($milkRow['avg_fat'] ?? 0), 2),
                'avg_snf' => round((float) ($milkRow['avg_snf'] ?? 0), 2),
                'avg_rate_inr' => round((float) ($milkRow['avg_rate_inr'] ?? 0), 2),
                'entries_count' => (int) ($milkRow['entries_count'] ?? 0),
            ],
            'financials' => [
                'total_income_inr' => $income,
                'total_expenses_inr' => $expenses,
                'net_profit_inr' => round($income - $expenses, 2),
                'expense_entries_count' => (int) ($expenseRow['entries_count'] ?? 0),
            ],
            'daily_breakdown' => array_map(static fn(array $r): array => [
                'date' => $r['date'],
                'morning_litres' => round((float) $r['morning_litres'], 2),
                'evening_litres' => round((float) $r['evening_litres'], 2),
                'total_litres' => round((float) $r['total_litres'], 2),
                'income_inr' => round((float) $r['income_inr'], 2),
            ], $dailyBreakdown),
            'expense_by_category' => array_map(static fn(array $r): array => [
                'category' => $r['category'],
                'label' => Expense::CATEGORY_LABELS[$r['category']] ?? ucfirst($r['category']),
                'total_inr' => round((float) $r['total_inr'], 2),
                'count' => (int) $r['count'],
            ], $expenseByCategory),
        ];
    }

    public function buildCsvExport(int $farmerId, string $fromDate, string $toDate): array
    {
        $records = $this->db->fetchAll(
            'SELECT record_date, session, quantity_litres, fat_percentage, snf_percentage, rate_per_litre, total_amount, source, notes
             FROM milk_records
             WHERE farmer_id = :farmer_id
               AND record_date BETWEEN :from_date AND :to_date
             ORDER BY record_date ASC, FIELD(session, "morning", "evening")',
            ['farmer_id' => $farmerId, 'from_date' => $fromDate, 'to_date' => $toDate]
        );

        $headers = ['Date', 'Session', 'Quantity (L)', 'Fat (%)', 'SNF (%)', 'Rate (INR/L)', 'Total Amount (INR)', 'Source', 'Notes'];
        $rows = array_map(static fn(array $r): array => [
            $r['record_date'],
            ucfirst((string) $r['session']),
            number_format((float) $r['quantity_litres'], 2, '.', ''),
            $r['fat_percentage'] !== null ? number_format((float) $r['fat_percentage'], 2, '.', '') : '',
            $r['snf_percentage'] !== null ? number_format((float) $r['snf_percentage'], 2, '.', '') : '',
            number_format((float) $r['rate_per_litre'], 2, '.', ''),
            number_format((float) $r['total_amount'], 2, '.', ''),
            $r['source'],
            $r['notes'] ?? '',
        ], $records);

        return ['headers' => $headers, 'rows' => $rows];
    }
}
