-- ============================================================================
-- Migration 004: Manual UPI / Bank Transfer Subscription Payment & Admin Verification
-- Safe, idempotent migration compatible with MySQL 8.0+ & MariaDB 10.4+ (XAMPP).
-- ============================================================================

USE `dairymitra_db`;

-- ----------------------------------------------------------------------------
-- 1. payment_settings: Configurable UPI, Bank Details, Instructions & Gateway Toggles
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `upi_id` VARCHAR(120) NOT NULL DEFAULT 'dairymitra@upi',
    `upi_qr_path` VARCHAR(255) NULL DEFAULT NULL,
    `account_holder_name` VARCHAR(150) NOT NULL DEFAULT 'DairyMitra Pvt Ltd',
    `bank_name` VARCHAR(100) NOT NULL DEFAULT 'State Bank of India',
    `account_number` VARCHAR(50) NOT NULL DEFAULT '123456789012',
    `ifsc_code` VARCHAR(20) NOT NULL DEFAULT 'SBIN0001234',
    `payment_instructions` TEXT NULL DEFAULT NULL,
    `upi_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `bank_transfer_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `razorpay_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_payment_settings_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed initial default payment configuration if table is empty
INSERT INTO `payment_settings` (
    `id`, `upi_id`, `account_holder_name`, `bank_name`, `account_number`, `ifsc_code`, `payment_instructions`, `upi_enabled`, `bank_transfer_enabled`, `razorpay_enabled`
) VALUES (
    1,
    'dairymitra@upi',
    'DairyMitra Pvt Ltd',
    'State Bank of India',
    '123456789012',
    'SBIN0001234',
    'Pay using any UPI app (Google Pay, PhonePe, Paytm, BHIM) by scanning the QR code or using the UPI ID. For Bank Transfer, use IMPS or NEFT. After paying, upload the transaction screenshot and enter the 12-digit UTR/reference number.',
    1,
    1,
    1
) ON DUPLICATE KEY UPDATE `id` = `id`;

-- ----------------------------------------------------------------------------
-- 2. manual_payment_requests: Farmer payment submissions awaiting admin review
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `manual_payment_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `request_uuid` VARCHAR(64) NOT NULL,
    `farmer_id` BIGINT UNSIGNED NOT NULL,
    `plan_id` INT UNSIGNED NOT NULL,
    `payment_method` ENUM('upi', 'bank_transfer') NOT NULL DEFAULT 'upi',
    `expected_amount` DECIMAL(10,2) NOT NULL,
    `submitted_amount` DECIMAL(10,2) NOT NULL,
    `utr_number` VARCHAR(60) NOT NULL,
    `detected_utr_number` VARCHAR(60) NULL DEFAULT NULL,
    `utr_comparison_status` ENUM('matched', 'mismatched', 'not_detected', 'ocr_unavailable') NOT NULL DEFAULT 'ocr_unavailable',
    `ocr_raw_text` TEXT NULL DEFAULT NULL,
    `screenshot_path` VARCHAR(255) NOT NULL,
    `screenshot_mime` VARCHAR(50) NOT NULL,
    `screenshot_size` INT UNSIGNED NOT NULL,
    `verification_status` ENUM('pending_review', 'approved', 'rejected') NOT NULL DEFAULT 'pending_review',
    `rejection_reason` TEXT NULL DEFAULT NULL,
    `admin_notes` TEXT NULL DEFAULT NULL,
    `reviewed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_manual_pay_uuid` (`request_uuid`),
    UNIQUE KEY `uq_manual_pay_utr` (`utr_number`),
    KEY `idx_manual_pay_farmer` (`farmer_id`),
    KEY `idx_manual_pay_plan` (`plan_id`),
    KEY `idx_manual_pay_status` (`verification_status`),
    KEY `idx_manual_pay_ocr_status` (`utr_comparison_status`),
    CONSTRAINT `fk_manual_pay_farmer`
        FOREIGN KEY (`farmer_id`) REFERENCES `farmers` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_manual_pay_plan`
        FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_manual_pay_reviewer`
        FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
