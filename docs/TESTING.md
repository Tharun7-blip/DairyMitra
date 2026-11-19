# DairyMitra — Testing & Verification Guide

## 1. Automated Test Suites (8 Suites, 101 Assertions)

All automated test suites live in `backend/tests/` and clean up any temporary test users/records automatically in `finally` blocks.

### Run PHP Syntax Lint (All Non-Vendor PHP Files)
```powershell
cd C:\xampp\htdocs\DairyMitra
Get-ChildItem -Path backend -Filter *.php -Recurse | Where-Object { $_.FullName -notlike "*\vendor\*" } | ForEach-Object { & C:\xampp\php\php.exe -l $_.FullName }
```

### Run All 8 Automated Suites
```powershell
cd C:\xampp\htdocs\DairyMitra
& C:\xampp\php\php.exe backend\tests\phase1_foundation_test.php
& C:\xampp\php\php.exe backend\tests\phase2_otp_and_mail_test.php
& C:\xampp\php\php.exe backend\tests\phase2_auth_and_profile_test.php
& C:\xampp\php\php.exe backend\tests\phase3_email_otp_and_recovery_test.php
& C:\xampp\php\php.exe backend\tests\phase4_demo_login_and_readonly_test.php
& C:\xampp\php\php.exe backend\tests\phase5_website_api_integration_test.php
& C:\xampp\php\php.exe backend\tests\phase6_mobile_contract_test.php
& C:\xampp\php\php.exe backend\tests\phase7_admin_and_security_audit_test.php
```

| Suite File | Coverage | Assertions |
|---|---|---:|
| `phase1_foundation_test.php` | PDO DB ping, schema tables, seeded plans, mobile normalization, password hashing, Validator, Router 200/404/405, `/api/v1/health` | 11 |
| `phase2_otp_and_mail_test.php` | Migration 002 columns/tables, PHPMailer Composer load, 3 HTML email templates, honest SMTP failure, OTP HMAC hashing, 60s cooldown, invalidation, expiry, 5-attempt lockout | 19 |
| `phase2_auth_and_profile_test.php` | Registration, duplicate mobile/email (409), weak password (422), unverified block (403), safe 401 login, rate limit (429), hashed tokens, single-device logout, profile GET/PUT, direct email overwrite block, admin guard | 16 |
| `phase3_email_otp_and_recovery_test.php` | SMTP failure honesty, registration OTP verification & login unlock, resend cooldown & prior invalidation, expired/max-attempt OTP, non-enumerating forgot-password, reset OTP → `reset_token` → password reset → session revocation, authenticated email change OTP | 15 |
| `phase4_demo_login_and_readonly_test.php` | Demo login (`is_demo=1` token + `demo_sessions`), live demo dashboard/milk/slips/expenses/reports/CSV/notifications, all 12 write endpoints returning 403, cross-farmer isolation, FREE manual slip vs PREMIUM OCR, token expiry, admin demo toggle, rate limiting | 11 |
| `phase5_website_api_integration_test.php` | All 15 HTML pages & CSS/JS asset integrity over live Apache HTTP, full live HTTP farmer CRUD + CSV export + logout + demo mode | 12 |
| `phase6_mobile_contract_test.php` | All 17 screens + components/services/utils/manifests, zero TypeScript, import resolution, `config.js` LAN/Emulator presets, live `X-Client-Type: mobile` login/demo & offline `client_uuid` idempotent retry duplicate prevention | 8 |
| `phase7_admin_and_security_audit_test.php` | All 5 Admin HTML pages + `admin.js`, security headers & CORS block, recursive log redaction, spoofed PHP upload & traversal rejection, all 9 admin APIs (401/403/403), SQLi probes, suspend immediate session revocation, subscription assign (no fake payments), broadcast notifications | 9 |
| **Total** | | **101** |

---

## 2. Manual Browser & Mobile QA Checklist

### Website (`http://localhost/DairyMitra/web/`)
1. Open `index.html` on desktop and mobile (`390×844` in Chrome DevTools).
2. Open `login.html` → click **Continue with Demo Account** → verify **DEMO ACCOUNT** banner, live sample stats in ₹/L, and disabled mutation buttons on `milk-records.html`, `manual-slip.html`, `expenses.html`, `profile.html`.
3. Click **Sign Out** → confirm redirect to `login.html` and direct visit to `dashboard.html` redirects back to `login.html`.
4. With SMTP configured in `backend/.env`: register a new farmer on `register.html` → verify 6-digit OTP on `verify-email.html` → log in → add/edit/delete milk records, free manual slips, expenses → generate daily/weekly/monthly reports & download CSV → test Forgot Password and Profile Email Change.

### Admin Panel (`http://localhost/DairyMitra/web/admin/login.html`)
1. Confirm farmer credentials are rejected cleanly on admin login.
2. Log in with CLI-created administrator → verify KPI counts, search/inspect/suspend/activate a test farmer, send a broadcast announcement, view subscriptions/reports, and toggle Demo Account Access off/on.

### Android Mobile App (`mobile/`)
*(Requires Node.js LTS installed locally to run `npm install` and `npx expo start`)*
1. Launch on Android Emulator or physical Android phone via Expo Go (configuring your PC's Wi-Fi IPv4 address in Settings).
2. Tap **Test /health** to confirm API connectivity.
3. Verify Demo Login, permanent **DEMO ACCOUNT** banner, and read-only enforcement.
4. Log in as a verified farmer, switch phone to airplane mode, add an offline milk record and expense, reconnect to Wi-Fi, and verify automatic synchronization with zero duplicates.
