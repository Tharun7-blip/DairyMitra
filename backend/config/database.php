<?php
declare(strict_types=1);

/**
 * DairyMitra Database Configuration (MySQL 8 / MariaDB via PDO)
 */

require_once __DIR__ . '/app.php';

return [
    'driver' => 'mysql',
    'host' => (string) dm_env('DB_HOST', '127.0.0.1'),
    'port' => (int) dm_env('DB_PORT', 3306),
    'database' => (string) dm_env('DB_DATABASE', 'dairymitra_db'),
    'username' => (string) dm_env('DB_USERNAME', 'root'),
    'password' => (string) dm_env('DB_PASSWORD', ''),
    'charset' => (string) dm_env('DB_CHARSET', 'utf8mb4'),
    'collation' => 'utf8mb4_unicode_ci',
    'options' => [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ],
];
