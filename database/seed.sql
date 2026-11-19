-- ============================================================================
-- DairyMitra - Initial Reference Seed Data
-- Note: No hardcoded user passwords or production secrets are included here.
-- To create the initial administrator account securely, run:
--   php backend/cli/create_admin.php
-- ============================================================================

USE `dairymitra_db`;

INSERT INTO `subscription_plans`
    (`code`, `name`, `description`, `price_inr`, `duration_days`, `is_premium`, `features_json`, `is_active`)
VALUES
    (
        'free',
        'Free Plan',
        'Essential dairy management tools free forever for all Indian dairy farmers.',
        0.00,
        36500,
        0,
        '["Unlimited milk records","Free manual milk slip entry","Expense tracking & reports","CSV report exports","Offline mobile entry & sync","Basic notifications"]',
        1
    ),
    (
        'premium_monthly',
        'Premium Monthly',
        'Unlock automated OCR milk slip scanning with verification and priority features.',
        149.00,
        30,
        1,
        '["Everything in Free Plan","OCR milk slip scanning (camera & gallery)","Automatic fat/SNF/quantity/rate extraction","Slip image archiving","Expiry & renewal reminders"]',
        1
    ),
    (
        'premium_yearly',
        'Premium Yearly',
        'Full year of Premium OCR milk slip scanning with 2 months savings.',
        1499.00,
        365,
        1,
        '["Everything in Free Plan","OCR milk slip scanning (camera & gallery)","Automatic fat/SNF/quantity/rate extraction","Slip image archiving","Expiry & renewal reminders","Annual savings"]',
        1
    )
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `price_inr` = VALUES(`price_inr`),
    `duration_days` = VALUES(`duration_days`),
    `is_premium` = VALUES(`is_premium`),
    `features_json` = VALUES(`features_json`),
    `is_active` = VALUES(`is_active`);
