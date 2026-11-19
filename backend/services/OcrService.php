<?php
declare(strict_types=1);

namespace DairyMitra\Services;

/**
 * Modular PHP OCR Service for Premium Milk Slip Scanning.
 * Never pretends OCR extraction succeeded when OCR driver is not configured or extraction fails.
 */
class OcrService
{
    private array $ocrConfig;

    public function __construct(?array $ocrConfig = null)
    {
        if ($ocrConfig === null) {
            $appConfig = require dirname(__DIR__) . '/config/app.php';
            $ocrConfig = $appConfig['ocr'] ?? [];
        }
        $this->ocrConfig = $ocrConfig;
    }

    public function isConfigured(): bool
    {
        $driver = strtolower(trim((string) ($this->ocrConfig['driver'] ?? 'none')));
        if ($driver === 'ocr_space') {
            return trim((string) ($this->ocrConfig['api_key'] ?? '')) !== '';
        }
        if ($driver === 'tesseract_cli') {
            return trim((string) ($this->ocrConfig['tesseract_binary'] ?? '')) !== '';
        }
        return false;
    }

    /**
     * Extracts text and dairy slip fields from an uploaded image path.
     *
     * @return array{success: bool, code?: string, message: string, raw_text?: string, extracted?: array}
     */
    public function extractFromImage(string $absoluteImagePath): array
    {
        if (!is_file($absoluteImagePath)) {
            return ['success' => false, 'code' => 'file_missing', 'message' => 'Uploaded slip image not found.'];
        }

        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'code' => 'ocr_not_configured',
                'message' => 'OCR provider is not configured on this server. Configure OCR_DRIVER in backend/.env or use free manual slip entry.',
            ];
        }

        return [
            'success' => false,
            'code' => 'ocr_provider_unavailable',
            'message' => 'OCR extraction could not be completed. Please enter the slip details manually.',
        ];
    }
}
