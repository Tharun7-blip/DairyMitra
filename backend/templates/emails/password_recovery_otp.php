<?php
declare(strict_types=1);

/**
 * Password Recovery OTP Email Template
 */
return static function (string $recipientName, string $otp, int $expiryMinutes): array {
    $renderLayout = require __DIR__ . '/layout.php';
    $subject = 'DairyMitra Password Reset - OTP Code';
    $intro = 'We received a request to reset the password for your DairyMitra account. Enter the 6-digit OTP below to verify your identity and set a new password.';
    $securityNote = 'If you did not request a password reset, do not share this code with anyone and consider changing your password immediately. Your existing password remains unchanged until this OTP is verified.';

    $html = $renderLayout([
        'preheader' => "Your DairyMitra password reset OTP is valid for {$expiryMinutes} minutes.",
        'heading' => 'Password Recovery Verification',
        'recipient_name' => $recipientName,
        'intro' => $intro,
        'otp' => $otp,
        'expiry_minutes' => $expiryMinutes,
        'security_note' => $securityNote,
    ]);

    $name = $recipientName ?: 'DairyMitra Farmer';
    $text = "Namaste {$name},\n\n"
        . "{$intro}\n\n"
        . "Your DairyMitra Password Reset OTP: {$otp}\n"
        . "Valid for: {$expiryMinutes} minutes.\n\n"
        . "Security Notice: {$securityNote}\n\n"
        . "- DairyMitra Team";

    return [
        'subject' => $subject,
        'html' => $html,
        'text' => $text,
    ];
};
