# DairyMitra — Installation & Local Setup Guide (Windows 11 + XAMPP)

Follow these beginner-friendly step-by-step instructions to run the DairyMitra PHP Backend, MySQL Database, Website, Admin Panel, and Android Expo Mobile App on Windows 11.

---

## Step 1: Install and Start XAMPP
1. Download and install **XAMPP for Windows** (PHP 8.2+ bundle) from [apachefriends.org](https://www.apachefriends.org/).
2. Open **XAMPP Control Panel**.
3. Click **Start** next to **Apache** and **Start** next to **MySQL**.
4. Confirm both modules turn green (Apache ports `80/443`, MySQL port `3306`).

---

## Step 2: Place the Project in `C:\xampp\htdocs\`
Clone or place the project folder so its root path is exactly:
```text
C:\xampp\htdocs\DairyMitra
```
Verify key paths exist:
- `C:\xampp\htdocs\DairyMitra\backend\public\index.php`
- `C:\xampp\htdocs\DairyMitra\database\schema.sql`
- `C:\xampp\htdocs\DairyMitra\web\index.html`
- `C:\xampp\htdocs\DairyMitra\mobile\App.js`

---

## Step 3: Create the Database & Import Schema and Seed Data
Open PowerShell and run:
```powershell
cd C:\xampp\htdocs\DairyMitra

# Import the complete 16-table schema (creates `dairymitra_db` automatically)
Get-Content -Raw database\schema.sql | & C:\xampp\mysql\bin\mysql.exe -u root

# Import subscription plans (Free, Premium Monthly, Premium Yearly)
Get-Content -Raw database\seed.sql | & C:\xampp\mysql\bin\mysql.exe -u root

# Verify all 16 tables exist
& C:\xampp\mysql\bin\mysql.exe -u root -e "USE dairymitra_db; SHOW TABLES;"
```
*(If your XAMPP MySQL `root` user has a password, add `-p` after `-u root`.)*

---

## Step 4: Configure `backend/.env`
Create your local `.env` file from the template (never commit `.env` to Git):
```powershell
Copy-Item C:\xampp\htdocs\DairyMitra\backend\.env.example C:\xampp\htdocs\DairyMitra\backend\.env
```
Open `backend\.env` and update:
```env
APP_ENV=development
APP_DEBUG=true
APP_TIMEZONE=Asia/Kolkata
APP_URL=http://localhost/DairyMitra/backend/public

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=dairymitra_db
DB_USERNAME=root
DB_PASSWORD=

# Generate a unique random 64-character hex string
APP_SECRET=replace_with_a_strong_64_char_random_hex_secret
```

---

## Step 5: Install PHP Dependencies (PHPMailer via Composer)
Install `phpmailer/phpmailer` inside `backend/`:
```powershell
cd C:\xampp\htdocs\DairyMitra\backend
# If Composer is installed globally:
composer install

# Or using PHP with composer.phar (enabling XAMPP's bundled zip extension):
& C:\xampp\php\php.exe -d extension=zip composer.phar install --no-interaction
```

---

## Step 6: Configure SMTP Email Settings (For Live Email OTPs)
In `backend/.env`, configure a real SMTP relay (such as **Mailtrap**, **Brevo**, **Gmail App Password**, or local **Mailpit**):
```env
SMTP_HOST=sandbox.smtp.mailtrap.io
SMTP_PORT=587
SMTP_USERNAME=your_smtp_username
SMTP_PASSWORD=your_smtp_password
SMTP_ENCRYPTION=tls
MAIL_FROM_ADDRESS=no-reply@dairymitra.local
MAIL_FROM_NAME="DairyMitra"
```
- **Local testing tip (Mailpit)**: Set `SMTP_HOST=127.0.0.1`, `SMTP_PORT=1025`, `SMTP_ENCRYPTION=none`, and leave `SMTP_USERNAME`/`SMTP_PASSWORD` blank.
- **Note**: If SMTP is not configured, DairyMitra never fakes email delivery; OTP send endpoints honestly report `smtp_not_configured`.

---

## Step 7: Seed the Read-Only Demo Account & Create Initial Administrator
```powershell
cd C:\xampp\htdocs\DairyMitra

# 1. Seed the isolated read-only demo farmer account (fictional Indian dairy sample data)
& C:\xampp\php\php.exe backend\cli\seed_demo.php

# 2. Create the initial Administrator account securely via CLI
& C:\xampp\php\php.exe backend\cli\create_admin.php --name="DairyMitra Admin" --mobile="9999999999" --email="admin@dairymitra.local"
# Enter a strong password (min 8 chars) when prompted
```

---

## Step 8: Test the Backend Health Endpoint
Open in your browser or run in PowerShell:
```powershell
Invoke-RestMethod -Uri "http://localhost/DairyMitra/backend/public/api/v1/health"
```
Expected JSON output:
```json
{
  "success": true,
  "message": "DairyMitra API is healthy",
  "data": { "service": "DairyMitra", "database": "connected" }
}
```

---

## Step 9: Open the Website and Admin Panel
- **Farmer Website**: `http://localhost/DairyMitra/web/`
- **Farmer Login & Demo Login**: `http://localhost/DairyMitra/web/login.html`
- **Admin Panel Login**: `http://localhost/DairyMitra/web/admin/login.html`

---

## Step 10: Android Mobile App Setup (React Native + Expo)
1. Install **Node.js LTS** (v20.x) from [nodejs.org](https://nodejs.org/), then reopen PowerShell and verify `node -v` and `npm -v`.
2. Install Expo dependencies and start Metro:
```powershell
cd C:\xampp\htdocs\DairyMitra\mobile
npm install
npx expo start
```
3. **Testing on Android Emulator**:
   - Press `a` in Expo CLI. The default emulator API URL is already set to `http://10.0.2.2/DairyMitra/backend/public/api/v1`.
4. **Testing on a Physical Android Phone over Wi-Fi**:
   - Connect your phone and Windows PC to the **same Wi-Fi network**.
   - Run `ipconfig` in PowerShell and note your PC's Wi-Fi **IPv4 Address** (e.g., `192.168.1.25`).
   - **Never use `localhost` on a phone** (on Android, `localhost` refers to the phone itself).
   - Ensure Windows Defender Firewall allows inbound TCP port `80` (Apache) on your Private network.
   - Install **Expo Go** on your Android phone and scan the QR code from `npx expo start`.
   - On the Welcome/Login screen, tap **Server / LAN IP Settings**, enter `http://<YOUR_PC_IPV4>/DairyMitra/backend/public/api/v1`, tap **Save URL**, and tap **Test /health** to confirm `DB: connected`.
