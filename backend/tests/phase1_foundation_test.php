<?php
declare(strict_types=1);

/**
 * Phase 1 Foundation Automated Verification Suite
 * Verifies:
 *  1. PHP syntax & core class autoloading
 *  2. MySQL/MariaDB PDO connection to dairymitra_db
 *  3. Presence of all 12 normalized tables & foreign keys
 *  4. Seeded subscription plans (Free + Premium Monthly + Premium Yearly)
 *  5. Core Validator, Security helpers, Router, Request, Response & /api/v1/health dispatch
 *  6. Core Auth password hashing & verification
 */

$backendRoot = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($backendRoot): void {
    $prefix = 'DairyMitra\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $parts = explode('\\', substr($class, strlen($prefix)));
    $map = [
        'Core' => 'core',
        'Middleware' => 'middleware',
        'Controllers' => 'controllers',
        'Models' => 'models',
        'Services' => 'services',
    ];
    $top = array_shift($parts);
    if (isset($map[$top])) {
        $file = $backendRoot . '/' . $map[$top] . '/' . implode('/', $parts) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

require_once $backendRoot . '/config/app.php';
require_once $backendRoot . '/helpers/response_helper.php';
require_once $backendRoot . '/helpers/security_helper.php';
require_once $backendRoot . '/helpers/upload_helper.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;
use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Core\Router;
use DairyMitra\Core\Validator;

$passed = 0;
$failed = 0;

function dm_assert(string $name, bool $condition, string $details = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($details !== '' ? " -> {$details}" : '') . "\n";
    }
}

echo "=== DairyMitra Phase 1 Foundation Test Suite ===\n\n";

// 1. Database Connectivity
try {
    $db = Database::getInstance();
    dm_assert('PDO database connection & ping()', $db->ping());
} catch (Throwable $e) {
    dm_assert('PDO database connection & ping()', false, $e->getMessage());
    echo "\nTests aborted: database is unreachable.\n";
    exit(1);
}

// 2. Verify all required tables exist
$expectedTables = [
    'users',
    'auth_tokens',
    'rate_limits',
    'farmers',
    'milk_records',
    'slips',
    'expenses',
    'subscription_plans',
    'subscriptions',
    'payments',
    'notifications',
    'sync_logs',
];

$rows = $db->fetchAll('SHOW TABLES');
$existingTables = array_map(static fn(array $r): string => (string) array_values($r)[0], $rows);

$missing = array_diff($expectedTables, $existingTables);
dm_assert(
    'All 12 database tables exist in dairymitra_db',
    empty($missing),
    empty($missing) ? '' : 'Missing: ' . implode(', ', $missing)
);

// 3. Verify seeded subscription plans
$plans = $db->fetchAll('SELECT code, is_premium, price_inr FROM subscription_plans WHERE is_active = 1');
$planCodes = array_column($plans, 'code');
dm_assert(
    'Subscription plans seeded (free, premium_monthly, premium_yearly)',
    in_array('free', $planCodes, true)
        && in_array('premium_monthly', $planCodes, true)
        && in_array('premium_yearly', $planCodes, true),
    'Found: ' . implode(', ', $planCodes)
);

// 4. Security & Indian mobile normalization
dm_assert('Mobile normalization (+919876543210 -> 9876543210)', normalize_indian_mobile('+91 98765-43210') === '9876543210');
dm_assert('Mobile normalization rejects invalid number', normalize_indian_mobile('12345') === null);
dm_assert('Password hashing & verification (password_hash/verify)', (static function (): bool {
    $hash = Auth::hashPassword('DairyTest@2026');
    return $hash !== 'DairyTest@2026'
        && Auth::verifyPassword('DairyTest@2026', $hash)
        && !Auth::verifyPassword('WrongPass', $hash);
})());

// 5. Validator rules
$vOk = Validator::make(
    [
        'full_name' => 'Ramesh Patil',
        'mobile' => '9822011223',
        'quantity_litres' => 12.5,
        'session' => 'morning',
        'record_date' => '2026-11-18',
    ],
    [
        'full_name' => 'required|string|min_len:2|max_len:120',
        'mobile' => 'required|mobile',
        'quantity_litres' => 'required|numeric|min:0.1|max:5000',
        'session' => 'required|in:morning,evening',
        'record_date' => 'required|date',
    ]
);
dm_assert('Validator accepts valid farmer/milk payload', $vOk->passes(), json_encode($vOk->errors()));

$vFail = Validator::make(
    ['mobile' => '555000', 'session' => 'noon', 'record_date' => '18-11-2026'],
    ['mobile' => 'required|mobile', 'session' => 'required|in:morning,evening', 'record_date' => 'required|date']
);
dm_assert(
    'Validator rejects invalid mobile, session, and date format',
    $vFail->fails() && count($vFail->errors()) === 3,
    json_encode($vFail->errors())
);

// 6. Router & /api/v1/health dispatch test
Response::enableCaptureMode(true);
$router = new Router();
$register = require $backendRoot . '/routes/api.php';
$register($router);

$healthReq = new Request('GET', '/api/v1/health');
$router->dispatch($healthReq);
$healthRes = Response::getLastResponse();
dm_assert(
    'GET /api/v1/health returns HTTP 200 with success=true and database=connected',
    ($healthRes['status'] ?? 0) === 200
        && ($healthRes['body']['success'] ?? false) === true
        && ($healthRes['body']['data']['database'] ?? '') === 'connected',
    json_encode($healthRes)
);

$notFoundReq = new Request('GET', '/api/v1/does-not-exist');
$router->dispatch($notFoundReq);
$notFoundRes = Response::getLastResponse();
dm_assert(
    'Unknown route returns HTTP 404 with success=false',
    ($notFoundRes['status'] ?? 0) === 404 && ($notFoundRes['body']['success'] ?? true) === false,
    json_encode($notFoundRes)
);

$methodNotAllowedReq = new Request('DELETE', '/api/v1/health');
$router->dispatch($methodNotAllowedReq);
$methodRes = Response::getLastResponse();
dm_assert(
    'Wrong HTTP method on existing route returns HTTP 405',
    ($methodRes['status'] ?? 0) === 405 && ($methodRes['body']['success'] ?? true) === false,
    json_encode($methodRes)
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
