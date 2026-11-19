-- ============================================================================
-- Migration 002: Email OTP Verification & Read-Only Demo Login Support
-- Safe, idempotent migration adapting existing DairyMitra tables.
-- Compatible with MySQL 8.0+ and MariaDB 10.4+ (XAMPP).
-- ============================================================================

USE `dairymitra_db`;

-- ----------------------------------------------------------------------------
-- 1. Adapt `users` table (without duplicating existing `email` or `status`)
-- ----------------------------------------------------------------------------
ALTER TABLE `users`
    MODIFY COLUMN `status` ENUM('pending_verification', 'active', 'inactive', 'suspended')
        NOT NULL DEFAULT 'pending_verification';

-- Add email verification, pending email change, and demo account flags
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `email_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `email`,
    ADD COLUMN IF NOT EXISTS `email_verified_at` DATETIME NULL DEFAULT NULL AFTER `email_verified`,
    ADD COLUMN IF NOT EXISTS `pending_email` VARCHAR(150) NULL DEFAULT NULL AFTER `email_verified_at`,
    ADD COLUMN IF NOT EXISTS `is_demo` TINYINT(1) NOT NULL DEFAULT 0 AFTER `role`;

-- Preserve any pre-existing active admin accounts as email_verified
UPDATE `users`
SET `email_verified` = 1, `email_verified_at` = COALESCE(`email_verified_at`, NOW())
WHERE `role` = 'admin' AND `status` = 'active' AND `email_verified` = 0;

-- Indexes on new user columns
CREATE INDEX IF NOT EXISTS `idx_users_is_demo` ON `users` (`is_demo`);
CREATE INDEX IF NOT EXISTS `idx_users_pending_email` ON `users` (`pending_email`);

-- ----------------------------------------------------------------------------
-- 2. Adapt `auth_tokens` table to distinguish demo tokens cleanly
-- ----------------------------------------------------------------------------
ALTER TABLE `auth_tokens`
    ADD COLUMN IF NOT EXISTS `is_demo` TINYINT(1) NOT NULL DEFAULT 0 AFTER `client_type`;

CREATE INDEX IF NOT EXISTS `idx_auth_tokens_is_demo` ON `auth_tokens` (`is_demo`);

-- ----------------------------------------------------------------------------
-- 3. Create `email_otps` table (stores hashed OTPs only, never plaintext)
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
-- 4. Create `password_reset_tokens` table (short-lived single-use reset proof)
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
-- 5. Create `demo_sessions` table (audit & tracking of demo sessions)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `demo_sessions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `auth_token_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `client_type` ENUM('web', 'mobile', 'api') NOT NULL DEFAULT 'web',
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_demo_sessions_expiry` (`expires_at`),
    KEY `idx_demo_sessions_user` (`user_id`),
    CONSTRAINT `fk_demo_sessions_token`
        FOREIGN KEY (`auth_token_id`) REFERENCES `auth_tokens` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_demo_sessions_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Create `system_settings` table (dynamic admin toggle for demo login, etc.)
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

INSERT INTO `system_settings` (`setting_key`, `setting_value`)
VALUES ('demo_login_enabled', '1')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;
