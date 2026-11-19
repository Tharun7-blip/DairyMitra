<?php
declare(strict_types=1);

namespace DairyMitra\Services;

/**
 * PaymentOcrService: Independent OCR Extraction & UTR Comparison for Manual Subscription Payments
 *
 * Dedicated strictly to payment screenshots (UPI, Netbanking, IMPS, NEFT).
 * Never confuses with milk slip OCR. Never auto-approves or auto-activates subscriptions.
 *
 * Possible Comparison Statuses:
 * - 'matched'         : Screenshot UTR detected and strictly matches entered UTR (GREEN)
 * - 'mismatched'      : Screenshot UTR detected but differs from entered UTR (RED)
 * - 'not_detected'    : OCR ran on screenshot, but no valid UTR pattern was found (AMBER - Manual Check)
 * - 'ocr_unavailable' : OCR driver not configured on server or failed to execute (AMBER - Manual Check)
 */
class PaymentOcrService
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
     * Set a custom mock extractor for unit tests (pass null to reset).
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
            return trim((string) ($this->ocrConfig['api_key'] ?? '')) !== '';
        }
        if ($driver === 'tesseract_cli') {
            return trim((string) ($this->ocrConfig['tesseract_binary'] ?? '')) !== '';
        }
        return false;
    }

    /**
     * Analyze a payment screenshot and compare against the farmer-entered UTR.
     *
     * @param string $absoluteImagePath Absolute file path to the uploaded screenshot
     * @param string $enteredUtr Farmer-entered UTR / Reference number
     * @return array{
     *     comparison_status: string,
     *     detected_utr: ?string,
     *     entered_utr: string,
     *     raw_text: ?string
     * }
     */
    public function analyzePaymentScreenshot(string $absoluteImagePath, string $enteredUtr): array
    {
        $normalizedEntered = $this->normalizeUtr($enteredUtr);

        // Check if unit test mock extractor is registered
        if (self::$mockExtractor !== null) {
            $mockResult = (self::$mockExtractor)($absoluteImagePath, $enteredUtr);
            if (is_array($mockResult)) {
                return $mockResult;
            }
        }

        if (!is_file($absoluteImagePath)) {
            return [
                'comparison_status' => 'ocr_unavailable',
                'detected_utr' => null,
                'entered_utr' => $enteredUtr,
                'raw_text' => null,
            ];
        }

        if (!$this->isConfigured()) {
            return [
                'comparison_status' => 'ocr_unavailable',
                'detected_utr' => null,
                'entered_utr' => $enteredUtr,
                'raw_text' => null,
            ];
        }

        // Attempt OCR text extraction
        $rawText = $this->extractRawText($absoluteImagePath);
        if ($rawText === null || trim($rawText) === '') {
            return [
                'comparison_status' => 'ocr_unavailable',
                'detected_utr' => null,
                'entered_utr' => $enteredUtr,
                'raw_text' => null,
            ];
        }

        $detectedUtr = $this->detectUtrFromText($rawText, $normalizedEntered);

        if ($detectedUtr === null) {
            return [
                'comparison_status' => 'not_detected',
                'detected_utr' => null,
                'entered_utr' => $enteredUtr,
                'raw_text' => $rawText,
            ];
        }

        $normalizedDetected = $this->normalizeUtr($detectedUtr);
        $isMatch = hash_equals($normalizedDetected, $normalizedEntered);

        return [
            'comparison_status' => $isMatch ? 'matched' : 'mismatched',
            'detected_utr' => $detectedUtr,
            'entered_utr' => $enteredUtr,
            'raw_text' => $rawText,
        ];
    }

    /**
     * Extracts raw text from screenshot using configured driver (Tesseract CLI or OCR Space API).
     */
    private function extractRawText(string $imagePath): ?string
    {
        $driver = strtolower(trim((string) ($this->ocrConfig['driver'] ?? 'none')));

        if ($driver === 'tesseract_cli') {
            $binary = (string) ($this->ocrConfig['tesseract_binary'] ?? 'tesseract');
            $cmd = escapeshellcmd($binary) . ' ' . escapeshellarg($imagePath) . ' stdout --oem 1 -l eng 2>nul';
            $output = @shell_exec($cmd);
            return is_string($output) && trim($output) !== '' ? trim($output) : null;
        }

        if ($driver === 'ocr_space') {
            $apiKey = (string) ($this->ocrConfig['api_key'] ?? '');
            $apiUrl = (string) ($this->ocrConfig['api_url'] ?? 'https://api.ocr.space/parse/image');
            if ($apiKey === '' || !function_exists('curl_init')) {
                return null;
            }

            $ch = curl_init($apiUrl);
            $cfile = new \CURLFile($imagePath);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 25,
                CURLOPT_POSTFIELDS => [
                    'apikey' => $apiKey,
                    'file' => $cfile,
                    'OCREngine' => '2',
                    'detectOrientation' => 'true',
                ],
            ]);
            $response = curl_exec($ch);
            curl_close($ch);

            if ($response && is_string($response)) {
                $json = json_decode($response, true);
                if (isset($json['ParsedResults'][0]['ParsedText'])) {
                    return (string) $json['ParsedResults'][0]['ParsedText'];
                }
            }
        }

        return null;
    }

    /**
     * Parses payment screenshot OCR text and extracts the most probable UTR / Transaction ID.
     */
    public function detectUtrFromText(string $text, ?string $hintEnteredUtr = null): ?string
    {
        // First check: does the entered UTR appear directly in the OCR text?
        if ($hintEnteredUtr !== null && $hintEnteredUtr !== '') {
            $pattern = '/\b' . preg_quote($hintEnteredUtr, '/') . '\b/i';
            if (preg_match($pattern, $text, $m)) {
                return $m[0];
            }
        }

        // Standard Indian UPI / IMPS UTR labeled patterns
        $labeledPatterns = [
            '/(?:UPI\s*(?:Ref|Reference|Transaction)?\s*(?:No|ID|Num)?[:\s\-\.]+)([0-9A-Za-z]{8,24})/i',
            '/(?:UTR\s*(?:No|Number)?[:\s\-\.]+)([0-9A-Za-z]{8,24})/i',
            '/(?:Ref\s*(?:No|Number|ID)?[:\s\-\.]+)([0-9A-Za-z]{8,24})/i',
            '/(?:Txn\s*(?:ID|Ref|No)?[:\s\-\.]+)([0-9A-Za-z]{8,24})/i',
            '/(?:Transaction\s*(?:ID|Ref|Number)?[:\s\-\.]+)([0-9A-Za-z]{8,24})/i',
            '/(?:Google\s*Pay|PhonePe|Paytm|BHIM|IMPS|NEFT)[:\s\-\.]+([0-9A-Za-z]{8,24})/i',
        ];

        foreach ($labeledPatterns as $pat) {
            if (preg_match($pat, $text, $matches)) {
                $candidate = trim($matches[1]);
                if (strlen($candidate) >= 8) {
                    return $candidate;
                }
            }
        }

        // Fallback: Standalone 12-digit Indian UPI / IMPS UTR number (e.g., 431209876543)
        if (preg_match('/\b([0-9]{12})\b/', $text, $digitsMatch)) {
            return trim($digitsMatch[1]);
        }

        return null;
    }

    /**
     * Normalize UTR string: lowercase, remove non-alphanumeric.
     */
    public function normalizeUtr(string $utr): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9]/', '', trim($utr)) ?? '');
    }
}
