<?php
/**
 * Master Test Suite Runner for DairyMitra
 */

$testFiles = [
    'dual_demo_login_test.php',
    'manual_payment_system_test.php',
    'milk_consolidation_and_functional_fixes_test.php',
    'phase1_foundation_test.php',
    'phase2_auth_and_profile_test.php',
    'phase2_otp_and_mail_test.php',
    'phase3_email_otp_and_recovery_test.php',
    'phase4_demo_login_and_readonly_test.php',
    'phase5_website_api_integration_test.php',
    'phase6_mobile_contract_test.php',
    'phase7_admin_and_security_audit_test.php',
    'phase8_e2e_browser_and_qa_test.php',
    'portal_separation_9_cases_test.php',
    'phase9_final_verification_test.php',
    'ocr_milk_slip_upload_and_extraction_test.php',
    'ocr_quota_and_key_handling_test.php',
    'phase11_mobile_ui_and_logout_test.php'
];

$dir = __DIR__;
$phpBinary = 'C:\\xampp\\php\\php.exe';

echo "=== DAIRYMITRA MASTER TEST SUITE RUNNER ===" . PHP_EOL;
$totalSuites = count($testFiles);
$passedSuites = 0;
$totalAssertions = 0;

foreach ($testFiles as $file) {
    $filePath = $dir . DIRECTORY_SEPARATOR . $file;
    if (!file_exists($filePath)) {
        echo "[-] MISSING: {$file}" . PHP_EOL;
        continue;
    }
    
    $output = [];
    $returnCode = 0;
    exec("\"{$phpBinary}\" \"{$filePath}\" 2>&1", $output, $returnCode);
    $outputStr = implode(PHP_EOL, $output);
    
    // Check for success indicators
    $isSuccess = ($returnCode === 0);
    
    $summaryLine = '';
    $lines = array_filter(array_map('trim', $output));
    if (!empty($lines)) {
        $summaryLine = end($lines);
    }
    
    if ($isSuccess) {
        $passedSuites++;
        echo "[+] PASS: {$file} -> {$summaryLine}" . PHP_EOL;
    } else {
        echo "[-] FAIL: {$file} (Code: {$returnCode})" . PHP_EOL;
        echo "    Output: " . substr($outputStr, 0, 300) . PHP_EOL;
    }
}

echo "===========================================" . PHP_EOL;
echo "Suites: {$passedSuites}/{$totalSuites} passed." . PHP_EOL;

if ($passedSuites !== $totalSuites) {
    exit(1);
}
