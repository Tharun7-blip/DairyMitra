<?php
declare(strict_types=1);

namespace DairyMitra\Core;

/**
 * Consistent JSON & CSV HTTP Response Emitter
 */
class Response
{
    /**
     * When true (CLI tests), captures response instead of calling exit().
     */
    private static bool $captureMode = false;
    private static ?array $lastResponse = null;

    public static function enableCaptureMode(bool $enabled = true): void
    {
        self::$captureMode = $enabled;
        self::$lastResponse = null;
    }

    public static function getLastResponse(): ?array
    {
        return self::$lastResponse;
    }

    public static function json(array $payload, int $statusCode = 200): void
    {
        if (self::$captureMode) {
            self::$lastResponse = [
                'status' => $statusCode,
                'body' => $payload,
            ];
            return;
        }

        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function success(string $message, mixed $data = [], int $statusCode = 200, ?array $meta = null): void
    {
        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];
        if ($meta !== null) {
            $payload['meta'] = $meta;
        }
        self::json($payload, $statusCode);
    }

    public static function error(string $message, int $statusCode = 400, array $errors = []): void
    {
        $payload = [
            'success' => false,
            'message' => $message,
            'errors' => (object) $errors,
        ];
        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }
        self::json($payload, $statusCode);
    }

    public static function validationError(array $errors, string $message = 'Validation failed'): void
    {
        self::error($message, 422, $errors);
    }

    public static function csv(string $filename, array $headers, array $rows): void
    {
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?? 'report.csv';

        if (self::$captureMode) {
            self::$lastResponse = [
                'status' => 200,
                'filename' => $safeFilename,
                'headers' => $headers,
                'rows' => $rows,
            ];
            return;
        }

        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: text/csv; charset=utf-8');
            header("Content-Disposition: attachment; filename=\"{$safeFilename}\"");
        }

        $out = fopen('php://output', 'w');
        if ($out !== false) {
            // UTF-8 BOM for proper ₹ rendering in Microsoft Excel
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }
        exit;
    }
}
