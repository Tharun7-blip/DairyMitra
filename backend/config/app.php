<?php
declare(strict_types=1);

/**
 * DairyMitra Application Configuration & Lightweight .env Loader
 */

if (!function_exists('dm_load_env')) {
    function dm_load_env(string $envPath): void
    {
        static $loaded = false;
        if ($loaded || !is_file($envPath) || !is_readable($envPath)) {
            return;
        }
        $loaded = true;

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $value = trim(substr($trimmed, $pos + 1));

            if ($key === '') {
                continue;
            }

            // Strip matching surrounding quotes
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            if (getenv($key) === false) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
            }
        }
    }
}

if (!function_exists('dm_env')) {
    function dm_env(string $key, mixed $default = null): mixed
    {
        $val = $_ENV[$key] ?? getenv($key);
        if ($val === false || $val === null || $val === '') {
            return $default;
        }
        return $val;
    }
}

$backendRoot = dirname(__DIR__);
dm_load_env($backendRoot . DIRECTORY_SEPARATOR . '.env');

$timezone = (string) dm_env('APP_TIMEZONE', 'Asia/Kolkata');
date_default_timezone_set($timezone);

$appEnv = strtolower((string) dm_env('APP_ENV', 'development'));
$defaultDebug = $appEnv === 'production' ? 'false' : 'true';

return [
    'name' => (string) dm_env('APP_NAME', 'DairyMitra'),
    'version' => '1.0.0',
    'env' => $appEnv,
    'debug' => $appEnv === 'production' ? false : filter_var(dm_env('APP_DEBUG', $defaultDebug), FILTER_VALIDATE_BOOLEAN),
    'timezone' => $timezone,
    'url' => rtrim((string) dm_env('APP_URL', 'http://localhost/DairyMitra/backend/public'), '/'),
    'paths' => [
        'root' => $backendRoot,
        'public' => $backendRoot . DIRECTORY_SEPARATOR . 'public',
        'uploads' => $backendRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads',
        'logs' => $backendRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs',
    ],
    'security' => [
        'app_secret' => (string) dm_env('APP_SECRET', 'dev_only_replace_in_env'),
        'token_ttl_hours' => max(1, (int) dm_env('TOKEN_TTL_HOURS', 168)),
        'rate_limit_max_attempts' => max(1, (int) dm_env('AUTH_RATE_LIMIT_MAX_ATTEMPTS', 5)),
        'rate_limit_window_seconds' => max(60, (int) dm_env('AUTH_RATE_LIMIT_WINDOW_SECONDS', 900)),
    ],
    'otp' => [
        'expiry_minutes' => max(1, (int) dm_env('OTP_EXPIRY_MINUTES', 5)),
        'resend_cooldown_seconds' => max(10, (int) dm_env('OTP_RESEND_COOLDOWN_SECONDS', 60)),
        'max_attempts' => max(1, (int) dm_env('OTP_MAX_ATTEMPTS', 5)),
        'rate_limit_max_requests' => max(1, (int) dm_env('OTP_RATE_LIMIT_MAX_REQUESTS', 5)),
        'rate_limit_window_seconds' => max(60, (int) dm_env('OTP_RATE_LIMIT_WINDOW_SECONDS', 900)),
    ],
    'mail' => [
        'host' => (string) dm_env('SMTP_HOST', ''),
        'port' => (int) dm_env('SMTP_PORT', 587),
        'username' => (string) dm_env('SMTP_USERNAME', ''),
        'password' => (string) dm_env('SMTP_PASSWORD', ''),
        'encryption' => strtolower((string) dm_env('SMTP_ENCRYPTION', 'tls')),
        'from_address' => (string) dm_env('MAIL_FROM_ADDRESS', ''),
        'from_name' => (string) dm_env('MAIL_FROM_NAME', 'DairyMitra'),
    ],
    'demo' => [
        'enabled' => filter_var(dm_env('DEMO_LOGIN_ENABLED', 'true'), FILTER_VALIDATE_BOOLEAN),
        'admin_enabled' => filter_var(dm_env('ADMIN_DEMO_LOGIN_ENABLED', 'true'), FILTER_VALIDATE_BOOLEAN),
        'token_ttl_hours' => max(1, (int) dm_env('DEMO_TOKEN_TTL_HOURS', 2)),
    ],
    'uploads' => [
        'max_size_bytes' => max(102400, (int) dm_env('MAX_UPLOAD_SIZE_BYTES', 5242880)),
        'allowed_mime_types' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ],
    ],
    'ocr' => [
        'driver' => (string) dm_env('OCR_DRIVER', 'none'),
        'api_url' => (string) dm_env('OCR_API_URL', 'https://api.ocr.space/parse/image'),
        'api_key' => (string) dm_env('OCR_API_KEY', ''),
        'backup_api_key' => (string) dm_env('OCR_BACKUP_API_KEY', ''),
        'tesseract_binary' => (string) dm_env('TESSERACT_BINARY', 'tesseract'),
    ],
    'payment' => [
        'provider' => (string) dm_env('PAYMENT_PROVIDER', 'razorpay'),
        'key_id' => (string) dm_env('PAYMENT_KEY_ID', ''),
        'key_secret' => (string) dm_env('PAYMENT_KEY_SECRET', ''),
        'webhook_secret' => (string) dm_env('PAYMENT_WEBHOOK_SECRET', ''),
    ],
];
