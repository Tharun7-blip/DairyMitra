-- ============================================================================
-- Migration 003: Separate Farmer Demo & Admin Demo Authentication Support
-- Safe, idempotent migration compatible with MySQL 8.0+ & MariaDB 10.4+ (XAMPP).
-- ============================================================================

USE `dairymitra_db`;

-- 1. Distinguish farmer vs admin demo scope at the token level
ALTER TABLE `auth_tokens`
    ADD COLUMN IF NOT EXISTS `demo_scope` ENUM('none', 'farmer', 'admin')
        NOT NULL DEFAULT 'none' AFTER `is_demo`;

UPDATE `auth_tokens`
SET `demo_scope` = 'farmer'
WHERE `is_demo` = 1 AND `demo_scope` = 'none';

CREATE INDEX IF NOT EXISTS `idx_auth_tokens_demo_scope` ON `auth_tokens` (`demo_scope`);

-- 2. Track demo scope in demo_sessions audit log
ALTER TABLE `demo_sessions`
    ADD COLUMN IF NOT EXISTS `demo_scope` ENUM('farmer', 'admin')
        NOT NULL DEFAULT 'farmer' AFTER `user_id`;

CREATE INDEX IF NOT EXISTS `idx_demo_sessions_scope` ON `demo_sessions` (`demo_scope`);

-- 3. Add separate Admin Demo Login toggle setting (Farmer Demo remains `demo_login_enabled`)
INSERT INTO `system_settings` (`setting_key`, `setting_value`)
VALUES ('admin_demo_login_enabled', '1')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;
