-- ============================================================================
-- DairyMitra - Complete MySQL Database Schema
-- Database: dairymitra_db
-- Compatible with MySQL 8.0+ and MariaDB 10.4+ (XAMPP)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+05:30';
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `dairymitra_db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `dairymitra_db`;

-- ----------------------------------------------------------------------------
-- 1. users: Core user accounts for farmers and administrators
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(120) NOT NULL,
    `mobile` VARCHAR(15) NOT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `email_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `email_verified_at` DATETIME NULL DEFAULT NULL,
    `pending_email` VARCHAR(150) NULL DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('farmer', 'admin') NOT NULL DEFAULT 'farmer',
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `status` ENUM('pending_verification', 'active', 'inactive', 'suspended') NOT NULL DEFAULT 'pending_verification',
    `profile_image` VARCHAR(255) NULL DEFAULT NULL,
    `last_login_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_mobile_role` (`mobile`, `role`),
    UNIQUE KEY `uq_users_email_role` (`email`, `role`),
    KEY `idx_users_role_status` (`role`, `status`),
    KEY `idx_users_is_demo` (`is_demo`),
    KEY `idx_users_pending_email` (`pending_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. auth_tokens: Secure expiring bearer tokens (stored as SHA-256 hashes)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `auth_tokens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `device_name` VARCHAR(100) NULL DEFAULT NULL,
    `client_type` ENUM('web', 'mobile', 'api') NOT NULL DEFAULT 'web',
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `demo_scope` ENUM('none', 'farmer', 'admin') NOT NULL DEFAULT 'none',
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `expires_at` DATETIME NOT NULL,
    `revoked_at` DATETIME NULL DEFAULT NULL,
    `last_used_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_auth_tokens_hash` (`token_hash`),
    KEY `idx_auth_tokens_user_active` (`user_id`, `revoked_at`, `expires_at`),
    KEY `idx_auth_tokens_is_demo` (`is_demo`),
    KEY `idx_auth_tokens_demo_scope` (`demo_scope`),
    CONSTRAINT `fk_auth_tokens_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. rate_limits: Persistent authentication and sensitive endpoint throttling
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rate_limits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `rate_key` VARCHAR(191) NOT NULL,
    `attempts` INT UNSIGNED NOT NULL DEFAULT 1,
    `window_start` DATETIME NOT NULL,
    `blocked_until` DATETIME NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_rate_limits_key` (`rate_key`),
    KEY `idx_rate_limits_blocked` (`blocked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. farmers: Farmer-specific dairy profile linked 1:1 with users
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `farmers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `farmer_code` VARCHAR(32) NOT NULL,
    `village` VARCHAR(120) NULL DEFAULT NULL,
    `taluka` VARCHAR(120) NULL DEFAULT NULL,
    `district` VARCHAR(120) NULL DEFAULT NULL,
    `state` VARCHAR(100) NULL DEFAULT NULL,
    `pincode` VARCHAR(10) NULL DEFAULT NULL,
    `dairy_name` VARCHAR(150) NULL DEFAULT NULL,
    `cow_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `buffalo_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `default_rate_per_litre` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    `preferred_language` VARCHAR(10) NOT NULL DEFAULT 'en',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_farmers_user_id` (`user_id`),
    UNIQUE KEY `uq_farmers_code` (`farmer_code`),
    KEY `idx_farmers_location` (`state`, `district`, `village`),
    CONSTRAINT `fk_farmers_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. milk_records: Morning/Evening milk collection records
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `milk_records` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `farmer_id` BIGINT UNSIGNED NOT NULL,
    `record_date` DATE NOT NULL,
    `session` ENUM('morning', 'evening') NOT NULL,
    `quantity_litres` DECIMAL(10,2) NOT NULL,
    `fat_percentage` DECIMAL(5,2) NULL DEFAULT NULL,
    `snf_percentage` DECIMAL(5,2) NULL DEFAULT NULL,
    `rate_per_litre` DECIMAL(10,2) NOT NULL,
    `total_amount` DECIMAL(12,2) NOT NULL,
    `source` ENUM('direct', 'manual_slip', 'ocr_slip') NOT NULL DEFAULT 'direct',
    `notes` TEXT NULL DEFAULT NULL,
    `client_uuid` VARCHAR(64) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_milk_records_farmer_client_uuid` (`farmer_id`, `client_uuid`),
    KEY `idx_milk_records_farmer_date` (`farmer_id`, `record_date`),
    KEY `idx_milk_records_farmer_session_date` (`farmer_id`, `session`, `record_date`),
    KEY `idx_milk_records_date` (`record_date`),
    CONSTRAINT `fk_milk_records_farmer`
        FOREIGN KEY (`farmer_id`) REFERENCES `farmers` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. slips: Manual milk slips (FREE) and OCR scanned slips (PREMIUM)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `slips` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `farmer_id` BIGINT UNSIGNED NOT NULL,
    `milk_record_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `entry_type` ENUM('manual', 'ocr') NOT NULL DEFAULT 'manual',
    `slip_date` DATE NOT NULL,
    `session` ENUM('morning', 'evening') NOT NULL,
    `quantity_litres` DECIMAL(10,2) NOT NULL,
    `fat_percentage` DECIMAL(5,2) NULL DEFAULT NULL,
    `snf_percentage` DECIMAL(5,2) NULL DEFAULT NULL,
    `rate_per_litre` DECIMAL(10,2) NOT NULL,
    `total_amount` DECIMAL(12,2) NOT NULL,
    `notes` TEXT NULL DEFAULT NULL,
    `image_path` VARCHAR(255) NULL DEFAULT NULL,
    `ocr_raw_text` LONGTEXT NULL DEFAULT NULL,
    `ocr_extracted_json` LONGTEXT NULL DEFAULT NULL,
    `ocr_confidence` DECIMAL(5,2) NULL DEFAULT NULL,
    `verification_status` ENUM('verified', 'pending_review', 'failed') NOT NULL DEFAULT 'verified',
    `client_uuid` VARCHAR(64) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_slips_farmer_client_uuid` (`farmer_id`, `client_uuid`),
    KEY `idx_slips_farmer_date` (`farmer_id`, `slip_date`),
    KEY `idx_slips_farmer_type` (`farmer_id`, `entry_type`),
    KEY `idx_slips_milk_record` (`milk_record_id`),
    CONSTRAINT `fk_slips_farmer`
        FOREIGN KEY (`farmer_id`) REFERENCES `farmers` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_slips_milk_record`
        FOREIGN KEY (`milk_record_id`) REFERENCES `milk_records` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. expenses: Dairy farm expense tracking in INR
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `expenses` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `farmer_id` BIGINT UNSIGNED NOT NULL,
    `expense_date` DATE NOT NULL,
    `category` ENUM('cattle_feed', 'veterinary', 'medicine', 'labour', 'transportation', 'equipment', 'other') NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `description` TEXT NULL DEFAULT NULL,
    `payment_mode` ENUM('cash', 'upi', 'bank_transfer', 'other') NOT NULL DEFAULT 'cash',
    `client_uuid` VARCHAR(64) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_expenses_farmer_client_uuid` (`farmer_id`, `client_uuid`),
    KEY `idx_expenses_farmer_date` (`farmer_id`, `expense_date`),
    KEY `idx_expenses_farmer_category` (`farmer_id`, `category`),
    CONSTRAINT `fk_expenses_farmer`
        FOREIGN KEY (`farmer_id`) REFERENCES `farmers` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. subscription_plans: Free and Premium subscription tiers
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subscription_plans` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code` VARCHAR(50) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `description` TEXT NULL DEFAULT NULL,
    `price_inr` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `duration_days` INT UNSIGNED NOT NULL DEFAULT 30,
    `is_premium` TINYINT(1) NOT NULL DEFAULT 0,
    `features_json` LONGTEXT NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_subscription_plans_code` (`code`),
    KEY `idx_subscription_plans_active` (`is_active`, `is_premium`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. subscriptions: Farmer subscription records & expiry lifecycle
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subscriptions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `farmer_id` BIGINT UNSIGNED NOT NULL,
    `plan_id` INT UNSIGNED NOT NULL,
    `status` ENUM('active', 'expired', 'cancelled', 'pending') NOT NULL DEFAULT 'pending',
    `start_date` DATETIME NULL DEFAULT NULL,
    `expiry_date` DATETIME NULL DEFAULT NULL,
    `auto_renew` TINYINT(1) NOT NULL DEFAULT 0,
    `activated_by` ENUM('system', 'payment_callback', 'admin') NOT NULL DEFAULT 'system',
    `admin_notes` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_subscriptions_farmer_status_expiry` (`farmer_id`, `status`, `expiry_date`),
    KEY `idx_subscriptions_plan` (`plan_id`),
    CONSTRAINT `fk_subscriptions_farmer`
        FOREIGN KEY (`farmer_id`) REFERENCES `farmers` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_subscriptions_plan`
        FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. payments: Verified payment gateway orders & webhook callbacks
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `farmer_id` BIGINT UNSIGNED NOT NULL,
    `subscription_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `plan_id` INT UNSIGNED NOT NULL,
    `provider` VARCHAR(50) NOT NULL DEFAULT 'razorpay',
    `provider_order_id` VARCHAR(120) NOT NULL,
    `provider_payment_id` VARCHAR(120) NULL DEFAULT NULL,
    `provider_signature` VARCHAR(255) NULL DEFAULT NULL,
    `amount_inr` DECIMAL(10,2) NOT NULL,
    `currency` CHAR(3) NOT NULL DEFAULT 'INR',
    `status` ENUM('created', 'pending', 'verified', 'failed', 'refunded') NOT NULL DEFAULT 'created',
    `callback_payload` LONGTEXT NULL DEFAULT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_payments_provider_order_id` (`provider_order_id`),
    UNIQUE KEY `uq_payments_provider_payment_id` (`provider_payment_id`),
    KEY `idx_payments_farmer_status` (`farmer_id`, `status`),
    KEY `idx_payments_subscription` (`subscription_id`),
    KEY `idx_payments_plan` (`plan_id`),
    CONSTRAINT `fk_payments_farmer`
        FOREIGN KEY (`farmer_id`) REFERENCES `farmers` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_payments_subscription`
        FOREIGN KEY (`subscription_id`) REFERENCES `subscriptions` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_payments_plan`
        FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. notifications: Server-side user notifications
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `type` ENUM('milk_saved', 'subscription_expiry', 'sync_complete', 'account_update', 'payment', 'system') NOT NULL DEFAULT 'system',
    `title` VARCHAR(160) NOT NULL,
    `message` TEXT NOT NULL,
    `metadata_json` LONGTEXT NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_user_read_created` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. sync_logs: Offline mobile synchronization audit & duplicate tracking
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sync_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `farmer_id` BIGINT UNSIGNED NOT NULL,
    `device_id` VARCHAR(100) NULL DEFAULT NULL,
    `entity_type` ENUM('milk_record', 'manual_slip', 'expense') NOT NULL,
    `client_uuid` VARCHAR(64) NOT NULL,
    `server_record_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `action` ENUM('create', 'update', 'delete') NOT NULL DEFAULT 'create',
    `status` ENUM('synced', 'duplicate', 'conflict', 'failed') NOT NULL,
    `error_message` TEXT NULL DEFAULT NULL,
    `synced_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sync_logs_farmer_uuid` (`farmer_id`, `client_uuid`),
    KEY `idx_sync_logs_farmer_synced` (`farmer_id`, `synced_at`),
    CONSTRAINT `fk_sync_logs_farmer`
        FOREIGN KEY (`farmer_id`) REFERENCES `farmers` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. email_otps: Secure hashed 6-digit OTP verification records
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `email_otps` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `otp_hash` CHAR(64) NOT NULL,
    `purpose` ENUM('registration', 'password_reset', 'email_change') NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `invalidated_at` DATETIME NULL DEFAULT NULL,
    `verified_at` DATETIME NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_email_otps_lookup` (`user_id`, `purpose`, `verified_at`, `invalidated_at`, `expires_at`),
    KEY `idx_email_otps_email_purpose` (`email`, `purpose`, `created_at`),
    CONSTRAINT `fk_email_otps_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. password_reset_tokens: Single-use proof issued after OTP verification
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_password_reset_tokens_hash` (`token_hash`),
    KEY `idx_password_reset_tokens_user` (`user_id`, `used_at`, `expires_at`),
    CONSTRAINT `fk_password_reset_tokens_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. demo_sessions: Audit log of active read-only demo sessions
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `demo_sessions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `auth_token_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `demo_scope` ENUM('farmer', 'admin') NOT NULL DEFAULT 'farmer',
    `client_type` ENUM('web', 'mobile', 'api') NOT NULL DEFAULT 'web',
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_demo_sessions_expiry` (`expires_at`),
    KEY `idx_demo_sessions_user` (`user_id`),
    KEY `idx_demo_sessions_scope` (`demo_scope`),
    CONSTRAINT `fk_demo_sessions_token`
        FOREIGN KEY (`auth_token_id`) REFERENCES `auth_tokens` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_demo_sessions_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. system_settings: Dynamic runtime settings (e.g., demo_login_enabled)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_settings` (
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT NOT NULL,
    `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`),
    CONSTRAINT `fk_system_settings_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. payment_settings: Configurable UPI, Bank Details, Instructions & Gateway Toggles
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

-- ----------------------------------------------------------------------------
-- 18. manual_payment_requests: Farmer payment submissions awaiting admin review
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

SET FOREIGN_KEY_CHECKS = 1;
