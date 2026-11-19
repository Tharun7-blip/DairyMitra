# DairyMitra — Complete Database Documentation

**Document Version:** 1.0.0 (Phase 8 Final Quality Assurance)  
**Database Name:** `dairymitra_db`  
**Engine & Charset:** `InnoDB`, `utf8mb4`, `utf8mb4_unicode_ci`  
**Compatibility:** MySQL 8.0+ and MariaDB 10.4+ (XAMPP)  

---

## 1. Schema Files & Migration History

The database schema is organized into structured version-controlled SQL files:

| File | Purpose | Key Tables Affected |
|---|---|---|
| [database/schema.sql](../database/schema.sql) | Master baseline DDL schema definition | All 18 tables with primary keys, indexes, foreign keys |
| [database/seed.sql](../database/seed.sql) | Initial static seed data | `subscription_plans`, `expense_categories`, `system_settings` |
| [database/migrations/001_initial_schema.sql](../database/migrations/001_initial_schema.sql) | Phase 1 initial database structure | Core users, farmers, milk_records, expenses, slips |
| [database/migrations/002_email_otp_recovery.sql](../database/migrations/002_email_otp_recovery.sql) | Phase 2 & 3 authentication enhancement | `email_otps`, `password_reset_tokens`, `users.email_verified` |
| [database/migrations/003_demo_admin_support.sql](../database/migrations/003_demo_admin_support.sql) | Phase 4 demo isolation | `demo_sessions`, `auth_tokens.demo_scope` |
| [database/migrations/004_manual_payments.sql](../database/migrations/004_manual_payments.sql) | Phase 7 Manual UPI / Bank Transfer system | `payment_settings`, `manual_payment_requests` |

---

## 2. Entity Relationships Overview

```text
users (1) ─────────── (1) farmers
users (1) ─────────── (N) auth_tokens
users (1) ─────────── (N) email_otps
users (1) ─────────── (N) password_reset_tokens
users (1) ─────────── (N) notifications
users (1) ─────────── (N) manual_payment_requests (as reviewer)
farmers (1) ───────── (N) milk_records
farmers (1) ───────── (N) slips ◄─── (0..1) milk_records
farmers (1) ───────── (N) expenses
farmers (1) ───────── (N) subscriptions ◄─── (N) subscription_plans
farmers (1) ───────── (N) payments
farmers (1) ───────── (N) manual_payment_requests ◄─── (N) subscription_plans
farmers (1) ───────── (N) sync_logs
```

---

## 3. Complete Table Reference (18 Tables)

### 1. `users`
Master user authentication and profile table.
- **Columns**:
  - `id` (INT UNSIGNED AUTO_INCREMENT PK)
  - `full_name` (VARCHAR(100) NOT NULL)
  - `mobile` (VARCHAR(15) NOT NULL UNIQUE)
  - `email` (VARCHAR(191) NOT NULL UNIQUE)
  - `email_verified` (TINYINT(1) DEFAULT 0)
  - `email_verified_at` (DATETIME NULL)
  - `pending_email` (VARCHAR(191) NULL)
  - `password_hash` (VARCHAR(255) NOT NULL)
  - `role` (ENUM('farmer', 'admin') DEFAULT 'farmer')
  - `is_demo` (TINYINT(1) DEFAULT 0)
  - `status` (ENUM('pending_verification', 'active', 'inactive', 'suspended') DEFAULT 'pending_verification')
  - `profile_image` (VARCHAR(255) NULL)
  - `last_login_at` (DATETIME NULL)
  - `created_at` (DATETIME DEFAULT CURRENT_TIMESTAMP)
  - `updated_at` (DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)
- **Indexes**: `uq_users_mobile`, `uq_users_email`, `idx_users_role_status`, `idx_users_is_demo`.

### 2. `auth_tokens`
Cryptographically secure bearer token store (stores SHA-256 token hash only).
- **Columns**: `id`, `user_id` (FK → `users.id` CASCADE), `token_hash` (CHAR(64) UNIQUE), `device_name`, `client_type` ('web', 'mobile', 'api'), `demo_scope` ('farmer', 'admin', NULL), `is_demo` (TINYINT(1)), `ip_address`, `user_agent`, `expires_at`, `revoked_at`, `last_used_at`, `created_at`.
- **Indexes**: `uq_auth_tokens_hash`, `idx_auth_tokens_user_active`, `idx_auth_tokens_is_demo`.

### 3. `rate_limits`
Database-backed sliding window rate limiter.
- **Columns**: `id`, `rate_key` (VARCHAR(191) UNIQUE), `attempts` (INT DEFAULT 1), `window_start` (DATETIME), `blocked_until` (DATETIME NULL), `updated_at`.
- **Indexes**: `uq_rate_limits_key`, `idx_rate_limits_blocked`.

### 4. `farmers`
Farmer profile details linked 1:1 to `users`.
- **Columns**: `id`, `user_id` (FK → `users.id` CASCADE UNIQUE), `farmer_code` (VARCHAR(20) UNIQUE), `village`, `taluka`, `district`, `state`, `pincode`, `dairy_name`, `cow_count`, `buffalo_count`, `default_rate_per_litre`, `preferred_language`, `created_at`, `updated_at`.
- **Indexes**: `uq_farmers_user_id`, `uq_farmers_code`, `idx_farmers_location`.

### 5. `milk_records`
Core morning/evening milk collection records.
- **Columns**: `id`, `farmer_id` (FK → `farmers.id` CASCADE), `record_date` (DATE), `session` ('morning', 'evening'), `quantity_litres` (DECIMAL(8,2)), `fat_percentage` (DECIMAL(4,2) NULL), `snf_percentage` (DECIMAL(4,2) NULL), `rate_per_litre` (DECIMAL(8,2)), `total_amount` (DECIMAL(10,2)), `source` ('direct', 'manual_slip', 'ocr_slip'), `notes`, `client_uuid` (VARCHAR(36) NULL), `created_at`, `updated_at`.
- **Indexes**: `uq_milk_records_farmer_client_uuid`, `idx_milk_records_farmer_date`, `idx_milk_records_farmer_session_date`.

### 6. `slips`
Consolidated slip records for both Free Manual entry and Premium OCR scanning.
- **Columns**: `id`, `farmer_id` (FK → `farmers.id` CASCADE), `milk_record_id` (FK → `milk_records.id` SET NULL), `entry_type` ('manual', 'ocr'), `slip_date`, `session`, `quantity_litres`, `fat_percentage`, `snf_percentage`, `rate_per_litre`, `total_amount`, `notes`, `image_path`, `ocr_raw_text`, `ocr_extracted_json`, `ocr_confidence`, `verification_status` ('verified', 'pending_review', 'failed'), `client_uuid`, `created_at`, `updated_at`.
- **Indexes**: `uq_slips_farmer_client_uuid`, `idx_slips_farmer_date`, `idx_slips_farmer_type`.

### 7. `expenses`
Farmer operational farm expenses.
- **Columns**: `id`, `farmer_id` (FK → `farmers.id` CASCADE), `expense_date` (DATE), `category` ('cattle_feed', 'veterinary', 'medicine', 'labour', 'transportation', 'equipment', 'other'), `amount` (DECIMAL(10,2)), `description`, `payment_mode` ('cash', 'upi', 'bank_transfer', 'other'), `client_uuid`, `created_at`, `updated_at`.
- **Indexes**: `uq_expenses_farmer_client_uuid`, `idx_expenses_farmer_date`, `idx_expenses_farmer_category`.

### 8. `subscription_plans`
Seeded plan catalog.
- **Seeded Records**:
  - `free`: ₹0, duration 36500 days (perpetual free)
  - `premium_monthly`: ₹149, duration 30 days
  - `premium_yearly`: ₹1,499, duration 365 days
- **Columns**: `id`, `code` (VARCHAR(50) UNIQUE), `name`, `description`, `price_inr`, `duration_days`, `is_premium`, `features_json`, `is_active`, `created_at`, `updated_at`.

### 9. `subscriptions`
Farmer active and historical subscription periods.
- **Columns**: `id`, `farmer_id` (FK → `farmers.id` CASCADE), `plan_id` (FK → `subscription_plans.id`), `status` ('active', 'expired', 'cancelled', 'pending'), `start_date`, `expiry_date`, `auto_renew`, `activated_by` ('system', 'payment_callback', 'admin', 'manual_verification'), `admin_notes`, `created_at`, `updated_at`.
- **Indexes**: `idx_subscriptions_farmer_status_expiry`.

### 10. `payments`
Gateway transaction logs (Razorpay compatible).
- **Columns**: `id`, `farmer_id` (FK), `subscription_id` (FK SET NULL), `plan_id` (FK), `provider`, `provider_order_id` (UNIQUE), `provider_payment_id` (UNIQUE), `provider_signature`, `amount_inr`, `currency` ('INR'), `status` ('created', 'pending', 'verified', 'failed', 'refunded'), `callback_payload`, `verified_at`, `created_at`, `updated_at`.

### 11. `payment_settings`
Real Admin configurable UPI and Bank Transfer settings for subscription purchases.
- **Columns**:
  - `id` (INT UNSIGNED AUTO_INCREMENT PK)
  - `upi_id` (VARCHAR(100) NOT NULL DEFAULT 'dairymitra@upi')
  - `upi_qr_image` (VARCHAR(255) NULL)
  - `upi_enabled` (TINYINT(1) NOT NULL DEFAULT 1)
  - `account_holder_name` (VARCHAR(100) NOT NULL DEFAULT 'DairyMitra Pvt Ltd')
  - `bank_name` (VARCHAR(100) NOT NULL DEFAULT 'State Bank of India')
  - `account_number` (VARCHAR(50) NOT NULL DEFAULT '123456789012')
  - `ifsc_code` (VARCHAR(20) NOT NULL DEFAULT 'SBIN0001234')
  - `bank_transfer_enabled` (TINYINT(1) NOT NULL DEFAULT 1)
  - `payment_instructions` (TEXT NULL)
  - `updated_by` (INT UNSIGNED NULL FK → `users.id` SET NULL)
  - `created_at` (DATETIME DEFAULT CURRENT_TIMESTAMP)
  - `updated_at` (DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)

### 12. `manual_payment_requests`
Farmer-submitted UPI and Bank Transfer payment verification requests.
- **Columns**:
  - `id` (INT UNSIGNED AUTO_INCREMENT PK)
  - `request_uuid` (VARCHAR(36) NOT NULL UNIQUE)
  - `farmer_id` (INT UNSIGNED NOT NULL FK → `farmers.id` CASCADE)
  - `plan_id` (INT UNSIGNED NOT NULL FK → `subscription_plans.id`)
  - `amount` (DECIMAL(10,2) NOT NULL)
  - `payment_method` (ENUM('upi', 'bank_transfer') NOT NULL DEFAULT 'upi')
  - `utr_number` (VARCHAR(50) NOT NULL)
  - `screenshot_path` (VARCHAR(255) NOT NULL)
  - `ocr_detected_utr` (VARCHAR(50) NULL)
  - `ocr_match_status` (ENUM('matched', 'mismatched', 'manual_check', 'not_applicable') DEFAULT 'manual_check')
  - `ocr_extracted_text` (TEXT NULL)
  - `status` (ENUM('pending_review', 'approved', 'rejected') NOT NULL DEFAULT 'pending_review')
  - `admin_notes` (TEXT NULL)
  - `rejection_reason` (TEXT NULL)
  - `reviewed_by` (INT UNSIGNED NULL FK → `users.id` SET NULL)
  - `reviewed_at` (DATETIME NULL)
  - `activated_subscription_id` (INT UNSIGNED NULL FK → `subscriptions.id` SET NULL)
  - `created_at` (DATETIME DEFAULT CURRENT_TIMESTAMP)
  - `updated_at` (DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)
- **Indexes**: `uq_manual_payment_uuid`, `idx_mpr_farmer_status`, `idx_mpr_utr`, `idx_mpr_status_created`.

### 13. `notifications`
In-app notifications and broadcast system alerts.
- **Columns**: `id`, `user_id` (FK → `users.id` CASCADE), `type`, `title`, `message`, `metadata_json`, `is_read`, `read_at`, `created_at`, `updated_at`.

### 14. `sync_logs`
Offline mobile synchronization audit log.
- **Columns**: `id`, `farmer_id` (FK), `device_id`, `entity_type`, `client_uuid`, `server_record_id`, `action`, `status`, `error_message`, `synced_at`, `created_at`.

### 15. `email_otps`
Salted HMAC-SHA256 hashed 6-digit OTPs.
- **Columns**: `id`, `user_id` (FK → `users.id` CASCADE), `email`, `otp_hash` (CHAR(64)), `purpose` ('registration', 'password_reset', 'email_change'), `expires_at`, `attempts`, `max_attempts`, `invalidated_at`, `verified_at`, `ip_address`, `created_at`.
- **Indexes**: `idx_email_otps_lookup`, `idx_email_otps_email_purpose`.

### 16. `password_reset_tokens`
Single-use hashed password reset authorization tokens.
- **Columns**: `id`, `user_id` (FK → `users.id` CASCADE), `token_hash` (CHAR(64) UNIQUE), `expires_at`, `used_at`, `ip_address`, `created_at`.

### 17. `demo_sessions`
Audit log tracking read-only demo sessions (`farmer` and `admin`).
- **Columns**: `id`, `auth_token_id` (FK → `auth_tokens.id` CASCADE), `user_id` (FK → `users.id` CASCADE), `client_type`, `ip_address`, `user_agent`, `expires_at`, `created_at`.

### 18. `system_settings`
Runtime administrative platform configuration (e.g. `demo_login_enabled`).
- **Columns**: `setting_key` (VARCHAR(100) PK), `setting_value` (TEXT), `updated_by` (FK SET NULL), `updated_at`.
