<?php
declare(strict_types=1);

use DairyMitra\Core\Response;

/**
 * Global Response & Logging Helper Functions
 */

if (!function_exists('api_success')) {
    function api_success(string $message, mixed $data = [], int $statusCode = 200, ?array $meta = null): void
    {
        Response::success($message, $data, $statusCode, $meta);
    }
}

if (!function_exists('api_error')) {
    function api_error(string $message, int $statusCode = 400, array $errors = []): void
    {
        Response::error($message, $statusCode, $errors);
    }
}

if (!function_exists('api_validation_error')) {
    function api_validation_error(array $errors, string $message = 'Validation failed'): void
    {
        Response::validationError($errors, $message);
    }
}

if (!function_exists('dm_redact_context')) {
    function dm_redact_context(array $context): array
    {
        $sensitiveKeys = [
            'password', 'password_hash', 'new_password', 'confirm_password', 'smtp_password',
            'token', 'reset_token', 'token_hash', 'authorization', 'secret', 'app_secret',
            'api_key', 'provider_signature', 'otp', 'otp_hash',
        ];
        $redacted = [];
        foreach ($context as $k => $v) {
            if (in_array(strtolower((string) $k), $sensitiveKeys, true)) {
                $redacted[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $redacted[$k] = dm_redact_context($v);
            } else {
                $redacted[$k] = $v;
            }
        }
        return $redacted;
    }
}

if (!function_exists('app_log')) {
    function app_log(string $level, string $message, array $context = []): void
    {
        $logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        $date = date('Y-m-d');
        $timestamp = date('Y-m-d H:i:s');
        $logFile = $logDir . DIRECTORY_SEPARATOR . "app-{$date}.log";

        $safeContext = dm_redact_context($context);

        $contextJson = empty($safeContext) ? '' : ' ' . json_encode($safeContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $line = sprintf("[%s] [%s] %s%s%s", $timestamp, strtoupper($level), $message, $contextJson, PHP_EOL);
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }
}
