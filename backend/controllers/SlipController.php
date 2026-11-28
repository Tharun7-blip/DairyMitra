<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Validator;
use DairyMitra\Services\OcrService;
use DairyMitra\Services\SlipService;

/**
 * SlipController: FREE Manual Milk Slips & PREMIUM-ONLY OCR Slip Scanning (/api/v1/slips/*)
 */
class SlipController
{
    private SlipService $slipService;
    private OcrService $ocrService;

    public function __construct(?SlipService $slipService = null, ?OcrService $ocrService = null)
    {
        $this->slipService = $slipService ?? new SlipService();
        $this->ocrService = $ocrService ?? new OcrService();
    }

    public function index(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $data = $this->slipService->listSlips($farmerId, [
            'entry_type' => $request->query('entry_type'),
            'session' => $request->query('session'),
            'from_date' => $request->query('from_date'),
            'to_date' => $request->query('to_date'),
            'search' => $request->query('search'),
            'limit' => $request->query('limit', 50),
            'offset' => $request->query('offset', 0),
        ]);

        Response::success('Milk slips retrieved successfully.', $data);
    }

    public function show(Request $request): void
    {
        $farmerId = $request->farmerId();
        $id = (int) $request->param('id', 0);
        if ($farmerId === null || $id <= 0) {
            Response::error('Milk slip not found.', 404);
            return;
        }

        $slip = $this->slipService->getSlip($id, $farmerId);
        if (!$slip) {
            Response::error('Milk slip not found.', 404);
            return;
        }

        Response::success('Milk slip retrieved successfully.', ['slip' => $slip]);
    }

    /**
     * POST /api/v1/slips/manual (FREE for every registered farmer; blocked for demo accounts)
     */
    public function storeManual(Request $request): void
    {
        $farmerId = $request->farmerId();
        $userId = $request->userId();
        if ($farmerId === null || $userId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $body = $request->body();
        // Only manual entry is allowed on this FREE endpoint; OCR entry requires active Premium
        if (($body['entry_type'] ?? 'manual') === 'ocr') {
            $authService = new \DairyMitra\Services\AuthService();
            $sub = $authService->getActiveSubscriptionSummary($farmerId);
            if (empty($sub['is_premium'])) {
                Response::error('Upgrade to Premium to use automatic milk slip scanning.', 403, [
                    'subscription' => 'premium_required',
                ]);
                return;
            }
        } else {
            $body['entry_type'] = 'manual';
        }

        $validator = Validator::make($body, [
            'slip_date' => 'required|date',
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

        $slip = $this->slipService->createManualSlip($farmerId, $userId, $body);
        Response::success('Manual milk slip saved successfully.', ['slip' => $slip], 201);
    }

    public function update(Request $request): void
    {
        $farmerId = $request->farmerId();
        $id = (int) $request->param('id', 0);
        if ($farmerId === null || $id <= 0) {
            Response::error('Milk slip not found.', 404);
            return;
        }

        $body = $request->body();
        $validator = Validator::make($body, [
            'slip_date' => 'required|date',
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

        $updated = $this->slipService->updateSlip($id, $farmerId, $body);
        if (!$updated) {
            Response::error('Milk slip not found.', 404);
            return;
        }

        Response::success('Milk slip updated successfully.', ['slip' => $updated]);
    }

    public function destroy(Request $request): void
    {
        $farmerId = $request->farmerId();
        $id = (int) $request->param('id', 0);
        if ($farmerId === null || $id <= 0) {
            Response::error('Milk slip not found.', 404);
            return;
        }

        if (!$this->slipService->deleteSlip($id, $farmerId)) {
            Response::error('Milk slip not found.', 404);
            return;
        }

        Response::success('Milk slip deleted successfully.');
    }

    /**
     * POST /api/v1/slips/ocr (PREMIUM-ONLY via SubscriptionMiddleware + DemoReadOnlyMiddleware)
     */
    public function scanOcr(Request $request): void
    {
        $file = $request->file('slip_image');
        if ($file === null) {
            Response::validationError(['slip_image' => 'Please upload a milk slip image (JPG, PNG, or WEBP).']);
            return;
        }

        $upload = handle_secure_image_upload($file, 'slips');
        if (!$upload['success']) {
            Response::validationError(['slip_image' => $upload['error'] ?? 'Invalid slip image upload.']);
            return;
        }

        $result = $this->ocrService->extractFromImage((string) $upload['absolute_path']);
        if (!$result['success']) {
            delete_uploaded_file($upload['relative_path'] ?? null);
            $code = $result['code'] ?? 'ocr_failed';
            $errorDetails = ['code' => $code];
            if (isset($result['retry_after'])) {
                $errorDetails['retry_after'] = $result['retry_after'];
            }
            Response::error($result['message'], 503, $errorDetails);
            return;
        }

        Response::success('Slip text extracted for verification.', [
            'image_path' => $upload['relative_path'],
            'extracted' => $result['extracted'] ?? [],
            'raw_text' => $result['raw_text'] ?? '',
            'warnings' => $result['warnings'] ?? [],
            'is_complete' => $result['is_complete'] ?? false,
        ]);
    }
}
