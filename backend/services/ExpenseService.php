<?php
declare(strict_types=1);

namespace DairyMitra\Services;

use DairyMitra\Core\Database;
use DairyMitra\Models\Expense;

/**
 * ExpenseService: Ownership-scoped farm expense management in INR
 */
class ExpenseService
{
    private Expense $expenseModel;

    public function __construct(?Database $db = null)
    {
        $this->expenseModel = new Expense($db ?? Database::getInstance());
    }

    public function listExpenses(int $farmerId, array $filters = []): array
    {
        return $this->expenseModel->listByFarmer($farmerId, $filters);
    }

    public function getExpense(int $id, int $farmerId): ?array
    {
        return $this->expenseModel->findByIdForFarmer($id, $farmerId);
    }

    public function createExpense(int $farmerId, array $input): array
    {
        $clientUuid = isset($input['client_uuid']) && trim((string) $input['client_uuid']) !== ''
            ? sanitize_string($input['client_uuid'], 64)
            : null;

        if ($clientUuid !== null) {
            $existing = $this->expenseModel->findByClientUuid($farmerId, $clientUuid);
            if ($existing !== null) {
                return $existing;
            }
        }

        $id = $this->expenseModel->create($farmerId, [
            'expense_date' => (string) $input['expense_date'],
            'category' => (string) $input['category'],
            'amount' => round((float) $input['amount'], 2),
            'description' => isset($input['description']) && trim((string) $input['description']) !== '' ? sanitize_string($input['description'], 500) : null,
            'payment_mode' => (string) ($input['payment_mode'] ?? 'cash'),
            'client_uuid' => $clientUuid,
        ]);

        return $this->expenseModel->findByIdForFarmer($id, $farmerId) ?? [];
    }

    public function updateExpense(int $id, int $farmerId, array $input): ?array
    {
        $existing = $this->expenseModel->findByIdForFarmer($id, $farmerId);
        if (!$existing) {
            return null;
        }

        $this->expenseModel->updateForFarmer($id, $farmerId, [
            'expense_date' => (string) $input['expense_date'],
            'category' => (string) $input['category'],
            'amount' => round((float) $input['amount'], 2),
            'description' => isset($input['description']) && trim((string) $input['description']) !== '' ? sanitize_string($input['description'], 500) : null,
            'payment_mode' => (string) ($input['payment_mode'] ?? $existing['payment_mode']),
        ]);

        return $this->expenseModel->findByIdForFarmer($id, $farmerId);
    }

    public function deleteExpense(int $id, int $farmerId): bool
    {
        return $this->expenseModel->deleteForFarmer($id, $farmerId);
    }

    public function getCategories(): array
    {
        $list = [];
        foreach (Expense::CATEGORY_LABELS as $code => $label) {
            $list[] = ['code' => $code, 'label' => $label];
        }
        return $list;
    }
}
