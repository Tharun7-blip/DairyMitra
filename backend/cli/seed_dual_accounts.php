<?php
declare(strict_types=1);

/**
 * Seed Dual Accounts for Shared Phone 9876543210
 * - Farmer: 9876543210 / farmer@123
 * - Admin:  9876543210 / admin@123
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Auth.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;

$db = Database::getInstance();
$pdo = $db->getConnection();

$mobile = '9876543210';
$farmerPass = 'farmer@123';
$adminPass = 'admin@123';

// 1. Ensure Farmer account
$stmt = $pdo->prepare("SELECT id FROM users WHERE mobile = :m AND role = 'farmer' LIMIT 1");
$stmt->execute(['m' => $mobile]);
$existingFarmer = $stmt->fetch(PDO::FETCH_ASSOC);

if ($existingFarmer) {
    $farmerUserId = (int) $existingFarmer['id'];
    $stmt = $pdo->prepare("UPDATE users SET password_hash = :h, status = 'active', email_verified = 1 WHERE id = :id");
    $stmt->execute(['h' => Auth::hashPassword($farmerPass), 'id' => $farmerUserId]);
    echo "Updated existing Farmer account (User ID: {$farmerUserId})\n";
} else {
    $stmt = $pdo->prepare("INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
                           VALUES ('Ramesh Patil', :m, 'ramesh.farmer@dairymitra.test', 1, NOW(), :h, 'farmer', 0, 'active')");
    $stmt->execute(['m' => $mobile, 'h' => Auth::hashPassword($farmerPass)]);
    $farmerUserId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare("INSERT INTO farmers (user_id, farmer_code, village, district, state, cow_count, buffalo_count, default_rate_per_litre)
                           VALUES (:uid, 'DM-P9876', 'Baramati', 'Pune', 'Maharashtra', 4, 2, 42.00)");
    $stmt->execute(['uid' => $farmerUserId]);
    echo "Created new Farmer account (User ID: {$farmerUserId}, Code: DM-P9876)\n";
}

// 2. Ensure Admin account with SAME mobile
$stmt = $pdo->prepare("SELECT id FROM users WHERE mobile = :m AND role = 'admin' LIMIT 1");
$stmt->execute(['m' => $mobile]);
$existingAdmin = $stmt->fetch(PDO::FETCH_ASSOC);

if ($existingAdmin) {
    $adminUserId = (int) $existingAdmin['id'];
    $stmt = $pdo->prepare("UPDATE users SET password_hash = :h, status = 'active', email_verified = 1 WHERE id = :id");
    $stmt->execute(['h' => Auth::hashPassword($adminPass), 'id' => $adminUserId]);
    echo "Updated existing Admin account (User ID: {$adminUserId})\n";
} else {
    $stmt = $pdo->prepare("INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
                           VALUES ('Suresh Patil (Admin)', :m, 'suresh.admin@dairymitra.test', 1, NOW(), :h, 'admin', 0, 'active')");
    $stmt->execute(['m' => $mobile, 'h' => Auth::hashPassword($adminPass)]);
    $adminUserId = (int) $pdo->lastInsertId();
    echo "Created new Admin account (User ID: {$adminUserId})\n";
}

echo "Successfully verified shared mobile {$mobile} accounts:\n";
echo " - Farmer: mobile={$mobile}, password={$farmerPass}\n";
echo " - Admin:  mobile={$mobile}, password={$adminPass}\n";
