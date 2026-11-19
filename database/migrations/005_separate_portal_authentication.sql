-- ============================================================================
-- DairyMitra Migration 005: Separate Admin and Farmer Portal Authentication
-- Allows identical mobile number and email address to exist independently
-- for both 'farmer' and 'admin' accounts without collision.
-- ============================================================================

USE `dairymitra_db`;

-- Update unique constraints on users table to be role-scoped
ALTER TABLE `users`
  DROP INDEX `uq_users_mobile`,
  DROP INDEX `uq_users_email`,
  ADD UNIQUE KEY `uq_users_mobile_role` (`mobile`, `role`),
  ADD UNIQUE KEY `uq_users_email_role` (`email`, `role`);
