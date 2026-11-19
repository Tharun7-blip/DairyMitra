# DairyMitra — Complete Dairy Management Platform

[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B-blue.svg)](https://www.php.net/)
[![Database](https://img.shields.io/badge/Database-MySQL%20%2F%20MariaDB-orange.svg)](https://www.mysql.com/)
[![Mobile](https://img.shields.io/badge/Mobile-React%20Native%20%7C%20Expo-green.svg)](https://expo.dev/)
[![Tests](https://img.shields.io/badge/Automated%20Tests-222%2F222%20PASS%20(100%25)-brightgreen.svg)](docs/TESTING_REPORT.md)
[![License](https://img.shields.io/badge/License-Proprietary%20%2F%20Commercial-lightgrey.svg)](#license)

**DairyMitra** is a production-grade, full-stack dairy management platform engineered specifically for Indian dairy farmers and cooperative societies. It eliminates paper notebooks and faded thermal slips by combining a responsive HTML5/Vanilla JS web application, a native-feel React Native Android mobile app (Expo SDK 52), a secure administrator governance console, and a unified PHP 8.2+ REST API backed by MySQL.

---

## The Problem DairyMitra Solves

Indian dairy farmers deliver milk twice daily (morning and evening sessions) to dairy cooperative societies and private collection centers. Milk earnings fluctuate daily based on Litres, Fat %, and Solids-Not-Fat (SNF) % payout formulas. Farmers also incur recurring expenses for cattle feed, veterinary care, medicine, and labour.

Relying on paper diaries and thermal receipts leads to calculation errors, misplaced slips, and zero visibility into monthly net profit.

**DairyMitra solves this with:**
- **Consolidated Milk Records**: A unified dashboard section with **100% Free Manual Milk Slip Entry** and **Premium OCR Slip Scanning**.
- **Real-Time Financial Analytics**: Automatic server-side calculations in **Indian Rupees (₹)** and **Litres (L)** showing daily income, expenses, and net profit.
- **Dual Read-Only Demo System**: Dedicated one-click demo environments for both **Demo Farmer** and **Demo Admin**, allowing visitors to test features without altering live records.
- **Manual UPI / Bank Transfer Payments**: Farmers can subscribe to Premium using UPI QR code or bank transfer, submitting transaction receipts for administrator verification.
- **Offline Mobile Recording**: Local caching with automatic synchronization and duplicate prevention (`client_uuid`).

---

## Core Features Matrix

### Farmer Platform (Website & Mobile)
- **Consolidated Milk Records**:
  - **Option 1: Manual Milk Slip Entry (FREE Forever)**: Date, Session (Morning/Evening), Quantity in Litres, Rate per Litre, Fat %, SNF %, Notes, and real-time total ₹ calculation.
  - **Option 2: Scan Milk Slip (OCR - Premium Only)**: Slip photo upload, OCR parameter extraction, review/edit screen, and cloud receipt archiving. Free users receive clear upgrade guidance.
- **Expense Tracking**: Categorized tracking across Cattle Feed, Veterinary, Medicine, Labour, Transportation, Equipment, and Other in Indian Rupees (₹).
- **Reports & CSV Export**: Daily, weekly, monthly session summaries, expense distributions, net profit calculations, and authenticated CSV exports with UTF-8 BOM.
- **Email OTP & Account Recovery**: Multi-factor authentication via 6-digit salted HMAC-SHA256 hashed OTPs (5-minute expiry, 60s cooldown, 5-attempt lockout).

### Administrator Console (`web/admin/`)
- **Platform Analytics**: Total farmers, verified accounts, active Premium subscriptions, verified revenue, and milk volume statistics.
- **Farmer Directory**: Search, filter, view dairy profiles, and suspend/activate accounts with immediate session revocation.
- **Manual Payment Verification Queue**: Review farmer-submitted UPI/Bank Transfer receipts, compare submitted UTR against OCR detected UTR, view zoomable payment screenshots, and approve/reject with automated notifications.
- **Payment Settings & QR Management**: Real admin configuration of receiving UPI ID, UPI QR code image, bank account details (account holder, bank name, account number, IFSC), and instructions.
- **Demo Access Control**: One-click runtime toggle to enable or disable public demo access.

---

## Technology Stack

| Layer | Approved Technologies | Rationale / Highlights |
|---|---|---|
| **Website & Admin UI** | HTML5, CSS3, Vanilla JavaScript (ES6+) | Lightweight, zero build-step dependencies, high performance on low-spec hardware |
| **Android Mobile App** | React Native, JavaScript, Expo SDK 52 | Native mobile experience, offline SQLite/AsyncStorage, NetInfo auto-sync |
| **Backend REST API** | PHP 8.2+, Native PDO Prepared Statements | Fast execution, strict types (`declare(strict_types=1)`), MVC architecture |
| **Database** | MySQL 8.0+ / MariaDB 10.4+ (XAMPP InnoDB) | 18 normalized tables, strict foreign keys with `ON DELETE CASCADE` |
| **Email Delivery** | PHPMailer via Google SMTP | Responsive HTML + plain-text OTP delivery with Google App Password |
| **Web Server** | Apache 2.4 with `mod_rewrite` & `.htaccess` | Complete directory hardening: `.env` and `database/` blocked with HTTP 403 |

---

## Project Architecture & Directory Layout

```text
DairyMitra/
├── backend/                       # PHP 8.2+ REST API
│   ├── cli/                       # CLI management tools (create_admin.php, seed_demo.php)
│   ├── config/                    # Application and database configuration
│   ├── controllers/               # Route request controllers
│   ├── core/                      # Router, Request, Response, Database, Auth, Validator
│   ├── helpers/                   # Security, response, and secure upload helpers
│   ├── middleware/                # Auth, Admin, Subscription, DemoReadOnly middlewares
│   ├── models/                    # Data models (User, Farmer, MilkRecord, ManualPaymentRequest, etc.)
│   ├── public/                    # Apache front controller (index.php, .htaccess, uploads/)
│   ├── routes/                    # Modular API route registries
│   ├── services/                  # Business logic (Auth, Otp, Mail, Milk, Payment, Admin)
│   ├── storage/logs/              # Redacted application error and security logs
│   ├── templates/emails/          # Responsive HTML email templates
│   └── tests/                     # 12 automated test suites (222 test assertions)
├── database/                      # Schema, seeds, and ordered migrations
│   ├── migrations/                # 001_initial, 002_otp, 003_demo_admin, 004_manual_payments
│   ├── schema.sql                 # Complete master 18-table DDL schema
│   └── seed.sql                   # Seed catalog (plans, categories, settings)
├── docs/                          # Comprehensive technical documentation
│   ├── API_DOCUMENTATION.md       # Complete REST API reference (/api/v1)
│   ├── DATABASE_DOCUMENTATION.md  # Schema, data dictionary, and foreign keys
│   ├── INSTALLATION_GUIDE.md      # Step-by-step Windows 11 + XAMPP guide
│   ├── PROJECT_DOCUMENTATION.md   # System architecture and workflows
│   ├── SECURITY.md                # Security review, controls, and hardening checklist
│   └── TESTING_REPORT.md          # Complete QA test audit report
├── mobile/                        # React Native Android Mobile App (Expo SDK 52)
│   ├── src/                       # Pure JavaScript screens, components, services, navigation
│   ├── app.json                   # Expo configuration and Android permissions
│   └── package.json               # Pure JS dependencies
└── web/                           # Responsive Web Application
    ├── assets/css/                # style.css, dashboard.css, forms.css, responsive.css
    ├── assets/js/                 # config.js, api.js, auth.js, milk.js, expenses.js, admin.js
    ├── admin/                     # Administrator portal (login, dashboard, subscriptions, etc.)
    └── *.html                     # 15 responsive farmer HTML5 pages
```

---

## Quick Setup Guide (Windows 11 + XAMPP)

For full installation details, see [docs/INSTALLATION_GUIDE.md](docs/INSTALLATION_GUIDE.md).

### 1. Database Initialization
```powershell
cd C:\xampp\htdocs\DairyMitra

# Import base schema and seeds
Get-Content -Raw database\schema.sql | & "C:\xampp\mysql\bin\mysql.exe" -u root
Get-Content -Raw database\seed.sql   | & "C:\xampp\mysql\bin\mysql.exe" -u root

# Apply migrations
Get-Content -Raw database\migrations\001_initial_schema.sql      | & "C:\xampp\mysql\bin\mysql.exe" -u root
Get-Content -Raw database\migrations\002_email_otp_recovery.sql  | & "C:\xampp\mysql\bin\mysql.exe" -u root
Get-Content -Raw database\migrations\003_demo_admin_support.sql  | & "C:\xampp\mysql\bin\mysql.exe" -u root
Get-Content -Raw database\migrations\004_manual_payments.sql     | & "C:\xampp\mysql\bin\mysql.exe" -u root
```

### 2. Backend & Dependencies Setup
```powershell
# Copy environment configuration
Copy-Item backend\.env.example backend\.env

# Install PHPMailer using bundled Composer (requires PHP zip extension)
& "C:\xampp\php\php.exe" -d extension=zip backend\composer.phar install --working-dir=backend

# Seed demo account and create real administrator
& "C:\xampp\php\php.exe" backend\cli\seed_demo.php
& "C:\xampp\php\php.exe" backend\cli\create_admin.php --name="Tharun S" --mobile="7892183541" --email="tharun6378@gmail.com" --password="your_password"
```

### 3. Local Web URLs
- **Farmer Portal**: `http://localhost/DairyMitra/web/`
- **Farmer Login**: `http://localhost/DairyMitra/web/login.html`
- **Consolidated Milk Records**: `http://localhost/DairyMitra/web/milk-records.html`
- **Subscriptions & Manual Payments**: `http://localhost/DairyMitra/web/subscription.html`
- **Admin Login**: `http://localhost/DairyMitra/web/admin/login.html`
- **Admin Verification Queue**: `http://localhost/DairyMitra/web/admin/subscriptions.html`
- **Demo Admin Console**: `http://localhost/DairyMitra/web/admin/demo-dashboard.html`
- **API Health Check**: `http://localhost/DairyMitra/backend/public/api/v1/health`

### 4. Android Mobile App (Expo)
```powershell
cd C:\xampp\htdocs\DairyMitra\mobile
npm install
npx expo start
```
*Note: When testing on a physical Android phone, configure your PC's Wi-Fi LAN IPv4 address (e.g. `192.168.1.x`) in `mobile/src/constants/config.js`.*

---

## Automated Test Suites & Quality Verification

DairyMitra includes 12 automated test suites verifying 222 test assertions with a **100% pass rate**:

```powershell
& "C:\xampp\php\php.exe" backend\tests\run_all.php
```

```text
=== DAIRYMITRA MASTER TEST SUITE RUNNER ===
[+] PASS: dual_demo_login_test.php -> Summary: 9 passed, 0 failed.
[+] PASS: manual_payment_system_test.php -> Summary: 29 passed, 0 failed.
[+] PASS: milk_consolidation_and_functional_fixes_test.php -> Summary: 11 passed, 0 failed.
[+] PASS: phase1_foundation_test.php -> Summary: 11 passed, 0 failed.
[+] PASS: phase2_auth_and_profile_test.php -> Summary: 16 passed, 0 failed.
[+] PASS: phase2_otp_and_mail_test.php -> Summary: 19 passed, 0 failed.
[+] PASS: phase3_email_otp_and_recovery_test.php -> Summary: 15 passed, 0 failed.
[+] PASS: phase4_demo_login_and_readonly_test.php -> Summary: 11 passed, 0 failed.
[+] PASS: phase5_website_api_integration_test.php -> Summary: 12 passed, 0 failed.
[+] PASS: phase6_mobile_contract_test.php -> Summary: 8 passed, 0 failed.
[+] PASS: phase7_admin_and_security_audit_test.php -> Summary: 9 passed, 0 failed.
[+] PASS: phase8_e2e_browser_and_qa_test.php -> Summary: 72 passed, 0 failed.
===========================================
Suites: 12/12 passed.
```

For the comprehensive QA report and breakdown across Tests A through J, see [docs/TESTING_REPORT.md](docs/TESTING_REPORT.md).

---

## Security Architecture

- **100% Prepared Statements**: Native PDO prepared queries (`PDO::ATTR_EMULATE_PREPARES = false`) eliminate SQL injection.
- **Bcrypt Password Storage**: Salted Bcrypt password hashing (`password_hash()` with cost factor 10).
- **Hashed Bearer Tokens**: Session tokens stored strictly as SHA-256 hashes in `auth_tokens`.
- **Hashed Email OTPs**: Salted HMAC-SHA256 hashed 6-digit OTPs with 5-minute expiry, 60s cooldown, and 5-attempt lockout.
- **Strict Tenant & Demo Isolation**: Farmers access only their own records. Demo accounts are read-only (`DemoReadOnlyMiddleware` blocks mutations with HTTP 403). Demo Admin cannot view real farmer PII.
- **Apache Hardening**: Direct web access to `.env`, `database/`, and backend source code is blocked with HTTP 403 Forbidden. Upload directories block PHP execution.
- **Sensitive Log Redaction**: Passwords, tokens, OTPs, and secrets are automatically redacted before writing to log files.

For complete details, see [docs/SECURITY.md](docs/SECURITY.md).

---

## Documentation Index

- [Comprehensive Project & Architecture Documentation](docs/PROJECT_DOCUMENTATION.md)
- [Installation & Setup Guide (Windows 11 + XAMPP + Mobile Expo)](docs/INSTALLATION_GUIDE.md)
- [REST API Reference (`/api/v1`)](docs/API_DOCUMENTATION.md)
- [Database Schema & Data Dictionary](docs/DATABASE_DOCUMENTATION.md)
- [Security Architecture & Production Hardening Checklist](docs/SECURITY.md)
- [Quality Assurance & E2E Testing Report](docs/TESTING_REPORT.md)

---

## License

DairyMitra is proprietary software developed for Indian dairy farmers. All rights reserved. For commercial licensing, contact the project maintainers.
