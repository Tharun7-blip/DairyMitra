<?php
declare(strict_types=1);

namespace DairyMitra\Services;

/**
 * Modular PHP OCR Service for Premium Milk Slip Scanning.
 *
 * Supported Drivers:
 * - 'ocr_space'    : Cloud-based OCR API via OCR.space (Free tier available: 25k req/mo)
 * - 'tesseract_cli': Local Tesseract OCR binary CLI (if installed on server)
 * - 'none'         : Explicitly unconfigured (returns clean configuration error)
 *
 * Test Support:
 * - OcrService::setMockExtractor(callable) allows deterministic unit tests without network calls.
 *
 * Never pretends OCR extraction succeeded when OCR driver is not configured or extraction fails.
 */
class OcrService
{
    private array $ocrConfig;

    /** @var callable|null Test mock extractor for deterministic automated test verification */
    private static $mockExtractor = null;

    public function __construct(?array $ocrConfig = null)
    {
        if ($ocrConfig === null) {
            $appConfig = require dirname(__DIR__) . '/config/app.php';
            $ocrConfig = $appConfig['ocr'] ?? [];
        }
        $this->ocrConfig = $ocrConfig;
    }

    /**
     * Set a custom mock extractor for unit tests (pass null to reset to real provider).
     */
    public static function setMockExtractor(?callable $extractor): void
    {
        self::$mockExtractor = $extractor;
    }

    /**
     * Checks whether an OCR driver is actively configured in the environment.
     */
    public function isConfigured(): bool
    {
        if (self::$mockExtractor !== null) {
            return true;
        }

        $driver = strtolower(trim((string) ($this->ocrConfig['driver'] ?? 'none')));
        if ($driver === 'ocr_space') {
            $key = trim((string) ($this->ocrConfig['api_key'] ?? ''));
            return $key !== '' && $key !== 'your_ocr_space_api_key_here';
        }
        if ($driver === 'tesseract_cli') {
            $binary = trim((string) ($this->ocrConfig['tesseract_binary'] ?? ''));
            return $binary !== '';
        }
        return false;
    }

    /**
     * Extracts text and dairy slip fields from an uploaded image path.
     *
     * @param string $absoluteImagePath Absolute file path to the uploaded slip image
     * @return array{
     *     success: bool,
     *     code?: string,
     *     message: string,
     *     raw_text?: string,
     *     extracted?: array,
     *     warnings?: array<string>,
     *     is_complete?: bool
     * }
     */
    public function extractFromImage(string $absoluteImagePath): array
    {
        // 1. Validate file exists on disk
        if (!is_file($absoluteImagePath)) {
            return [
                'success' => false,
                'code' => 'file_missing',
                'message' => 'Uploaded slip image not found on server disk.',
            ];
        }

        // 2. Validate file size and readability
        $fileSize = @filesize($absoluteImagePath);
        if ($fileSize === false || $fileSize <= 0) {
            return [
                'success' => false,
                'code' => 'invalid_image',
                'message' => 'Uploaded image is empty or corrupted.',
            ];
        }

        if ($fileSize > 5242880) { // 5 MB limit
            return [
                'success' => false,
                'code' => 'image_too_large',
                'message' => 'Uploaded milk slip image exceeds the maximum allowed size of 5 MB.',
            ];
        }

        // 3. Validate image MIME type (must be JPG, PNG, or WEBP)
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = (string) $finfo->file($absoluteImagePath);
            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
            if (!in_array($mimeType, $allowedMimes, true)) {
                return [
                    'success' => false,
                    'code' => 'unsupported_image_format',
                    'message' => "Unsupported image format ({$mimeType}). Please upload a clear JPG, PNG, or WEBP milk slip image.",
                ];
            }
        }

        // 4. Validate image binary integrity
        $imgInfo = @getimagesize($absoluteImagePath);
        if ($imgInfo === false) {
            return [
                'success' => false,
                'code' => 'invalid_image',
                'message' => 'Uploaded file is not a valid or readable image.',
            ];
        }

        // 5. Check for unit test mock extractor
        if (self::$mockExtractor !== null) {
            $mockResult = (self::$mockExtractor)($absoluteImagePath);
            if (is_array($mockResult)) {
                return $mockResult;
            }
        }

        // 6. Verify OCR driver configuration
        if (!$this->isConfigured()) {
            $driver = strtolower(trim((string) ($this->ocrConfig['driver'] ?? 'none')));
            $hasDriver = ($driver === 'ocr_space' || $driver === 'tesseract_cli');
            return [
                'success' => false,
                'code' => $hasDriver ? 'missing_api_key' : 'ocr_not_configured',
                'message' => $hasDriver 
                    ? 'OCR API key is not configured. Configure OCR_API_KEY in backend/.env (free at https://ocr.space/ocrapi/freekey) or enter slip details manually.'
                    : 'OCR provider is not configured. Configure OCR_API_KEY in backend/.env (free at https://ocr.space/ocrapi/freekey) or enter slip details manually.',
            ];
        }

        // 7. Invoke configured OCR driver
        $driver = strtolower(trim((string) ($this->ocrConfig['driver'] ?? 'none')));
        $extractionResult = match ($driver) {
            'ocr_space' => $this->extractViaOcrSpace($absoluteImagePath),
            'tesseract_cli' => $this->extractViaTesseractCli($absoluteImagePath),
            default => [
                'success' => false,
                'code' => 'ocr_not_configured',
                'message' => 'Unsupported or unconfigured OCR driver.',
            ],
        };

        if (!$extractionResult['success']) {
            return $extractionResult;
        }

        $rawText = (string) ($extractionResult['raw_text'] ?? '');
        if (trim($rawText) === '') {
            return [
                'success' => false,
                'code' => 'no_text_found',
                'message' => 'No readable text could be detected in the uploaded milk slip image. Please upload a clearer, well-lit photo or enter details manually.',
            ];
        }

        // 8. Parse extracted slip text into structured fields
        $parsed = MilkSlipParser::parse($rawText);

        return [
            'success' => true,
            'message' => 'Milk slip text extracted successfully for farmer review.',
            'raw_text' => $rawText,
            'extracted' => $parsed,
            'warnings' => $parsed['warnings'],
            'is_complete' => $parsed['is_complete'],
        ];
    }

    /**
     * Extracts text via OCR.space Cloud API with multi-key failover and precise error classification.
     */
    private function extractViaOcrSpace(string $imagePath): array
    {
        $rawKeys = (string) ($this->ocrConfig['api_key'] ?? '');
        $backupKey = (string) ($this->ocrConfig['backup_api_key'] ?? (function_exists('dm_env') ? dm_env('OCR_BACKUP_API_KEY', '') : ''));
        $combined = trim($rawKeys . ',' . $backupKey, ',');
        $keys = array_values(array_unique(array_filter(array_map('trim', explode(',', $combined)))));

        if (empty($keys) || (count($keys) === 1 && $keys[0] === 'your_ocr_space_api_key_here')) {
            return [
                'success' => false,
                'code' => 'missing_api_key',
                'message' => 'OCR_API_KEY is not configured in backend/.env. Please configure your personal OCR API key from https://ocr.space/ocrapi/freekey or enter slip details manually.',
            ];
        }

        if (!function_exists('curl_init')) {
            return [
                'success' => false,
                'code' => 'ocr_provider_unavailable',
                'message' => 'PHP cURL extension is required for OCR.space API.',
            ];
        }

        $apiUrl = (string) ($this->ocrConfig['api_url'] ?? 'https://api.ocr.space/parse/image');
        $lastFailure = null;

        foreach ($keys as $idx => $apiKey) {
            if ($apiKey === '' || $apiKey === 'your_ocr_space_api_key_here') {
                continue;
            }

            $attempt = $this->callOcrSpaceApi($apiUrl, $apiKey, $imagePath);
            if ($attempt['success']) {
                return $attempt;
            }

            $lastFailure = $attempt;
            $code = $attempt['code'] ?? '';

            // If quota exhausted or demo key rate-limited and another key exists, automatically try next key
            $isRecoverable = in_array($code, ['monthly_quota_exhausted', 'daily_quota_exhausted', 'shared_demo_key_limit', 'rate_limit_exceeded'], true);
            if ($isRecoverable && $idx + 1 < count($keys)) {
                continue;
            }
        }

        return $lastFailure ?? [
            'success' => false,
            'code' => 'ocr_provider_unavailable',
            'message' => 'OCR extraction failed across configured keys.',
        ];
    }

    /**
     * Executes a single OCR.space API request for a given key.
     */
    private function callOcrSpaceApi(string $apiUrl, string $apiKey, string $imagePath): array
    {
        $ch = curl_init($apiUrl);
        $cfile = new \CURLFile($imagePath);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_POSTFIELDS => [
                'apikey' => $apiKey,
                'file' => $cfile,
                'OCREngine' => '2',
                'detectOrientation' => 'true',
                'isTable' => 'true',
                'scale' => 'true',
            ],
        ]);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $response === '') {
            return [
                'success' => false,
                'code' => 'provider_connection_failure',
                'message' => 'Could not connect to OCR service provider (' . ($curlError ?: 'Connection timed out') . '). Please check network connection or enter slip manually.',
            ];
        }

        $json = json_decode((string) $response, true);
        if (!is_array($json)) {
            return [
                'success' => false,
                'code' => 'ocr_provider_unavailable',
                'message' => 'Unexpected non-JSON response from OCR service provider (HTTP ' . $httpCode . ').',
            ];
        }

        // Check for provider error messages
        $rawError = '';
        if (!empty($json['error'])) {
            $rawError = is_array($json['error']) ? implode('; ', $json['error']) : (string) $json['error'];
        } elseif (!empty($json['ErrorMessage'])) {
            $rawError = is_array($json['ErrorMessage']) ? implode('; ', $json['ErrorMessage']) : (string) $json['ErrorMessage'];
        }

        $retryAfter = isset($json['retryAfter']) ? (int) $json['retryAfter'] : null;
        $isErrored = !empty($json['IsErroredOnProcessing']) || (($json['OCRExitCode'] ?? 1) === 99);

        if ($httpCode === 429 || $rawError !== '' || $isErrored) {
            $parsedErr = $this->parseOcrSpaceError($rawError, $httpCode, $retryAfter);
            return [
                'success' => false,
                'code' => $parsedErr['code'],
                'message' => $parsedErr['message'],
                'retry_after' => $parsedErr['retry_after'] ?? null,
            ];
        }

        $exitCode = (int) ($json['OCRExitCode'] ?? 1);
        if ($exitCode === 3) {
            return [
                'success' => false,
                'code' => 'no_text_found',
                'message' => 'No readable text was detected in the uploaded milk slip image. Please upload a clearer photo or enter details manually.',
            ];
        }

        $parsedText = '';
        if (isset($json['ParsedResults']) && is_array($json['ParsedResults'])) {
            foreach ($json['ParsedResults'] as $res) {
                if (!empty($res['ParsedText'])) {
                    $parsedText .= $res['ParsedText'] . "\n";
                }
            }
        }

        $parsedText = trim($parsedText);
        if ($parsedText === '') {
            return [
                'success' => false,
                'code' => 'no_text_found',
                'message' => 'No readable text was detected in the uploaded milk slip image.',
            ];
        }

        return [
            'success' => true,
            'raw_text' => $parsedText,
        ];
    }

    /**
     * Categorizes OCR.space API error responses into specific, actionable error codes and messages.
     */
    public function parseOcrSpaceError(string $rawError, int $httpCode, ?int $retryAfter = null): array
    {
        $errLower = strtolower($rawError);

        // 1. Shared Demo Key Limit (E584 / helloworld)
        if (str_contains($errLower, 'e584') || str_contains($errLower, 'helloworld') || (str_contains($errLower, 'demo key') && str_contains($errLower, 'share'))) {
            return [
                'code' => 'shared_demo_key_limit',
                'retry_after' => $retryAfter,
                'message' => 'The shared demo key (helloworld) request limit has been reached by global users. Please configure a personal OCR_API_KEY in backend/.env (free at https://ocr.space/ocrapi/freekey) or enter slip details manually.',
            ];
        }

        // 2. Monthly Quota Exhausted (E557 / monthly limit)
        if (str_contains($errLower, 'e557') || (str_contains($errLower, 'monthly') && (str_contains($errLower, 'limit') || str_contains($errLower, 'quota') || str_contains($errLower, 'reached') || str_contains($errLower, 'exceeded')))) {
            return [
                'code' => 'monthly_quota_exhausted',
                'message' => 'OCR service monthly conversion quota (25,000 requests) has been reached for this API key. Please configure a new personal OCR_API_KEY in backend/.env (free at https://ocr.space/ocrapi/freekey) or enter slip details manually.',
            ];
        }

        // 3. Daily Quota Exhausted
        if (str_contains($errLower, 'daily') && (str_contains($errLower, 'limit') || str_contains($errLower, 'quota') || str_contains($errLower, 'reached') || str_contains($errLower, 'exceeded'))) {
            return [
                'code' => 'daily_quota_exhausted',
                'message' => 'OCR service daily request limit reached. Please wait until tomorrow, configure another OCR_API_KEY in backend/.env, or enter slip details manually.',
            ];
        }

        // 4. Invalid or Unauthorized API Key (HTTP 401/403 or explicit error)
        if ($httpCode === 401 || $httpCode === 403 || str_contains($errLower, 'invalid apikey') || str_contains($errLower, 'api key is not valid') || str_contains($errLower, 'unauthorized') || str_contains($errLower, 'not valid') || str_contains($errLower, 'e505') || (str_contains($errLower, 'apikey') && str_contains($errLower, 'error'))) {
            return [
                'code' => 'invalid_api_key',
                'message' => 'The configured OCR_API_KEY in backend/.env is invalid or unauthorized. Please verify your OCR_API_KEY or register a free key at https://ocr.space/ocrapi/freekey.',
            ];
        }

        // 5. Provider Billing Issue
        if (str_contains($errLower, 'billing') || str_contains($errLower, 'payment required') || str_contains($errLower, 'payment failed') || str_contains($errLower, 'subscription expired')) {
            return [
                'code' => 'billing_issue',
                'message' => 'OCR provider billing issue or subscription expired. Please check your OCR provider account status or enter slip details manually.',
            ];
        }

        // 6. Temporary Rate Limiting (HTTP 429 without monthly/daily quota exhaustion, or has retryAfter)
        if ($httpCode === 429 || str_contains($errLower, 'rate limit') || str_contains($errLower, 'too many requests')) {
            $retryMsg = $retryAfter ? " Please wait {$retryAfter} seconds before trying again." : " Please wait a moment before trying again.";
            return [
                'code' => 'rate_limit_exceeded',
                'retry_after' => $retryAfter,
                'message' => 'OCR service request rate limit reached.' . $retryMsg . ' Or enter slip details manually.',
            ];
        }

        // 7. Unsupported Format or Corrupted Image reported by provider
        if (str_contains($errLower, 'format') || str_contains($errLower, 'unsupported')) {
            return [
                'code' => 'unsupported_image_format',
                'message' => 'The uploaded milk slip format is unsupported by the OCR provider. Please upload a JPG, PNG, or WEBP image.',
            ];
        }
        if (str_contains($errLower, 'corrupt') || str_contains($errLower, 'cannot read') || str_contains($errLower, 'invalid file')) {
            return [
                'code' => 'invalid_image',
                'message' => 'The uploaded image could not be parsed by the OCR engine. Please upload a clearer photo or enter details manually.',
            ];
        }

        // Default Provider Error
        return [
            'code' => 'ocr_provider_unavailable',
            'message' => 'OCR processing error: ' . ($rawError ?: 'Unable to parse image text.'),
        ];
    }

    /**
     * Extracts text via local Tesseract CLI.
     */
    private function extractViaTesseractCli(string $imagePath): array
    {
        $binary = (string) ($this->ocrConfig['tesseract_binary'] ?? 'tesseract');

        // Check if binary can be located or executed
        $testCmd = escapeshellcmd($binary) . ' --version 2>&1';
        $testOut = @shell_exec($testCmd);
        if (!is_string($testOut) || stripos($testOut, 'tesseract') === false) {
            return [
                'success' => false,
                'code' => 'ocr_provider_unavailable',
                'message' => 'Local Tesseract CLI binary is not executable or not found on server PATH. Please install Tesseract or configure OCR_DRIVER=ocr_space.',
            ];
        }

        $cmd = escapeshellcmd($binary) . ' ' . escapeshellarg($imagePath) . ' stdout --oem 1 -l eng 2>nul';
        $output = @shell_exec($cmd);

        if (!is_string($output) || trim($output) === '') {
            return [
                'success' => false,
                'code' => 'no_text_found',
                'message' => 'No readable text could be detected by Tesseract CLI.',
            ];
        }

        return [
            'success' => true,
            'raw_text' => trim($output),
        ];
    }
}
