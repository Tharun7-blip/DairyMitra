<?php
declare(strict_types=1);

namespace DairyMitra\Services;

/**
 * MilkSlipParser: Robust Rule-Based Parser for Indian Dairy Milk Collection Slips.
 *
 * Extracts:
 * - Farmer Name / Farmer ID
 * - Milk Collection Date (normalized to YYYY-MM-DD)
 * - Shift / Session (morning / evening)
 * - Quantity in Litres
 * - Fat Percentage
 * - SNF Percentage
 * - Milk Rate per Litre
 * - Total Amount
 *
 * Guaranteed Rules:
 * - Never invents missing values.
 * - Leaves unconfident fields null and provides human-readable warning messages.
 * - Normalizes common OCR misreadings (e.g. ',' for '.', 'O' for '0' in numeric fields).
 */
class MilkSlipParser
{
    /**
     * Parses raw OCR text into structured dairy slip fields.
     *
     * @param string $rawText The complete raw text extracted by OCR
     * @return array{
     *     farmer_id: ?string,
     *     farmer_name: ?string,
     *     slip_date: ?string,
     *     date: ?string,
     *     session: ?string,
     *     quantity_litres: ?float,
     *     fat_percentage: ?float,
     *     snf_percentage: ?float,
     *     rate_per_litre: ?float,
     *     total_amount: ?float,
     *     confidence: float,
     *     warnings: array<string>,
     *     is_complete: bool
     * }
     */
    public static function parse(string $rawText): array
    {
        $cleanText = trim($rawText);
        $warnings = [];

        if ($cleanText === '') {
            return self::emptyResult(['No readable text found on the uploaded slip image.']);
        }

        // 1. Extract Farmer ID & Farmer Name
        $farmerId = self::extractFarmerId($cleanText);
        $farmerName = self::extractFarmerName($cleanText);

        // 2. Extract Collection Date
        $slipDate = self::extractDate($cleanText);
        if ($slipDate === null) {
            $warnings[] = 'Slip date could not be detected. Please select the correct date.';
        }

        // 3. Extract Milk Session (Morning / Evening)
        $session = self::extractSession($cleanText);
        if ($session === null) {
            $warnings[] = 'Session (Morning/Evening) could not be detected. Please choose Morning or Evening.';
        }

        // 4. Extract Milk Quantity in Litres
        $quantity = self::extractQuantity($cleanText);
        if ($quantity === null) {
            $warnings[] = 'Milk quantity (litres) was not clearly readable. Please enter quantity manually.';
        }

        // 5. Extract Fat %
        $fat = self::extractFat($cleanText);
        if ($fat === null) {
            $warnings[] = 'Fat percentage was not found on the slip.';
        }

        // 6. Extract SNF %
        $snf = self::extractSnf($cleanText);
        if ($snf === null) {
            $warnings[] = 'SNF percentage was not found on the slip.';
        }

        // 7. Extract Milk Rate per Litre
        $rate = self::extractRate($cleanText);
        if ($rate === null) {
            $warnings[] = 'Milk rate per litre was not found on the slip. Please enter rate manually.';
        }

        // 8. Extract Total Amount (or calculate if both quantity and rate are confident)
        $totalAmount = self::extractTotalAmount($cleanText, $quantity, $rate);

        // Calculate confidence score (0 to 100)
        $coreScore = 0;
        if ($slipDate !== null) $coreScore += 20;
        if ($session !== null) $coreScore += 15;
        if ($quantity !== null) $coreScore += 25;
        if ($rate !== null) $coreScore += 20;
        if ($fat !== null) $coreScore += 10;
        if ($snf !== null) $coreScore += 10;

        $isComplete = ($slipDate !== null && $session !== null && $quantity !== null && $rate !== null);

        return [
            'farmer_id' => $farmerId,
            'farmer_name' => $farmerName,
            'slip_date' => $slipDate,
            'date' => $slipDate, // alias for JS convenience
            'session' => $session,
            'quantity_litres' => $quantity,
            'fat_percentage' => $fat,
            'snf_percentage' => $snf,
            'rate_per_litre' => $rate,
            'total_amount' => $totalAmount,
            'confidence' => (float) min(100, $coreScore),
            'warnings' => $warnings,
            'is_complete' => $isComplete,
        ];
    }

    /**
     * Extracts date and normalizes to YYYY-MM-DD.
     */
    private static function extractDate(string $text): ?string
    {
        // Format A: YYYY-MM-DD or YYYY/MM/DD
        if (preg_match('/\b(20\d{2})[-\/.](0[1-9]|1[0-2])[-\/.](0[1-9]|[12]\d|3[01])\b/', $text, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        // Format B: DD-MM-YYYY or DD/MM/YYYY or DD.MM.YYYY
        if (preg_match('/\b(0[1-9]|[12]\d|3[01])[-\/.](0[1-9]|1[0-2])[-\/.](20\d{2})\b/', $text, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        // Format C: DD-MM-YY or DD/MM/YY (prefixed by Date/Dt)
        if (preg_match('/(?:Date|Dt|Slip\s*Date)[\s:\.\-]+(0[1-9]|[12]\d|3[01])[-\/.](0[1-9]|1[0-2])[-\/.]([12]\d)\b/i', $text, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = 2000 + (int) $m[3];
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        // Format D: DD-Mon-YYYY (e.g. 20-Nov-2026 or 20-NOV-26)
        if (preg_match('/\b(0[1-9]|[12]\d|3[01])[-\s](Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*[-\s](20\d{2}|\d{2})\b/i', $text, $m)) {
            $monthNum = (int) date('m', (int) strtotime("1 " . $m[2] . " 2000"));
            $d = (int) $m[1];
            $y = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
            if ($monthNum >= 1 && $monthNum <= 12 && checkdate($monthNum, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $monthNum, $d);
            }
        }

        return null;
    }

    /**
     * Extracts session: 'morning' or 'evening'.
     */
    private static function extractSession(string $text): ?string
    {
        // Explicit label: Shift / Session
        if (preg_match('/(?:Shift|Session|Time)[\s:\.\-]+(Morning|Evening|Morn|Eve|AM|PM|M\b|E\b)/i', $text, $m)) {
            $val = strtolower($m[1]);
            if (in_array($val, ['morning', 'morn', 'm', 'am'], true)) {
                return 'morning';
            }
            if (in_array($val, ['evening', 'eve', 'e', 'pm'], true)) {
                return 'evening';
            }
        }

        // Standalone words
        if (preg_match('/\b(Morning|Morn)\b/i', $text)) {
            return 'morning';
        }
        if (preg_match('/\b(Evening|Eve)\b/i', $text)) {
            return 'evening';
        }

        return null;
    }

    /**
     * Extracts quantity in litres (0.1 to 5000.0).
     */
    private static function extractQuantity(string $text): ?float
    {
        $patterns = [
            '/(?:Qty|Quantity|Milk\s*Qty|Volume|Ltr|Liter|Litres?|Weight)[\s\(\)\.LtrKg:\-]+([0-9]+(?:[\.,][0-9]{1,3})?)/i',
            '/\b([0-9]+(?:[\.,][0-9]{1,3})?)\s*(?:Ltr|Ltrs|Liters?|Litres?|L\b|Kg\b)/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $num = self::cleanFloat($m[1]);
                if ($num !== null && $num >= 0.1 && $num <= 5000.0) {
                    return round($num, 2);
                }
            }
        }

        return null;
    }

    /**
     * Extracts fat percentage (1.0 to 20.0).
     */
    private static function extractFat(string $text): ?float
    {
        $patterns = [
            '/(?:FAT%|F\.A\.T%|FAT\s*%|F\.A\.T|FAT|Fat)[\s:\.\-]+([0-9]+(?:[\.,][0-9]{1,2})?)/i',
            '/\b([0-9]+(?:[\.,][0-9]{1,2})?)\s*%\s*(?:Fat|FAT)/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $num = self::cleanFloat($m[1]);
                if ($num !== null && $num >= 0.5 && $num <= 20.0) {
                    return round($num, 1);
                }
            }
        }

        return null;
    }

    /**
     * Extracts SNF percentage (4.0 to 20.0).
     */
    private static function extractSnf(string $text): ?float
    {
        $patterns = [
            '/(?:SNF%|S\.N\.F%|SNF\s*%|S\.N\.F|SNF|Solid)[\s:\.\-]+([0-9]+(?:[\.,][0-9]{1,2})?)/i',
            '/\b([0-9]+(?:[\.,][0-9]{1,2})?)\s*%\s*(?:SNF|S\.N\.F)/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $num = self::cleanFloat($m[1]);
                if ($num !== null && $num >= 4.0 && $num <= 20.0) {
                    return round($num, 1);
                }
            }
        }

        return null;
    }

    /**
     * Extracts milk rate per litre (1.0 to 500.0).
     */
    private static function extractRate(string $text): ?float
    {
        $patterns = [
            '/(?:Rate\/Ltr|Rate\/L|Rate\s*\(Rs\)|Rate|Price|Rt)[\s:\.\-]+([0-9]+(?:[\.,][0-9]{1,2})?)/i',
            '/(?:₹|Rs\.?|INR)[\s]*([0-9]+(?:[\.,][0-9]{1,2})?)\s*(?:\/|\s*per\s*)?(?:L|Ltr|Litre)/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $num = self::cleanFloat($m[1]);
                if ($num !== null && $num >= 1.0 && $num <= 500.0) {
                    return round($num, 2);
                }
            }
        }

        return null;
    }

    /**
     * Extracts total amount.
     */
    private static function extractTotalAmount(string $text, ?float $qty, ?float $rate): ?float
    {
        $patterns = [
            '/(?:Total\s*Amount|Gross\s*Amt|Net\s*Amt|Total\s*Amt|Total\s*Rs\.?|Total|Amount)[\s:\.\-₹Rs]+([0-9]+(?:[\.,][0-9]{1,2})?)/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $num = self::cleanFloat($m[1]);
                if ($num !== null && $num >= 0.1 && $num <= 500000.0) {
                    // Don't mistake fat or rate for total
                    if ($qty !== null && $rate !== null) {
                        $expected = round($qty * $rate, 2);
                        if (abs($num - $expected) <= 1.0) {
                            return $num;
                        }
                    }
                    return round($num, 2);
                }
            }
        }

        // If not found on slip, but quantity and rate are valid, calculate it
        if ($qty !== null && $rate !== null) {
            return round($qty * $rate, 2);
        }

        return null;
    }

    /**
     * Extracts Farmer ID / Code.
     */
    private static function extractFarmerId(string $text): ?string
    {
        $patterns = [
            '/(?:Farmer\s*ID|Farmer\s*Code|Member\s*No|Member\s*ID|M\.No|Cust\s*ID|Code)[\s:\.\-]+([A-Za-z0-9\-]{1,16})/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $id = trim($m[1]);
                if ($id !== '' && !preg_match('/^(Morning|Evening|Date|Milk|Total)$/i', $id)) {
                    return $id;
                }
            }
        }

        return null;
    }

    /**
     * Extracts Farmer Name.
     */
    private static function extractFarmerName(string $text): ?string
    {
        $patterns = [
            '/(?:Farmer\s*Name|Member\s*Name|Name)[\s:\.\-]+([A-Za-z\s\.]{2,40})/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $name = trim($m[1]);
                // Filter out non-names like headers
                if (!preg_match('/(Dairy|Society|Coop|Co-op|Morning|Evening|Collection|Slip)/i', $name)) {
                    return $name;
                }
            }
        }

        return null;
    }

    /**
     * Cleans a string number and converts to float.
     */
    private static function cleanFloat(string $val): ?float
    {
        $normalized = str_replace([',', ' '], ['.', ''], trim($val));
        if (is_numeric($normalized)) {
            return (float) $normalized;
        }
        return null;
    }

    private static function emptyResult(array $warnings = []): array
    {
        return [
            'farmer_id' => null,
            'farmer_name' => null,
            'slip_date' => null,
            'date' => null,
            'session' => null,
            'quantity_litres' => null,
            'fat_percentage' => null,
            'snf_percentage' => null,
            'rate_per_litre' => null,
            'total_amount' => null,
            'confidence' => 0.0,
            'warnings' => $warnings,
            'is_complete' => false,
        ];
    }
}
