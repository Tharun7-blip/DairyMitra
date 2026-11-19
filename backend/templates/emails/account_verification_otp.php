<?php
declare(strict_types=1);

/**
 * Account Verification OTP Email Template
 */
return static function (string $recipientName, string $otp, int $expiryMinutes): array {
    $renderLayout = require __DIR__ . '/layout.php';
    $subject = 'Verify Your DairyMitra Account - OTP Code';
    $intro = 'Thank you for registering with DairyMitra. Enter the 6-digit OTP below to verify your email address and activate your dairy farmer account.';
    $securityNote = 'Never share this OTP with anyone. DairyMitra staff will never ask for your OTP or password. If you did not create a DairyMitra account, please ignore this email.';

    $html = $renderLayout([
        'preheader' => "Use your 6-digit DairyMitra verification code (valid for {$expiryMinutes} minutes).",
        'heading' => 'Verify Your Email Address',
        'recipient_name' => $recipientName,
        'intro' => $intro,
        'otp' => $otp,
        'expiry_minutes' => $expiryMinutes,
        'security_note' => $securityNote,
    ]);

    $name = $recipientName ?: 'DairyMitra Farmer';
    $text = "Namaste {$name},\n\n"
        . "{$intro}\n\n"
        . "Your DairyMitra Verification OTP: {$otp}\n"
        . "Valid for: {$expiryMinutes} minutes.\n\n"
        . "Security Notice: {$securityNote}\n\n"
        . "- DairyMitra Team";

    return [
        'subject' => $subject,
        'html' => $html,
        'text' => $text,
    ];
};
