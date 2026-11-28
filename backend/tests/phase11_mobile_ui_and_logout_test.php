<?php
declare(strict_types=1);

/**
 * DairyMitra — Phase 11 Mobile UI/UX Redesign and Logout Fix Verification Suite
 *
 * Verifies:
 *  1. Farmer authentication, Profile access, and Logout session revocation (401 on revoked token)
 *  2. Admin authentication, Admin access, and Admin Logout session revocation (401 on revoked token)
 *  3. Cross-portal logout isolation (Farmer logout does not affect Admin token; Admin logout does not affect Farmer token)
 *  4. Profile page structure (grouped personal, society, cattle, location, subscription, prominent red logout & modal)
 *  5. Mobile dashboard elements (personalized greeting, daily/monthly/income/expense/profit KPI cards, quick actions, responsive cards)
 *  6. Mobile bottom navigation structure (5 items, no logout replacement, safe-area insets, 44px touch targets, 16px inputs)
 *  7. Admin portal isolation (Admin pages do not contain Farmer bottom navigation)
 */

$projectRoot = dirname(__DIR__, 2);
$webBase = 'http://localhost/DairyMitra/web';
$apiBase = 'http://localhost/DairyMitra/backend/public/api/v1';

require_once $projectRoot . '/backend/vendor/autoload.php';
require_once $projectRoot . '/backend/config/app.php';
require_once $projectRoot . '/backend/core/Database.php';

use DairyMitra\Core\Database;

$passed = 0;
$failed = 0;
$testResults = [];

function p11_assert(string $title, bool $condition, string $details = ''): void
{
    global $passed, $failed, $testResults;
    if ($condition) {
        $passed++;
        $testResults[] = ['name' => $title, 'status' => 'PASS', 'details' => $details];
        echo "  [PASS] {$title}\n";
    } else {
        $failed++;
        $testResults[] = ['name' => $title, 'status' => 'FAIL', 'details' => $details];
        echo "  [FAIL] {$title}" . ($details !== '' ? " -> {$details}" : '') . "\n";
    }
}

function p11_http(string $method, string $url, ?array $body = null, array $headers = []): array
{
    $ch = curl_init($url);
    $reqHeaders = array_merge(['X-Client-Type: web'], $headers);
    if ($body !== null) {
        $reqHeaders[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $reqHeaders,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [
        'status' => $status,
        'raw' => is_string($raw) ? $raw : '',
        'json' => is_string($raw) ? json_decode($raw, true) : null,
    ];
}

echo "======================================================================\n";
echo " DairyMitra — Phase 11 Mobile UI/UX Redesign & Logout Fix Verification\n";
echo "======================================================================\n\n";

$sharedMobile = '9876543210';
$farmerPass = 'farmer@123';
$adminPass = 'admin@123';

try {
    // ------------------------------------------------------------------------
    // TEST 1: Farmer Portal Authentication & Logout Session Revocation
    // ------------------------------------------------------------------------
    echo "--- 1. Farmer Authentication & Logout Session Revocation ---\n";
    $rFarmerLogin = p11_http('POST', "{$apiBase}/auth/farmer/login", [
        'identifier' => $sharedMobile,
        'password' => $farmerPass,
    ]);
    $farmerToken = (string) ($rFarmerLogin['json']['data']['token'] ?? '');
    $farmerHdr = ["Authorization: Bearer {$farmerToken}"];

    // Access protected farmer profile
    $rProfileBefore = p11_http('GET', "{$apiBase}/farmers/profile", null, $farmerHdr);

    // Perform Farmer Logout
    $rFarmerLogout = p11_http('POST', "{$apiBase}/auth/logout", [], $farmerHdr);

    // Verify token revocation (must return 401 Unauthorized)
    $rProfileAfter = p11_http('GET', "{$apiBase}/farmers/profile", null, $farmerHdr);

    p11_assert(
        'Farmer Login (200), Profile Access (200), Logout (200) & Revoked Token returns 401 Unauthorized',
        $rFarmerLogin['status'] === 200
            && $rProfileBefore['status'] === 200
            && $rFarmerLogout['status'] === 200
            && $rProfileAfter['status'] === 401,
        "Login: {$rFarmerLogin['status']}, Before: {$rProfileBefore['status']}, Logout: {$rFarmerLogout['status']}, After: {$rProfileAfter['status']}"
    );

    // ------------------------------------------------------------------------
    // TEST 2: Admin Portal Authentication & Logout Session Revocation
    // ------------------------------------------------------------------------
    echo "\n--- 2. Admin Authentication & Logout Session Revocation ---\n";
    $rAdminLogin = p11_http('POST', "{$apiBase}/admin/login", [
        'identifier' => $sharedMobile,
        'password' => $adminPass,
    ]);
    $adminToken = (string) ($rAdminLogin['json']['data']['token'] ?? '');
    $adminHdr = ["Authorization: Bearer {$adminToken}"];

    // Access protected admin profile
    $rAdminMeBefore = p11_http('GET', "{$apiBase}/admin/me", null, $adminHdr);

    // Perform Admin Logout
    $rAdminLogout = p11_http('POST', "{$apiBase}/auth/logout", [], $adminHdr);

    // Verify admin token revocation (must return 401 Unauthorized)
    $rAdminMeAfter = p11_http('GET', "{$apiBase}/admin/me", null, $adminHdr);

    p11_assert(
        'Admin Login (200), Admin Me Access (200), Logout (200) & Revoked Token returns 401 Unauthorized',
        $rAdminLogin['status'] === 200
            && $rAdminMeBefore['status'] === 200
            && $rAdminLogout['status'] === 200
            && $rAdminMeAfter['status'] === 401,
        "Login: {$rAdminLogin['status']}, Before: {$rAdminMeBefore['status']}, Logout: {$rAdminLogout['status']}, After: {$rAdminMeAfter['status']}"
    );

    // ------------------------------------------------------------------------
    // TEST 3: Strict Cross-Portal Logout Independence
    // ------------------------------------------------------------------------
    echo "\n--- 3. Strict Cross-Portal Logout Independence (Shared Phone 9876543210) ---\n";
    // Authenticate both Farmer and Admin concurrently
    $rFLogin = p11_http('POST', "{$apiBase}/auth/farmer/login", ['identifier' => $sharedMobile, 'password' => $farmerPass]);
    $rALogin = p11_http('POST', "{$apiBase}/admin/login", ['identifier' => $sharedMobile, 'password' => $adminPass]);
    $tokF = (string) ($rFLogin['json']['data']['token'] ?? '');
    $tokA = (string) ($rALogin['json']['data']['token'] ?? '');
    $hdrF = ["Authorization: Bearer {$tokF}"];
    $hdrA = ["Authorization: Bearer {$tokA}"];

    // Revoke ONLY the Farmer session
    $rFLogout = p11_http('POST', "{$apiBase}/auth/logout", [], $hdrF);

    // Verify Farmer is 401 while Admin remains 200 active
    $checkFAfter = p11_http('GET', "{$apiBase}/farmers/profile", null, $hdrF);
    $checkAActive = p11_http('GET', "{$apiBase}/admin/me", null, $hdrA);

    // Now revoke Admin session
    $rALogout = p11_http('POST', "{$apiBase}/auth/logout", [], $hdrA);
    $checkAAfter = p11_http('GET', "{$apiBase}/admin/me", null, $hdrA);

    p11_assert(
        'Farmer logout revokes only Farmer token (401) without affecting concurrent Admin token (200)',
        $rFLogout['status'] === 200
            && $checkFAfter['status'] === 401
            && $checkAActive['status'] === 200
            && $rALogout['status'] === 200
            && $checkAAfter['status'] === 401,
        "FarmerAfter: {$checkFAfter['status']}, AdminActive: {$checkAActive['status']}, AdminAfter: {$checkAAfter['status']}"
    );

    // ------------------------------------------------------------------------
    // TEST 4: Profile Screen HTML Structure & Grouped Card Architecture
    // ------------------------------------------------------------------------
    echo "\n--- 4. Profile Screen HTML Structure & Grouped Card Architecture ---\n";
    $profileHtmlPath = $projectRoot . '/web/profile.html';
    $profileHtml = file_exists($profileHtmlPath) ? file_get_contents($profileHtmlPath) : '';

    $hasProfileHero = str_contains($profileHtml, 'profile-hero-card')
        && str_contains($profileHtml, 'id="profile-hero-name"')
        && str_contains($profileHtml, 'id="profile-hero-dairy"')
        && str_contains($profileHtml, 'id="profile-code-display"')
        && str_contains($profileHtml, 'id="profile-mobile-display"');

    $hasGroupedSections = str_contains($profileHtml, 'Farmer Personal Information')
        && str_contains($profileHtml, 'Dairy Society &amp; Cattle Information')
        && str_contains($profileHtml, 'Farm Address &amp; Location')
        && str_contains($profileHtml, 'Current Subscription')
        && str_contains($profileHtml, 'Account Security &amp; Email');

    $hasProminentLogout = str_contains($profileHtml, 'id="btn-profile-logout"')
        && str_contains($profileHtml, 'btn-logout-prominent')
        && str_contains($profileHtml, 'btn-danger')
        && str_contains($profileHtml, 'Log Out of DairyMitra');

    $hasLogoutModal = str_contains($profileHtml, 'id="modal-profile-logout"')
        && str_contains($profileHtml, 'id="btn-cancel-logout"')
        && str_contains($profileHtml, 'id="btn-confirm-logout"')
        && str_contains($profileHtml, 'Log Out of DairyMitra?');

    p11_assert(
        'web/profile.html contains hero banner, grouped card sections, prominent red logout button & confirmation modal',
        $hasProfileHero && $hasGroupedSections && $hasProminentLogout && $hasLogoutModal,
        "Hero: " . ($hasProfileHero ? 'YES' : 'NO') . ", Sections: " . ($hasGroupedSections ? 'YES' : 'NO') . ", LogoutBtn: " . ($hasProminentLogout ? 'YES' : 'NO') . ", Modal: " . ($hasLogoutModal ? 'YES' : 'NO')
    );

    // ------------------------------------------------------------------------
    // TEST 5: Farmer Dashboard Mobile Card Elements & Quick Actions
    // ------------------------------------------------------------------------
    echo "\n--- 5. Farmer Dashboard Mobile Card Elements & Quick Actions ---\n";
    $dashHtmlPath = $projectRoot . '/web/dashboard.html';
    $dashHtml = file_exists($dashHtmlPath) ? file_get_contents($dashHtmlPath) : '';

    $hasGreeting = str_contains($dashHtml, 'id="farmer-greeting-title"')
        && str_contains($dashHtml, 'id="farmer-greeting-sub"');

    $hasQuickActions = str_contains($dashHtml, 'quick-actions-bar')
        && str_contains($dashHtml, '+ Add Milk')
        && str_contains($dashHtml, 'Scan Slip')
        && str_contains($dashHtml, '+ Expense')
        && str_contains($dashHtml, 'Reports');

    $hasKpiCards = str_contains($dashHtml, 'id="kpi-today-milk"')
        && str_contains($dashHtml, 'id="kpi-today-income"')
        && str_contains($dashHtml, 'id="kpi-monthly-milk"')
        && str_contains($dashHtml, 'id="kpi-monthly-income"')
        && str_contains($dashHtml, 'id="kpi-monthly-expenses"')
        && str_contains($dashHtml, 'id="kpi-monthly-profit"')
        && str_contains($dashHtml, 'id="kpi-total-milk"');

    $hasResponsiveMilkCards = str_contains($dashHtml, 'id="recent-milk-cards"')
        && str_contains($dashHtml, 'mobile-record-cards')
        && str_contains($dashHtml, 'id="recent-milk-tbody"');

    p11_assert(
        'web/dashboard.html contains personalized greeting, quick actions, daily/monthly/income/expense/profit KPI cards & responsive card container',
        $hasGreeting && $hasQuickActions && $hasKpiCards && $hasResponsiveMilkCards,
        "Greeting: " . ($hasGreeting ? 'YES' : 'NO') . ", QuickActions: " . ($hasQuickActions ? 'YES' : 'NO') . ", KPIs: " . ($hasKpiCards ? 'YES' : 'NO') . ", Cards: " . ($hasResponsiveMilkCards ? 'YES' : 'NO')
    );

    // ------------------------------------------------------------------------
    // TEST 6: Mobile Bottom Navigation & Responsiveness Integrity
    // ------------------------------------------------------------------------
    echo "\n--- 6. Mobile Bottom Navigation & Responsiveness Integrity ---\n";
    $authJsPath = $projectRoot . '/web/assets/js/auth.js';
    $authJs = file_exists($authJsPath) ? file_get_contents($authJsPath) : '';
    $respCssPath = $projectRoot . '/web/assets/css/responsive.css';
    $respCss = file_exists($respCssPath) ? file_get_contents($respCssPath) : '';

    $has5NavItems = str_contains($authJs, "key: 'dashboard'")
        && str_contains($authJs, "key: 'milk'")
        && str_contains($authJs, "key: 'scan'")
        && str_contains($authJs, "key: 'subscription'")
        && str_contains($authJs, "key: 'profile'")
        && !str_contains($authJs, "key: 'logout'"); // Logout must NOT replace bottom navigation

    $hasSafeAreas = str_contains($respCss, 'env(safe-area-inset-bottom');
    $has44pxTouch = str_contains($respCss, 'min-height: 44px');
    $has16pxInputs = str_contains($respCss, 'font-size: 16px !important');
    $hasBreakpoints = str_contains($respCss, 'max-width: 768px')
        && str_contains($respCss, 'max-width: 600px')
        && str_contains($respCss, 'max-width: 375px');

    p11_assert(
        'Mobile navigation has strictly 5 items (Home, Milk, Scan, Sub, Profile), supports safe-area insets, 44px targets & 16px inputs across 320px-430px',
        $has5NavItems && $hasSafeAreas && $has44pxTouch && $has16pxInputs && $hasBreakpoints,
        "Nav5: " . ($has5NavItems ? 'YES' : 'NO') . ", SafeAreas: " . ($hasSafeAreas ? 'YES' : 'NO') . ", Touch44: " . ($has44pxTouch ? 'YES' : 'NO') . ", Inputs16: " . ($has16pxInputs ? 'YES' : 'NO')
    );

    // ------------------------------------------------------------------------
    // TEST 7: Admin Portal Mobile Isolation & Independent Logout
    // ------------------------------------------------------------------------
    echo "\n--- 7. Admin Portal Mobile Isolation & Independent Logout ---\n";
    $adminJsPath = $projectRoot . '/web/assets/js/admin.js';
    $adminJs = file_exists($adminJsPath) ? file_get_contents($adminJsPath) : '';
    $adminDashPath = $projectRoot . '/web/admin/dashboard.html';
    $adminDash = file_exists($adminDashPath) ? file_get_contents($adminDashPath) : '';

    $adminHasTopbarLogout = str_contains($adminJs, 'id="admin-topbar-logout-btn"')
        && str_contains($adminJs, 'handleAdminLogout');
    $adminNoFarmerBottomNav = !str_contains($adminDash, 'dm-bottom-nav')
        && !str_contains($adminDash, 'renderFarmerBottomNav');

    p11_assert(
        'Admin portal has accessible topbar logout on mobile and never displays or renders Farmer bottom navigation',
        $adminHasTopbarLogout && $adminNoFarmerBottomNav,
        "AdminTopbarLogout: " . ($adminHasTopbarLogout ? 'YES' : 'NO') . ", NoFarmerNav: " . ($adminNoFarmerBottomNav ? 'YES' : 'NO')
    );

} catch (\Throwable $e) {
    p11_assert("Exception in Phase 11 Test Execution: " . $e->getMessage(), false);
}

echo "\n======================================================================\n";
echo " PHASE 11 TEST SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "======================================================================\n";

exit($failed > 0 ? 1 : 0);
