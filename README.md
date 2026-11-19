# DairyMitra — Complete Dairy Management Platform

[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B-blue.svg)](https://www.php.net/)
[![Database](https://img.shields.io/badge/Database-MySQL%20%2F%20MariaDB-orange.svg)](https://www.mysql.com/)
[![Mobile](https://img.shields.io/badge/Mobile-React%20Native%20%7C%20Expo-green.svg)](https://expo.dev/)
[![Tests](https://img.shields.io/badge/Automated%20Tests-13%2F13%20Suites%20PASS%20(100%25)-brightgreen.svg)](docs/TESTING_REPORT.md)
[![License](https://img.shields.io/badge/License-Proprietary%20%2F%20Commercial-lightgrey.svg)](LICENSE)

**DairyMitra** is a production-grade, full-stack dairy management platform engineered specifically for Indian dairy farmers and cooperative societies. It modernizes daily milk recordkeeping by combining a responsive HTML5/Vanilla JS web application, a native-feel React Native Android mobile app (Expo SDK 52), a secure administrator governance console, and a high-performance PHP 8.2+ REST API backed by MySQL / MariaDB.

---

## 1. Project Overview & Main Objectives

Indian dairy farmers deliver milk twice daily (morning and evening sessions) to dairy cooperative societies and private collection centers. Milk earnings fluctuate daily based on Litres, Fat %, and Solids-Not-Fat (SNF) % payout formulas. Farmers also incur recurring operational expenses for cattle feed, veterinary care, medicine, and labour.

Relying on paper diaries and thermal receipts leads to calculation errors, misplaced slips, and zero visibility into monthly net profit.

### Main Objectives
1. **Digitize Milk Collection**: Provide a seamless interface for daily morning and evening milk collection entries with automatic earnings calculation.
2. **Eliminate Paper & Slips**: Offer **100% Free Manual Milk Slip Entry** for every farmer, alongside **Premium OCR Milk Slip Scanning**.
3. **Financial Transparency**: Provide real-time analytics in **Indian Rupees (₹)** and **Litres (L)** tracking daily income, expenses, and net monthly profit.
4. **Strict Dual-Portal Authentication**: Ensure complete isolation between the **Farmer Portal** and the **Admin Portal**, allowing cross-role phone numbers while preventing cross-portal unauthorized access.
5. **Secure Manual Subscription Payments**: Enable farmers to purchase Premium via UPI QR codes, UPI IDs, or direct bank transfer, backed by an admin verification queue.
6. **Zero-Friction Evaluation**: Provide dedicated, isolated **Read-Only Demo environments** for both farmers and platform administrators without exposing live production data.

---

## 2. Technology Stack

| Layer | Approved Technologies | Rationale / Highlights |
|---|---|---|
| **Website & Admin UI** | HTML5, CSS3, Vanilla JavaScript (ES6+) | Lightweight, zero build-step dependencies, high performance on rural/low-spec devices |
| **Android Mobile App** | React Native, JavaScript, Expo SDK 52 | Native mobile experience, offline SQLite/AsyncStorage, NetInfo auto-sync |
| **Backend REST API** | PHP 8.2+, Native PDO Prepared Statements | Fast execution, strict types (`declare(strict_types=1)`), MVC architecture |
| **Database** | MySQL 8.0+ / MariaDB 10.4+ (XAMPP InnoDB) | 18 normalized tables, strict composite unique constraints, foreign keys with `ON DELETE CASCADE` |
| **Email Delivery** | PHPMailer via Google SMTP | Responsive HTML + plain-text OTP delivery with Google App Password |
| **Web Server** | Apache 2.4 with `mod_rewrite` & `.htaccess` | Complete directory hardening: `.env` and `database/` blocked with HTTP 403 |

---

## 3. Platform Architecture & Portals

### 🌾 Farmer Portal (`web/`)
- **Consolidated Milk Records**:
  - **Option 1: Manual Milk Slip Entry (FREE Forever)**: Date, Session (Morning/Evening), Quantity in Litres, Rate per Litre, Fat %, SNF %, Notes, and real-time total ₹ calculation.
  - **Option 2: Scan Milk Slip (OCR - Premium Only)**: Upload or capture milk slip image, automated parameter extraction, verification/editing interface, and receipt storage. Free users receive friendly upgrade guidance.
- **Expense Tracking**: Categorized tracking across Cattle Feed, Veterinary, Medicine, Labour, Transportation, Equipment, and Other in Indian Rupees (₹).
- **Reports & Analytics**: Daily, weekly, monthly session summaries, expense distributions, net profit calculations, and authenticated CSV exports with UTF-8 BOM.
- **Subscription Management**: View plan status (Free vs. Premium Monthly ₹149 / Premium Yearly ₹1,499), pay via UPI QR code or bank transfer, and upload payment receipts with UTR reference.
- **Account Security**: Multi-factor authentication via 6-digit salted HMAC-SHA256 hashed OTPs (5-minute expiry, 60s cooldown, 5-attempt lockout).

### 🛡️ Admin Portal (`web/admin/`)
- **Platform Analytics**: Total farmers, verified accounts, active Premium subscriptions, verified revenue, and aggregate milk volume statistics.
- **Farmer Directory**: Search, filter, view dairy profiles, and suspend/activate accounts with immediate session revocation.
- **Manual Payment Verification Queue**: Review farmer-submitted UPI/Bank Transfer receipts, compare submitted UTR against OCR detected UTR, view zoomable payment screenshots, and approve/reject with automated notifications.
- **Payment Settings & QR Management**: Real admin configuration of receiving UPI ID, UPI QR code image, bank account details (account holder, bank name, account number, IFSC), and instructions.
- **Demo Access Control**: Independent runtime toggles to enable or disable public Farmer Demo or Admin Demo access.

---

## 4. Dual-Portal Authentication System

DairyMitra implements strictly separated authentication for the **Farmer Portal** and the **Admin Portal**:

```
                       ┌───────────────────────────────┐
                       │   DairyMitra Login Switcher   │
                       └──────────────┬────────────────┘
                                      │
              ┌───────────────────────┴───────────────────────┐
              ▼                                               ▼
   🌾 Farmer Portal Login                          🛡️ Admin Portal Login
   Endpoint: /api/v1/auth/farmer/login             Endpoint: /api/v1/admin/login
   Role Filter: role = 'farmer'                    Role Filter: role = 'admin'
              │                                               │
              ▼                                               ▼
   Queries Farmer Accounts Only                    Queries Admin Accounts Only
   Never checks Admin accounts                     Never checks Farmer accounts
              │                                               │
              ▼                                               ▼
   Redirects to /web/dashboard.html                Redirects to /web/admin/dashboard.html
```

### Key Security Properties
1. **Shared Phone Number & Email Support**: An administrator and a farmer can share the identical 10-digit mobile number or email address with independent passwords.
2. **Database Integrity**: Enforced via composite unique constraints:
   ```sql
   UNIQUE KEY `uq_users_mobile_role` (`mobile`, `role`),
   UNIQUE KEY `uq_users_email_role` (`email`, `role`)
   ```
3. **Zero Cross-Portal Fallback**: Entering administrator credentials in the Farmer Portal fails with `HTTP 401 Unauthorized` without checking the Admin table. Entering farmer credentials in the Admin Portal fails with `HTTP 401 Unauthorized`.
4. **Server-Side Role Verification**: Backend middleware (`AdminMiddleware`) inspects the JWT payload and verifies active database records. A farmer token attempting to call `/api/v1/admin/*` receives `HTTP 403 Forbidden`.
5. **Session Isolation**: Logging out from one portal invalidates only that session token in `auth_tokens`. Direct URL access to `web/admin/dashboard.html` without administrator privileges automatically redirects to `web/login.html?portal=admin`.

---

## 5. Read-Only Demo System

DairyMitra includes isolated public demo experiences allowing visitors to test features safely without modifying live records:

- **Explore DairyMitra (Demo Farmer)**:
  - Accessible via "Continue as Demo Farmer" on the login page.
  - Explores the farmer dashboard with pre-populated sample milk collection data.
  - Mutations (saving slips, adding expenses, upgrading plans) are safely intercepted with friendly read-only notifications (`DemoReadOnlyMiddleware` returns `HTTP 403`).
- **Explore DairyMitra Admin (Demo Admin)**:
  - Accessible via "Explore Admin Demo" on the admin login page.
  - Views simulated platform analytics, sample verification queues, and reports.
  - Real farmer personally identifiable information (PII) is completely isolated and never exposed.
  - Real administrative mutations and farmer data queries are rejected with `HTTP 403`.
- **Zero Exposed Credentials**: Demo logins generate temporary, expiring sessions directly via secure backend endpoints (`POST /api/v1/auth/demo-login` and `POST /api/v1/admin/demo-login`). No passwords or secrets are ever hardcoded in client HTML/JS files.

---

## 6. Installation & Local Development Setup

### Prerequisites
- **XAMPP** for Windows (PHP 8.2+, Apache 2.4, MariaDB / MySQL 8.0)
- **Git for Windows**
- **Node.js 18+** & npm (only required for React Native / Expo mobile app development)

### Step 1: Clone Repository
```powershell
cd C:\xampp\htdocs
git clone <repository_url> DairyMitra
cd DairyMitra
```

### Step 2: Database Initialization
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Import the schema and seed data into MySQL:
```powershell
& "C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS dairymitra_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
& "C:\xampp\mysql\bin\mysql.exe" -u root dairymitra_db < database\schema.sql
& "C:\xampp\mysql\bin\mysql.exe" -u root dairymitra_db < database\seed.sql
```

### Step 3: Backend Environment Configuration
1. Copy the example configuration:
```powershell
Copy-Item backend\.env.example backend\.env
```
2. Update `backend/.env` with your local settings (database credentials, application secret key, and SMTP details).

### Step 4: Install Dependencies & Seed Accounts
```powershell
# Install backend dependencies via bundled Composer
& "C:\xampp\php\php.exe" -d extension=zip backend\composer.phar install --working-dir=backend

# Seed demo accounts
& "C:\xampp\php\php.exe" backend\cli\seed_demo.php

# Create or verify administrator account
& "C:\xampp\php\php.exe" backend\cli\create_admin.php --name="Administrator" --mobile="7892183541" --email="admin@example.com" --password="your_secure_password"
```

### Step 5: Email OTP Configuration
To enable email OTP delivery for farmer registration and password recovery:
1. Enable 2-Step Verification in your Google Account.
2. Generate a 16-character **Google App Password**.
3. In `backend/.env`, configure:
   ```env
   SMTP_HOST=smtp.gmail.com
   SMTP_PORT=587
   SMTP_USERNAME=your_email@gmail.com
   SMTP_PASSWORD=your_16_char_app_password
   SMTP_ENCRYPTION=tls
   MAIL_FROM_ADDRESS=your_email@gmail.com
   MAIL_FROM_NAME="DairyMitra"
   ```

### Step 6: Android Mobile App Setup (Optional)
```powershell
cd C:\xampp\htdocs\DairyMitra\mobile
npm install
npx expo start
```
*Note: When testing on a physical Android device, set your development PC's Wi-Fi LAN IPv4 address (e.g. `http://192.168.1.x/DairyMitra/backend/public/api/v1`) in `mobile/src/constants/config.js`.*

---

## 7. Important Local URLs

| Section | Local URL |
|---|---|
| **Website Landing Page** | `http://localhost/DairyMitra/web/` |
| **Farmer Login & Dual Portal Switcher** | `http://localhost/DairyMitra/web/login.html` |
| **Farmer Dashboard** | `http://localhost/DairyMitra/web/dashboard.html` |
| **Milk Records (Consolidated)** | `http://localhost/DairyMitra/web/milk-records.html` |
| **Expenses Management** | `http://localhost/DairyMitra/web/expenses.html` |
| **Subscriptions & UPI Payment** | `http://localhost/DairyMitra/web/subscription.html` |
| **Admin Portal Login** | `http://localhost/DairyMitra/web/admin/login.html` |
| **Admin Dashboard** | `http://localhost/DairyMitra/web/admin/dashboard.html` |
| **Admin Verification Queue** | `http://localhost/DairyMitra/web/admin/subscriptions.html` |
| **Admin Demo Console** | `http://localhost/DairyMitra/web/admin/demo-dashboard.html` |
| **API Health Check** | `http://localhost/DairyMitra/backend/public/api/v1/health` |

---

## 8. Quality Assurance & Regression Testing

DairyMitra features an automated test runner comprising 13 test suites and over 230 assertions with a **100% pass rate**:

```powershell
& "C:\xampp\php\php.exe" backend\tests\run_all.php
```

```text
=== DAIRYMITRA MASTER TEST SUITE RUNNER ===
[+] PASS: dual_demo_login_test.php -> 9 passed, 0 failed.
[+] PASS: manual_payment_system_test.php -> 29 passed, 0 failed.
[+] PASS: milk_consolidation_and_functional_fixes_test.php -> 11 passed, 0 failed.
[+] PASS: phase1_foundation_test.php -> 11 passed, 0 failed.
[+] PASS: phase2_auth_and_profile_test.php -> 16 passed, 0 failed.
[+] PASS: phase2_otp_and_mail_test.php -> 19 passed, 0 failed.
[+] PASS: phase3_email_otp_and_recovery_test.php -> 15 passed, 0 failed.
[+] PASS: phase4_demo_login_and_readonly_test.php -> 11 passed, 0 failed.
[+] PASS: phase5_website_api_integration_test.php -> 12 passed, 0 failed.
[+] PASS: phase6_mobile_contract_test.php -> 8 passed, 0 failed.
[+] PASS: phase7_admin_and_security_audit_test.php -> 9 passed, 0 failed.
[+] PASS: phase8_e2e_browser_and_qa_test.php -> 72 passed, 0 failed.
[+] PASS: portal_separation_9_cases_test.php -> 9 passed, 0 failed.
===========================================
Suites: 13/13 passed (100% PASS RATE).
```

---

## 9. Security Architecture

- **100% Prepared Statements**: Native PDO prepared queries (`PDO::ATTR_EMULATE_PREPARES = false`) eliminate SQL injection.
- **Salted Bcrypt Password Hashing**: Passwords stored via `password_hash()` using Bcrypt cost factor 10.
- **SHA-256 Hashed Bearer Tokens**: Session tokens stored strictly as SHA-256 hashes in `auth_tokens`.
- **Salted HMAC-SHA256 Hashed OTPs**: 6-digit OTPs with 5-minute expiry, 60s cooldown, and 5-attempt lockout.
- **Strict Role & Tenant Isolation**: Farmers can only access and query their own records. Cross-tenant access is rejected with `HTTP 404` or `403`.
- **Sensitive Log Redaction**: Passwords, tokens, OTPs, and secrets are automatically redacted before writing to log files.
- **Hardened Web Server**: Direct web access to `.env`, `database/`, and backend source code is blocked with `HTTP 403 Forbidden`. Upload directories block PHP execution.

---

## 10. Future Scope & Roadmap

1. **IoT Lactometer & Weighing Scale Integration**: Direct Bluetooth/USB pairing with digital milk fat testers and electronic scales for instantaneous collection logging.
2. **Multilingual Regional Voice Input**: Voice-assisted slip recording in Marathi, Hindi, Kannada, Tamil, Telugu, and Gujarati.
3. **Automated Society ERP Synchronization**: Direct synchronization with cooperative society ERPs (AMCS, NDDB, Prompt, Stellapps).
4. **WhatsApp & SMS Collection Alerts**: Automated post-milking SMS and WhatsApp receipts sent to farmers detailing shift litres, fat, SNF, and payout credit.
5. **Feed & Breed Lifecycle Management**: Cattle breeding schedules, artificial insemination tracking, vaccination reminders, and lactation curves.

---

## 11. Documentation Index

- [Comprehensive Project & Architecture Documentation](docs/PROJECT_DOCUMENTATION.md)
- [Installation & Setup Guide (Windows 11 + XAMPP + Mobile Expo)](docs/INSTALLATION_GUIDE.md)
- [REST API Reference (`/api/v1`)](docs/API_DOCUMENTATION.md)
- [Database Schema & Data Dictionary](docs/DATABASE_DOCUMENTATION.md)
- [Security Architecture & Production Hardening Checklist](docs/SECURITY.md)
- [Quality Assurance & E2E Testing Report](docs/TESTING_REPORT.md)

---

## 12. License

Copyright (c) 2026 DairyMitra. All rights reserved.

DairyMitra is proprietary software developed for Indian dairy farmers and agricultural cooperatives. Unauthorized copying, distribution, or commercial deployment is strictly prohibited without written consent from the copyright holder. See [LICENSE](LICENSE) for full details.
