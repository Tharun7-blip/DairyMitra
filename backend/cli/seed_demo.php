<?php
declare(strict_types=1);

/**
 * DairyMitra Secure Demo Farmer Seeder (Idempotent)
 *
 * Creates or refreshes the dedicated read-only demo farmer account (`is_demo = 1`)
 * with realistic fictional Indian dairy sample records, slips, expenses, and notifications.
 *
 * Security:
 * - Uses fictional data only (no real farmer personal info).
 * - Assigns a random unguessable password hash (direct password login is also blocked for is_demo=1).
 * - Never touches any non-demo farmer accounts or data.
 *
 * Usage:
 *   php backend/cli/seed_demo.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "This seeder may only be executed from the command line.\n";
    exit(1);
}

$backendRoot = dirname(__DIR__);
require_once $backendRoot . '/vendor/autoload.php';
require_once $backendRoot . '/config/app.php';
require_once $backendRoot . '/helpers/response_helper.php';
require_once $backendRoot . '/helpers/security_helper.php';

use DairyMitra\Core\Auth;
use DairyMitra\Core\Database;

try {
    $db = Database::getInstance();
    $db->beginTransaction();

    $demoMobile = '9000000001';
    $demoEmail = 'demo.farmer@dairymitra.local';
    $demoCode = 'DM-DEMO-0001';

    $existingUser = $db->fetch(
        "SELECT u.id FROM users u
         INNER JOIN farmers f ON f.user_id = u.id
         WHERE u.is_demo = 1
         ORDER BY u.id ASC LIMIT 1"
    );

    if ($existingUser) {
        $userId = (int) $existingUser['id'];
        $db->execute(
            "UPDATE users
             SET full_name = 'Demo Farmer (Sahyadri Dairy)',
                 mobile = :mobile,
                 email = :email,
                 email_verified = 1,
                 email_verified_at = COALESCE(email_verified_at, NOW()),
                 role = 'farmer',
                 is_demo = 1,
                 status = 'active'
             WHERE id = :id",
            ['mobile' => $demoMobile, 'email' => $demoEmail, 'id' => $userId]
        );
    } else {
        // Cryptographically random unguessable password (never exposed anywhere)
        $randomPasswordHash = Auth::hashPassword(bin2hex(random_bytes(32)));
        $db->execute(
            "INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
             VALUES ('Demo Farmer (Sahyadri Dairy)', :mobile, :email, 1, NOW(), :hash, 'farmer', 1, 'active')",
            [
                'mobile' => $demoMobile,
                'email' => $demoEmail,
                'hash' => $randomPasswordHash,
            ]
        );
        $userId = (int) $db->lastInsertId();
    }

    $existingFarmer = $db->fetch('SELECT id FROM farmers WHERE user_id = :uid LIMIT 1', ['uid' => $userId]);
    if ($existingFarmer) {
        $farmerId = (int) $existingFarmer['id'];
        $db->execute(
            "UPDATE farmers
             SET farmer_code = :code,
                 village = 'Baramati',
                 taluka = 'Baramati',
                 district = 'Pune',
                 state = 'Maharashtra',
                 pincode = '413102',
                 dairy_name = 'Sahyadri Dudh Utpadak Sahakari Sanstha',
                 cow_count = 6,
                 buffalo_count = 4,
                 default_rate_per_litre = 48.00,
                 preferred_language = 'en'
             WHERE id = :id",
            ['code' => $demoCode, 'id' => $farmerId]
        );
    } else {
        $db->execute(
            "INSERT INTO farmers
                (user_id, farmer_code, village, taluka, district, state, pincode, dairy_name, cow_count, buffalo_count, default_rate_per_litre, preferred_language)
             VALUES
                (:uid, :code, 'Baramati', 'Baramati', 'Pune', 'Maharashtra', '413102',
                 'Sahyadri Dudh Utpadak Sahakari Sanstha', 6, 4, 48.00, 'en')",
            ['uid' => $userId, 'code' => $demoCode]
        );
        $farmerId = (int) $db->lastInsertId();
    }

    // Ensure Free plan subscription exists for demo farmer
    $freePlan = $db->fetch("SELECT id FROM subscription_plans WHERE code = 'free' LIMIT 1");
    if ($freePlan) {
        $db->execute('DELETE FROM subscriptions WHERE farmer_id = :fid', ['fid' => $farmerId]);
        $db->execute(
            "INSERT INTO subscriptions (farmer_id, plan_id, status, start_date, expiry_date, auto_renew, activated_by)
             VALUES (:fid, :pid, 'active', NOW(), NULL, 0, 'system')",
            ['fid' => $farmerId, 'pid' => $freePlan['id']]
        );
    }

    // Refresh ONLY demo farmer sample records cleanly
    $db->execute('DELETE FROM slips WHERE farmer_id = :fid', ['fid' => $farmerId]);
    $db->execute('DELETE FROM milk_records WHERE farmer_id = :fid', ['fid' => $farmerId]);
    $db->execute('DELETE FROM expenses WHERE farmer_id = :fid', ['fid' => $farmerId]);
    $db->execute('DELETE FROM notifications WHERE user_id = :uid', ['uid' => $userId]);

    // Seed 14 days of realistic Morning & Evening milk records (28 entries including today)
    $milkCount = 0;
    $slipCount = 0;
    for ($daysAgo = 13; $daysAgo >= 0; $daysAgo--) {
        $date = date('Y-m-d', strtotime("-{$daysAgo} days"));

        // Morning session (Cow + Buffalo mix, higher volume)
        $mQty = round(22.5 + (($daysAgo * 7) % 6) * 0.8, 2);
        $mFat = round(4.6 + (($daysAgo * 3) % 5) * 0.2, 2);
        $mSnf = round(8.5 + (($daysAgo * 2) % 4) * 0.1, 2);
        $mRate = round(46.0 + ($mFat - 4.5) * 4.5, 2);
        $mTotal = round($mQty * $mRate, 2);
        $mSource = ($daysAgo <= 3) ? 'manual_slip' : 'direct';

        $db->execute(
            'INSERT INTO milk_records
                (farmer_id, record_date, session, quantity_litres, fat_percentage, snf_percentage, rate_per_litre, total_amount, source, notes)
             VALUES
                (:fid, :dt, :sess, :qty, :fat, :snf, :rate, :total, :src, :notes)',
            [
                'fid' => $farmerId,
                'dt' => $date,
                'sess' => 'morning',
                'qty' => $mQty,
                'fat' => $mFat,
                'snf' => $mSnf,
                'rate' => $mRate,
                'total' => $mTotal,
                'src' => $mSource,
                'notes' => 'Morning collection at Sahyadri Dairy Society',
            ]
        );
        $mRecordId = (int) $db->lastInsertId();
        $milkCount++;

        if ($mSource === 'manual_slip') {
            $db->execute(
                "INSERT INTO slips
                    (farmer_id, milk_record_id, entry_type, slip_date, session, quantity_litres, fat_percentage, snf_percentage, rate_per_litre, total_amount, notes, verification_status)
                 VALUES
                    (:fid, :mrid, 'manual', :dt, 'morning', :qty, :fat, :snf, :rate, :total, 'Entered via free manual milk slip', 'verified')",
                [
                    'fid' => $farmerId,
                    'mrid' => $mRecordId,
                    'dt' => $date,
                    'qty' => $mQty,
                    'fat' => $mFat,
                    'snf' => $mSnf,
                    'rate' => $mRate,
                    'total' => $mTotal,
                ]
            );
            $slipCount++;
        }

        // Evening session (Slightly higher fat buffalo milk)
        $eQty = round(17.0 + (($daysAgo * 5) % 5) * 0.7, 2);
        $eFat = round(5.8 + (($daysAgo * 2) % 4) * 0.25, 2);
        $eSnf = round(8.7 + (($daysAgo * 3) % 3) * 0.1, 2);
        $eRate = round(52.0 + ($eFat - 5.5) * 4.5, 2);
        $eTotal = round($eQty * $eRate, 2);
        $eSource = ($daysAgo <= 1) ? 'manual_slip' : 'direct';

        $db->execute(
            'INSERT INTO milk_records
                (farmer_id, record_date, session, quantity_litres, fat_percentage, snf_percentage, rate_per_litre, total_amount, source, notes)
             VALUES
                (:fid, :dt, :sess, :qty, :fat, :snf, :rate, :total, :src, :notes)',
            [
                'fid' => $farmerId,
                'dt' => $date,
                'sess' => 'evening',
                'qty' => $eQty,
                'fat' => $eFat,
                'snf' => $eSnf,
                'rate' => $eRate,
                'total' => $eTotal,
                'src' => $eSource,
                'notes' => 'Evening buffalo & cow milk delivery',
            ]
        );
        $eRecordId = (int) $db->lastInsertId();
        $milkCount++;

        if ($eSource === 'manual_slip') {
            $db->execute(
                "INSERT INTO slips
                    (farmer_id, milk_record_id, entry_type, slip_date, session, quantity_litres, fat_percentage, snf_percentage, rate_per_litre, total_amount, notes, verification_status)
                 VALUES
                    (:fid, :mrid, 'manual', :dt, 'evening', :qty, :fat, :snf, :rate, :total, 'Entered via free manual milk slip', 'verified')",
                [
                    'fid' => $farmerId,
                    'mrid' => $eRecordId,
                    'dt' => $date,
                    'qty' => $eQty,
                    'fat' => $eFat,
                    'snf' => $eSnf,
                    'rate' => $eRate,
                    'total' => $eTotal,
                ]
            );
            $slipCount++;
        }
    }

    // Seed realistic Indian farm expenses in INR
    $sampleExpenses = [
        [12, 'cattle_feed', 4600.00, 'Sujata Gold Cattle Feed (50 kg x 4 bags)', 'upi'],
        [10, 'transportation', 850.00, 'Green fodder & maize silage tempo transport', 'cash'],
        [8, 'veterinary', 1200.00, 'Routine cattle health checkup & mineral check', 'upi'],
        [6, 'medicine', 680.00, 'Calcium tonic & deworming supplements', 'cash'],
        [5, 'labour', 3500.00, 'Shed cleaning & milking helper weekly wages', 'cash'],
        [3, 'cattle_feed', 2350.00, 'Cottonseed cake (Pend) 2 bags', 'upi'],
        [2, 'equipment', 950.00, 'Stainless steel milk can lid & strainer filter', 'upi'],
        [1, 'transportation', 420.00, 'Dairy society milk delivery fuel expense', 'cash'],
    ];

    foreach ($sampleExpenses as [$daysAgo, $cat, $amt, $desc, $mode]) {
        $db->execute(
            'INSERT INTO expenses (farmer_id, expense_date, category, amount, description, payment_mode)
             VALUES (:fid, :dt, :cat, :amt, :desc, :mode)',
            [
                'fid' => $farmerId,
                'dt' => date('Y-m-d', strtotime("-{$daysAgo} days")),
                'cat' => $cat,
                'amt' => $amt,
                'desc' => $desc,
                'mode' => $mode,
            ]
        );
    }

    // Seed realistic notifications
    $sampleNotifications = [
        ['system', 'Welcome to DairyMitra Demo Mode', 'Explore live milk collection records, ₹ income & expense analytics, and free manual milk slips in read-only mode.', 0],
        ['milk_saved', 'Morning Milk Record Saved', 'Recorded today\'s morning milk delivery at Sahyadri Dairy Society.', 0],
        ['account_update', 'Manual Milk Slips Are Always Free', 'Create your own free DairyMitra account to record unlimited milk entries and manual slips.', 0],
        ['subscription_expiry', 'Explore Premium OCR Scanning', 'Upgrade to Premium on your own farmer account to scan paper dairy slips automatically with OCR.', 1],
    ];

    foreach ($sampleNotifications as [$type, $title, $msg, $isRead]) {
        $db->execute(
            'INSERT INTO notifications (user_id, type, title, message, is_read, read_at)
             VALUES (:uid, :type, :title, :msg, :read, :read_at)',
            [
                'uid' => $userId,
                'type' => $type,
                'title' => $title,
                'msg' => $msg,
                'read' => $isRead,
                'read_at' => $isRead ? date('Y-m-d H:i:s', strtotime('-2 days')) : null,
            ]
        );
    }

    // Seed dedicated isolated Admin Demo Viewer (`is_demo = 1`, `role = 'farmer'`, NO `farmers` row)
    $adminDemoMobile = '9000000002';
    $adminDemoEmail = 'demo.admin@dairymitra.local';
    $existingAdminDemo = $db->fetch(
        "SELECT u.id FROM users u
         LEFT JOIN farmers f ON f.user_id = u.id
         WHERE u.is_demo = 1 AND f.id IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );

    if ($existingAdminDemo) {
        $adminDemoUserId = (int) $existingAdminDemo['id'];
        $db->execute(
            "UPDATE users
             SET full_name = 'Demo Platform Admin (Read-Only)',
                 mobile = :mobile,
                 email = :email,
                 email_verified = 1,
                 email_verified_at = COALESCE(email_verified_at, NOW()),
                 role = 'farmer',
                 is_demo = 1,
                 status = 'active'
             WHERE id = :id",
            ['mobile' => $adminDemoMobile, 'email' => $adminDemoEmail, 'id' => $adminDemoUserId]
        );
    } else {
        $randomAdminDemoHash = Auth::hashPassword(bin2hex(random_bytes(32)));
        $db->execute(
            "INSERT INTO users (full_name, mobile, email, email_verified, email_verified_at, password_hash, role, is_demo, status)
             VALUES ('Demo Platform Admin (Read-Only)', :mobile, :email, 1, NOW(), :hash, 'farmer', 1, 'active')",
            ['mobile' => $adminDemoMobile, 'email' => $adminDemoEmail, 'hash' => $randomAdminDemoHash]
        );
        $adminDemoUserId = (int) $db->lastInsertId();
    }

    // Ensure both independent demo toggle settings exist
    $db->execute(
        "INSERT INTO system_settings (setting_key, setting_value)
         VALUES ('demo_login_enabled', '1'), ('admin_demo_login_enabled', '1')
         ON DUPLICATE KEY UPDATE setting_key = setting_key"
    );

    $db->commit();

    echo "Demo accounts seeded successfully!\n";
    echo "  Demo Farmer User ID : {$userId} (Farmer ID: {$farmerId}, {$demoCode})\n";
    echo "  Demo Admin User ID  : {$adminDemoUserId} (Isolated read-only viewer, role=farmer, no farmer profile)\n";
    echo "  Milk Records        : {$milkCount}\n";
    echo "  Manual Slips        : {$slipCount}\n";
    echo "  Expenses            : " . count($sampleExpenses) . "\n";
    echo "  Notifications       : " . count($sampleNotifications) . "\n";
    exit(0);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Demo seed failed: ' . $e->getMessage() . "\n");
    exit(1);
}
