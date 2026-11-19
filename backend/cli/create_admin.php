<?php
declare(strict_types=1);

/**
 * DairyMitra Secure Initial Administrator Setup CLI
 *
 * Usage:
 *   php backend/cli/create_admin.php --name="Admin Name" --mobile="9999999999" --email="admin@dairymitra.local"
 *   (You will be prompted interactively for the password, or pass --password-env=ADMIN_PASSWORD)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "This setup script may only be executed from the command line.\n";
    exit(1);
}

$backendRoot = dirname(__DIR__);
require_once $backendRoot . '/config/app.php';
require_once $backendRoot . '/helpers/response_helper.php';
require_once $backendRoot . '/helpers/security_helper.php';
require_once $backendRoot . '/core/Database.php';
require_once $backendRoot . '/core/Auth.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;

$options = getopt('', ['name:', 'mobile:', 'email::', 'password-env::']);

$fullName = isset($options['name']) ? sanitize_string($options['name'], 120) : '';
$rawMobile = isset($options['mobile']) ? (string) $options['mobile'] : '';
$email = isset($options['email']) && trim((string) $options['email']) !== '' ? strtolower(trim((string) $options['email'])) : null;

if ($fullName === '') {
    echo "Admin Full Name: ";
    $fullName = sanitize_string(fgets(STDIN) ?: '', 120);
}

if ($rawMobile === '') {
    echo "Admin Mobile (10-digit Indian number): ";
    $rawMobile = trim(fgets(STDIN) ?: '');
}

$mobile = normalize_indian_mobile($rawMobile);
if ($mobile === null) {
    fwrite(STDERR, "Error: Invalid 10-digit Indian mobile number.\n");
    exit(1);
}

if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Error: Invalid email address.\n");
    exit(1);
}

$password = '';
if (!empty($options['password-env'])) {
    $envKey = (string) $options['password-env'];
    $password = (string) (getenv($envKey) ?: '');
} else {
    echo "Admin Password (minimum 8 characters): ";
    $password = trim(fgets(STDIN) ?: '');
}

if (strlen($password) < 8) {
    fwrite(STDERR, "Error: Password must be at least 8 characters long.\n");
    exit(1);
}

try {
    $db = Database::getInstance();

    $existing = $db->fetch("SELECT id, role FROM users WHERE mobile = :mobile AND role = 'admin' LIMIT 1", ['mobile' => $mobile]);
    if ($existing) {
        fwrite(STDERR, "Error: An administrator account with mobile {$mobile} already exists (ID: {$existing['id']}).\n");
        exit(1);
    }

    $passwordHash = Auth::hashPassword($password);
    $db->execute(
        "INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
         VALUES (:full_name, :mobile, :email, 1, NOW(), :password_hash, 'admin', 0, 'active')",
        [
            'full_name' => $fullName,
            'mobile' => $mobile,
            'email' => $email,
            'password_hash' => $passwordHash,
        ]
    );

    $adminId = $db->lastInsertId();
    echo "Administrator account created successfully (User ID: {$adminId}, Mobile: {$mobile}).\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "Failed to create administrator: " . $e->getMessage() . "\n");
    exit(1);
}
