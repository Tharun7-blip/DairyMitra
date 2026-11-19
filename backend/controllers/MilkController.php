<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Validator;
use DairyMitra\Services\MilkService;

/**
 * MilkController: Ownership-scoped Milk Collection Records API (/api/v1/milk/*)
 */
class MilkController
{
    private MilkService $milkService;

    public function __construct(?MilkService $milkService = null)
    {
        $this->milkService = $milkService ?? new MilkService();
    }

    public function index(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $data = $this->milkService->listRecords($farmerId, [
            'session' => $request->query('session'),
            'from_date' => $request->query('from_date'),
            'to_date' => $request->query('to_date'),
            'search' => $request->query('search'),
            'limit' => $request->query('limit', 50),
            'offset' => $request->query('offset', 0),
        ]);

        Response::success('Milk records retrieved successfully.', $data);
    }

    public function summary(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        Response::success('Milk summary retrieved successfully.', $this->milkService->getSummary($farmerId));
    }

    public function show(Request $request): void
    {
        $farmerId = $request->farmerId();
        $id = (int) $request->param('id', 0);
        if ($farmerId === null || $id <= 0) {
            Response::error('Milk record not found.', 404);
            return;
        }

        $record = $this->milkService->getRecord($id, $farmerId);
        if (!$record) {
            Response::error('Milk record not found.', 404);
            return;
        }

        Response::success('Milk record retrieved successfully.', ['record' => $record]);
    }

    public function store(Request $request): void
    {
        $farmerId = $request->farmerId();
        $userId = $request->userId();
        if ($farmerId === null || $userId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $body = $request->body();
        $validator = Validator::make($body, [
            'record_date' => 'required|date',
            'session' => 'required|in:morning,evening',
            'quantity_litres' => 'required|numeric|min:0.1|max:5000',
            'fat_percentage' => 'nullable|numeric|min:0|max:20',
            'snf_percentage' => 'nullable|numeric|min:0|max:20',
            'rate_per_litre' => 'required|numeric|min:1|max:500',
            'notes' => 'nullable|string|max_len:500',
            'client_uuid' => 'nullable|uuid',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $record = $this->milkService->createRecord($farmerId, $userId, $body);
        Response::success('Milk record saved successfully.', ['record' => $record], 201);
    }

    public function update(Request $request): void
    {
        $farmerId = $request->farmerId();
        $id = (int) $request->param('id', 0);
        if ($farmerId === null || $id <= 0) {
            Response::error('Milk record not found.', 404);
            return;
        }

        $body = $request->body();
        $validator = Validator::make($body, [
            'record_date' => 'required|date',
            'session' => 'required|in:morning,evening',
            'quantity_litres' => 'required|numeric|min:0.1|max:5000',
            'fat_percentage' => 'nullable|numeric|min:0|max:20',
            'snf_percentage' => 'nullable|numeric|min:0|max:20',
            'rate_per_litre' => 'required|numeric|min:1|max:500',
            'notes' => 'nullable|string|max_len:500',
        ]);

        if ($validator->fails()) {
            Response::validationError($validator->errors());
            return;
        }

        $updated = $this->milkService->updateRecord($id, $farmerId, $body);
        if (!$updated) {
            Response::error('Milk record not found.', 404);
            return;
        }

        Response::success('Milk record updated successfully.', ['record' => $updated]);
    }

    public function destroy(Request $request): void
    {
        $farmerId = $request->farmerId();
        $id = (int) $request->param('id', 0);
        if ($farmerId === null || $id <= 0) {
            Response::error('Milk record not found.', 404);
            return;
        }

        $deleted = $this->milkService->deleteRecord($id, $farmerId);
        if (!$deleted) {
            Response::error('Milk record not found.', 404);
            return;
        }

        Response::success('Milk record deleted successfully.');
    }
}
