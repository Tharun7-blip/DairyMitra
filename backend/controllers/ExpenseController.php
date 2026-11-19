<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Validator;
use DairyMitra\Models\Expense;
use DairyMitra\Services\ExpenseService;

/**
 * ExpenseController: Ownership-scoped Farm Expense API (/api/v1/expenses/*)
 */
class ExpenseController
{
    private ExpenseService $expenseService;

    public function __construct(?ExpenseService $expenseService = null)
    {
        $this->expenseService = $expenseService ?? new ExpenseService();
    }

    public function categories(Request $request): void
    {
        Response::success('Expense categories retrieved successfully.', [
            'categories' => $this->expenseService->getCategories(),
        ]);
    }

    public function index(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $data = $this->expenseService->listExpenses($farmerId, [
            'category' => $request->query('category'),
            'from_date' => $request->query('from_date'),
            'to_date' => $request->query('to_date'),
            'search' => $request->query('search'),
            'limit' => $request->query('limit', 50),
            'offset' => $request->query('offset', 0),
        ]);

        Response::success('Expenses retrieved successfully.', $data);
    }

    public function show(Request $request): void
    {
        $farmerId = $request->farmerId();
        $id = (int) $request->param('id', 0);
        if ($farmerId === null || $id <= 0) {
            Response::error('Expense record not found.', 404);
            return;
        }

        $expense = $this->expenseService->getExpense($id, $farmerId);
        if (!$expense) {
            Response::error('Expense record not found.', 404);
            return;
        }

        Response::success('Expense retrieved successfully.', ['expense' => $expense]);
    }

    public function store(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $body = $request->body();
        $categoriesCsv = implode(',', Expense::ALLOWED_CATEGORIES);
        $validator = Validator::make($body, [
            'expense_date' => 'required|date',
            'category' => "required|in:{$categoriesCsv}",
            'amount' => 'required|numeric|min:1|max:10000000',
            'description' => 'nullable|string|max_len:500',
            'payment_mode' => 'nullable|in:cash,upi,bank_transfer,other',
            'client_uuid' => 'nullable|uuid',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $expense = $this->expenseService->createExpense($farmerId, $body);
        Response::success('Expense saved successfully.', ['expense' => $expense], 201);
    }

    public function update(Request $request): void
    {
        $farmerId = $request->farmerId();
        $id = (int) $request->param('id', 0);
        if ($farmerId === null || $id <= 0) {
            Response::error('Expense record not found.', 404);
            return;
        }

        $body = $request->body();
        $categoriesCsv = implode(',', Expense::ALLOWED_CATEGORIES);
        $validator = Validator::make($body, [
            'expense_date' => 'required|date',
            'category' => "required|in:{$categoriesCsv}",
            'amount' => 'required|numeric|min:1|max:10000000',
            'description' => 'nullable|string|max_len:500',
            'payment_mode' => 'nullable|in:cash,upi,bank_transfer,other',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $updated = $this->expenseService->updateExpense($id, $farmerId, $body);
        if (!$updated) {
            Response::error('Expense record not found.', 404);
            return;
        }

        Response::success('Expense updated successfully.', ['expense' => $updated]);
    }

    public function destroy(Request $request): void
    {
        $farmerId = $request->farmerId();
        $id = (int) $request->param('id', 0);
        if ($farmerId === null || $id <= 0) {
            Response::error('Expense record not found.', 404);
            return;
        }

        if (!$this->expenseService->deleteExpense($id, $farmerId)) {
            Response::error('Expense record not found.', 404);
            return;
        }

        Response::success('Expense deleted successfully.');
    }
}
