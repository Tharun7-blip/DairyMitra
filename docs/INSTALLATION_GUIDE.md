# DairyMitra — Complete Installation & Setup Guide

**Document Version:** 1.0.0 (Phase 8 Final Quality Assurance)  
**Target Environment:** Windows 11 with XAMPP (Apache 2.4, PHP 8.2+, MySQL 8.0/MariaDB 10.4) & Expo React Native  

---

## 1. Prerequisites Checklist

Ensure the following tools are installed on your machine before setting up DairyMitra:

| Component | Minimum Version | Recommended Path | Purpose |
|---|---|---|---|
| **OS** | Windows 10 / 11 64-bit | — | Operating system |
| **XAMPP** | 8.2.0 or higher | `C:\xampp` | Apache web server, PHP 8.2+, MySQL / MariaDB |
| **PHP CLI** | 8.2.12+ | `C:\xampp\php\php.exe` | Backend execution, testing, migrations, CLI tools |
| **MySQL CLI** | 8.0 / 10.4+ | `C:\xampp\mysql\bin\mysql.exe` | Database schema initialization and queries |
| **Composer** | 2.x | Bundled in `backend/composer.phar` | PHP dependency manager |
| **Node.js & npm** | Node 18+ LTS, npm 9+ | Default system path | Mobile app (React Native / Expo) only |

---

## 2. Directory Placement

Clone or place the DairyMitra repository directly inside your XAMPP `htdocs` directory:

```text
C:\xampp\htdocs\DairyMitra\
```

Verify that the directory structure matches:
- `C:\xampp\htdocs\DairyMitra\backend\`
- `C:\xampp\htdocs\DairyMitra\database\`
- `C:\xampp\htdocs\DairyMitra\web\`
- `C:\xampp\htdocs\DairyMitra\mobile\`
- `C:\xampp\htdocs\DairyMitra\docs\`

---

## 3. Database Initialization

### 3.1 Start MySQL Service
Open XAMPP Control Panel and start **MySQL**, or run via PowerShell:
```powershell
Start-Process "C:\xampp\mysql\bin\mysqld.exe" -ArgumentList "--defaults-file=C:\xampp\mysql\bin\my.ini --console"
```

### 3.2 Create Database & Import Schemas
Open PowerShell as Administrator and run the following commands in order:

```powershell
# Navigate to project root
cd C:\xampp\htdocs\DairyMitra

# 1. Import base schema (creates dairymitra_db and all core tables)
Get-Content -Raw database\schema.sql | & "C:\xampp\mysql\bin\mysql.exe" -u root

# 2. Import initial seed data (plans, expense categories, sample records)
Get-Content -Raw database\seed.sql | & "C:\xampp\mysql\bin\mysql.exe" -u root

# 3. Apply migrations in order
Get-Content -Raw database\migrations\001_initial_schema.sql | & "C:\xampp\mysql\bin\mysql.exe" -u root
Get-Content -Raw database\migrations\002_email_otp_recovery.sql | & "C:\xampp\mysql\bin\mysql.exe" -u root
Get-Content -Raw database\migrations\003_demo_admin_support.sql | & "C:\xampp\mysql\bin\mysql.exe" -u root
Get-Content -Raw database\migrations\004_manual_payments.sql | & "C:\xampp\mysql\bin\mysql.exe" -u root
```

---

## 4. Backend Configuration & PHP Dependencies

### 4.1 Create Environment File
Copy the example environment configuration to `.env`:
```powershell
Copy-Item backend\.env.example backend\.env
```

Open `backend\.env` in an editor and configure your local settings:
```ini
APP_NAME="DairyMitra"
APP_ENV=development
APP_DEBUG=true
APP_URL=http://localhost/DairyMitra/backend/public

# Database Configuration
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=dairymitra_db
DB_USERNAME=root
DB_PASSWORD=

# Security Key (Generate a random 64-character secret)
APP_SECRET=dairymitra_dev_secret_replace_with_64_random_hex_characters_here

# SMTP Email Configuration (Google App Password)
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USERNAME=your_gmail@gmail.com
SMTP_PASSWORD=your_16_char_gmail_app_password
SMTP_ENCRYPTION=tls
MAIL_FROM_ADDRESS=your_gmail@gmail.com
MAIL_FROM_NAME="DairyMitra"
```

### 4.2 Enable Required PHP Extensions in `php.ini`
Open `C:\xampp\php\php.ini` and verify the following extensions are enabled (uncommented):
```ini
extension=pdo_mysql
extension=curl
extension=fileinfo
extension=gd
extension=mbstring
extension=openssl
extension=zip
```

### 4.3 Install Dependencies via Bundled Composer
Run Composer using the bundled `composer.phar`:
```powershell
& "C:\xampp\php\php.exe" -d extension=zip backend\composer.phar install --working-dir=backend
```

---

## 5. Seed Demo Accounts & Create Real Administrator

### 5.1 Seed Demo Accounts
Populate the isolated fictional demonstration records for Demo Farmer and Demo Admin:
```powershell
& "C:\xampp\php\php.exe" backend\cli\seed_demo.php
```

### 5.2 Create Real Administrator Account
Create your real administrator account using the CLI tool:
```powershell
& "C:\xampp\php\php.exe" backend\cli\create_admin.php --name="Tharun S" --mobile="7892183541" --email="tharun6378@gmail.com" --password="your_secure_password"
```

---

## 6. Web Server & URL Verification

### 6.1 Start Apache
Start Apache via XAMPP Control Panel or command line:
```powershell
Start-Process "C:\xampp\apache\bin\httpd.exe"
```

### 6.2 Verify Important Endpoints in Browser
Open your browser and verify the following URLs:

- **Main Website**: [http://localhost/DairyMitra/web/](http://localhost/DairyMitra/web/)
- **Farmer Login**: [http://localhost/DairyMitra/web/login.html](http://localhost/DairyMitra/web/login.html)
- **Consolidated Milk Records**: [http://localhost/DairyMitra/web/milk-records.html](http://localhost/DairyMitra/web/milk-records.html)
- **Expenses**: [http://localhost/DairyMitra/web/expenses.html](http://localhost/DairyMitra/web/expenses.html)
- **Subscriptions & Manual Payment**: [http://localhost/DairyMitra/web/subscription.html](http://localhost/DairyMitra/web/subscription.html)
- **Admin Login**: [http://localhost/DairyMitra/web/admin/login.html](http://localhost/DairyMitra/web/admin/login.html)
- **Admin Dashboard**: [http://localhost/DairyMitra/web/admin/dashboard.html](http://localhost/DairyMitra/web/admin/dashboard.html)
- **Admin Demo Dashboard**: [http://localhost/DairyMitra/web/admin/demo-dashboard.html](http://localhost/DairyMitra/web/admin/demo-dashboard.html)
- **Backend API Health Check**: [http://localhost/DairyMitra/backend/public/api/v1/health](http://localhost/DairyMitra/backend/public/api/v1/health) (returns `status: "connected"`)

---

## 7. Android Mobile Application Setup (React Native + Expo)

### 7.1 Install Mobile Dependencies
```powershell
cd C:\xampp\htdocs\DairyMitra\mobile
npm install
```

### 7.2 Configure API Host for Mobile
Open `mobile/src/constants/config.js`:
- For **Android Studio Emulator**: Use `http://10.0.2.2/DairyMitra/backend/public/api/v1`.
- For **Physical Android Phone**: Find your PC's Wi-Fi IPv4 address using `ipconfig` (e.g., `192.168.1.45`), ensure your phone is connected to the same Wi-Fi, and set:
  ```javascript
  export const API_ENVIRONMENTS = {
    physical_device: 'http://192.168.1.45/DairyMitra/backend/public/api/v1',
    // ...
  };
  export const DEFAULT_API_ENV = 'physical_device';
  ```

### 7.3 Start Expo Metro Bundler
```powershell
npx expo start
```
Scan the displayed QR code using the **Expo Go** application on your Android phone, or press `a` in the terminal to launch the Android emulator.

---

## 8. Running Automated Test Suites

DairyMitra provides a complete master test runner verifying 12 distinct test suites covering 222+ assertions:

```powershell
& "C:\xampp\php\php.exe" backend\tests\run_all.php
```

Expected output:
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
