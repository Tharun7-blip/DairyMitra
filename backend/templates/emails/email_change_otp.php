<?php
declare(strict_types=1);

/**
 * Email Address Change Verification OTP Template
 */
return static function (string $recipientName, string $otp, int $expiryMinutes, string $newEmail = ''): array {
    $renderLayout = require __DIR__ . '/layout.php';
    $subject = 'Confirm Your New DairyMitra Email Address - OTP Code';
    $intro = $newEmail !== ''
        ? "You requested to update your DairyMitra account email address to {$newEmail}. Enter the 6-digit OTP below to confirm this change. Your existing verified email will remain active until verification completes."
        : 'You requested to update your DairyMitra account email address. Enter the 6-digit OTP below to confirm this change.';
    $securityNote = 'Never share this OTP with anyone. If you did not request an email address change on DairyMitra, ignore this email and secure your account password right away.';

    $html = $renderLayout([
        'preheader' => "Confirm your new email address on DairyMitra (expires in {$expiryMinutes} minutes).",
        'heading' => 'Confirm New Email Address',
        'recipient_name' => $recipientName,
        'intro' => $intro,
        'otp' => $otp,
        'expiry_minutes' => $expiryMinutes,
        'security_note' => $securityNote,
    ]);

    $name = $recipientName ?: 'DairyMitra Farmer';
    $text = "Namaste {$name},\n\n"
        . "{$intro}\n\n"
        . "Your DairyMitra Email Change OTP: {$otp}\n"
        . "Valid for: {$expiryMinutes} minutes.\n\n"
        . "Security Notice: {$securityNote}\n\n"
        . "- DairyMitra Team";

    return [
        'subject' => $subject,
        'html' => $html,
        'text' => $text,
    ];
};
