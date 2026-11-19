# DairyMitra Android Mobile Application (React Native + Expo)

Production-oriented JavaScript Expo application for Indian dairy farmers, connected to the shared DairyMitra PHP 8.2+ REST API and MySQL database.

## Prerequisites
1. **Node.js LTS** (18+ or 20+) and `npm`
2. **XAMPP** running Apache & MySQL (`dairymitra_db` imported and demo seeded via `php backend/cli/seed_demo.php`)
3. **Android Emulator** (Android Studio) OR a physical Android phone with **Expo Go** installed on the same Wi-Fi network

## Installation & Startup
```powershell
cd c:\xampp\htdocs\DairyMitra\mobile
npm install
npx expo start
```
- Press `a` to open on Android Emulator (uses `http://10.0.2.2/DairyMitra/backend/public/api/v1` by default).
- For a **physical Android phone**:
  1. Run `ipconfig` on your Windows PC and find your active Wi-Fi **IPv4 Address** (e.g., `192.168.x.x`).
  2. Never use `localhost` on a physical phone. Either update `physical_device` in `src/constants/config.js` OR tap **Server / LAN IP Settings** inside the app to save `http://<YOUR_PC_IPV4>/DairyMitra/backend/public/api/v1` and tap **Test /health**.
  3. Ensure Windows Defender Firewall allows inbound TCP port `80` (Apache) on your Private Wi-Fi profile.
  4. Update `CORS_ALLOWED_ORIGINS` in `backend/.env` if testing via Expo web.

## Screens Included (17)
Splash, Welcome, Login (with Read-Only Demo Account), Register, Email OTP Verification, Forgot Password, Reset Password, Dashboard, Milk Records, Manual Milk Slip (FREE), OCR Slip Scanning (PREMIUM), Expenses, Reports & CSV Export, Subscription, Profile (with OTP Email Change), Notifications, and Settings (API Config & Offline Sync Queue).
