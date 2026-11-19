# DairyMitra — Comprehensive Project & Architecture Documentation

**Document Version:** 1.0.0 (Phase 8 Final Quality Assurance)  
**Classification:** Complete Technical & Architecture Reference  
**Project:** DairyMitra Dairy Management Platform  

---

## 1. Project Overview & Vision

**DairyMitra** is a specialized, production-ready dairy management platform engineered specifically for Indian dairy farmers.

In India, smallholder and commercial dairy farming involves daily operational complexities:
- Milk is delivered twice a day (morning and evening sessions) to dairy cooperative societies or private collection centers.
- Payouts are determined using varying combinations of milk quantity (Litres), Fat percentage, and Solids-Not-Fat (SNF) percentage.
- Farmers maintain daily operational expenses for cattle feed, green fodder, veterinary consultations, medicines, and farm labour.
- The majority of farmers rely on printed paper thermal slips that fade, tear, or get lost, causing frequent settlement discrepancies.

DairyMitra replaces error-prone paper records with an intuitive, unified platform featuring:
1. **Consolidated Milk Records**: A single, clean section with 100% Free manual entry and optional automated OCR slip scanning.
2. **Expense & Income Accounting**: Real-time financial calculations in Indian Rupees (₹) showing net monthly profit.
3. **Dual Demo Preview System**: Visitors can explore both the Farmer Dashboard and the Administrator Console in a safe, read-only demo environment before registering.
4. **Manual UPI / Bank Transfer Subscription Payments**: Farmers can subscribe to Premium via direct UPI QR scan or bank transfer, submitting receipts for administrator verification.
5. **Multi-Platform Access**: Responsive HTML5/CSS3/Vanilla JS web portal, Android mobile application (React Native + Expo), and dedicated Admin governance panel.

---

## 2. Technology Stack & Architecture

DairyMitra adheres strictly to an approved, sustainable technology stack without external framework bloat:

```text
┌────────────────────────────────────────────────────────────────────────┐
│                        DAIRYMITRA USER CLIENTS                         │
│                                                                        │
│   Web Frontend (Farmer)        Web Admin Console      Android Mobile   │
│   • HTML5, CSS3, Vanilla JS    • HTML5, CSS3, JS      • React Native   │
│   • Single-page app shells     • Responsive drawers   • Expo SDK 52    │
│   • Semantic UI components     • Verification queue   • Offline cache  │
└──────────────────┬─────────────────────┬───────────────────────┬───────┘
                   │                     │                       │
                   ▼                     ▼                       ▼
┌────────────────────────────────────────────────────────────────────────┐
│                          HTTP REST API v1                              │
│                      (Apache 2.4 + PHP 8.2+)                           │
│                                                                        │
│   Router & Dispatcher          Security Middlewares   Upload Pipeline  │
│   • Fast path-regex routing    • AuthMiddleware       • finfo MIME     │
│   • Restful conventions        • AdminMiddleware      • 5MB size limit │
│   • Strict JSON responses      • SubscriptionGuard    • Random UUID    │
│   • Capture mode for CLI tests • DemoReadOnlyGuard    • No PHP exec    │
└──────────────────────────────────┬─────────────────────────────────────┘
                                   │
                                   ▼
┌────────────────────────────────────────────────────────────────────────┐
│                      DATABASE & STORAGE LAYER                          │
│                                                                        │
│   MySQL 8.0 / MariaDB 10.4 (InnoDB)      Local Storage                 │
│   • 18 normalized tables                 • Uploads (qr, receipts, slips)│
│   • Strict foreign keys with CASCADE     • Runtime logs (redacted)     │
│   • B-tree indexes on lookup columns     • .htaccess protected         │
└────────────────────────────────────────────────────────────────────────┘
```

### Approved Stack Details:
- **Web Frontend**: HTML5, CSS3, Vanilla JavaScript (ES6+), responsive flexbox and CSS grids, zero third-party UI framework dependencies.
- **Mobile Application**: React Native, JavaScript, Expo SDK 52, React Navigation, Expo SecureStore, NetInfo.
- **Backend API**: PHP 8.2+ with strict typing (`declare(strict_types=1)`), custom lightweight MVC architecture, native PDO prepared statements, PHPMailer for transactional email.
- **Database**: MySQL 8.0+ / MariaDB 10.4+ on InnoDB engine with `utf8mb4_unicode_ci` collation.
- **Web Server**: Apache 2.4 with `mod_rewrite` and directory security rules.

---

## 3. Free vs. Premium Feature Matrix

DairyMitra enforces a fair, transparent subscription tier model. Fundamental record-keeping is permanently free to ensure all farmers can digitize their operations.

| Feature / Capability | Free Plan (₹0) | Premium Monthly (₹149/30d) | Premium Yearly (₹1,499/365d) |
|---|:---:|:---:|:---:|
| **Manual Milk Slip Entry** | ✅ Unlimited | ✅ Unlimited | ✅ Unlimited |
| **Morning & Evening Records** | ✅ Yes | ✅ Yes | ✅ Yes |
| **Automatic Total ₹ Calculation** | ✅ Yes | ✅ Yes | ✅ Yes |
| **Expense Tracking (All Categories)** | ✅ Unlimited | ✅ Unlimited | ✅ Unlimited |
| **Financial Summary & Net Profit** | ✅ Yes | ✅ Yes | ✅ Yes |
| **CSV Report Exports** | ✅ Yes | ✅ Yes | ✅ Yes |
| **Offline Mobile Recording & Sync** | ✅ Yes | ✅ Yes | ✅ Yes |
| **Email OTP Security & Recovery** | ✅ Yes | ✅ Yes | ✅ Yes |
| **Automatic OCR Milk Slip Scanning** | ❌ (Upgrade Prompt) | ✅ Yes | ✅ Yes |
| **Camera & Gallery Slip Upload** | ❌ | ✅ Yes | ✅ Yes |
| **Automatic Fat/SNF/Rate Extraction** | ❌ | ✅ Yes | ✅ Yes |
| **Milk Slip Image Cloud Archiving** | ❌ | ✅ Yes | ✅ Yes |
| **Priority Admin Verification** | ❌ | ✅ Yes | ✅ Yes |
| **Annual Cost Discount** | — | — | ✅ 16% Savings (2 Months Free) |

---

## 4. Key User Workflows

### 4.1 Farmer Registration & Email OTP Verification
1. Farmer navigates to `web/register.html` and enters Full Name, 10-digit Indian Mobile Number, Email Address, and Password.
2. System validates uniqueness, hashes password with Bcrypt, creates inactive account, and generates a salted HMAC-SHA256 6-digit OTP.
3. System sends OTP email using responsive HTML template via PHPMailer.
4. Farmer enters OTP on `web/verify-email.html`. Upon successful verification, account status changes to `active`, initial Free subscription is provisioned, and an authentication token is issued.

### 4.2 Consolidated Milk Record Entry
Farmers manage all milk collections from `web/milk-records.html`:

```text
[Farmer opens Milk Records]
             │
             ├──► [Option 1: Manual Milk Slip Entry (FREE)]
             │      1. Select Slip Date & Session (Morning / Evening).
             │      2. Enter Milk Quantity (L) and Rate per Litre (₹).
             │      3. Optionally enter Fat % and SNF %.
             │      4. Frontend calculates Total Amount in real-time.
             │      5. Farmer clicks "Save Manual Slip".
             │      6. Backend validates rates, recalculates total, saves atomically.
             │
             └──► [Option 2: Scan Milk Slip (OCR - PREMIUM)]
                    1. If Free Plan: Displays Premium badge, upgrade banner & button.
                    2. If Premium Plan: Allows file selection/camera capture.
                    3. Extracts Quantity, Fat %, SNF %, and Rate via OCR service.
                    4. Displays extracted data for farmer review and manual adjustment.
                    5. Farmer verifies and saves the record.
```

### 4.3 Manual UPI / Bank Transfer Subscription Payment
1. Farmer visits `web/subscription.html` and chooses Premium Monthly (₹149) or Premium Yearly (₹1,499).
2. The **Payment Modal** opens, displaying:
   - Selected plan details and payable amount in ₹.
   - Admin-configured **UPI QR Code** image and **UPI ID** with one-click copy button.
   - Admin-configured **Bank Account Details** (Account Holder, Bank Name, Account Number, IFSC) with one-click copy button.
3. Farmer completes payment through their chosen UPI app (GPay, PhonePe, Paytm, BHIM) or net banking.
4. Farmer fills the submission form:
   - 12-digit UPI UTR / Transaction Reference Number.
   - Uploads payment screenshot (JPG/PNG/WEBP, max 5 MB).
5. Farmer submits request (`POST /api/v1/subscriptions/manual-requests`).
6. Request is stored with status `pending_review`. Automatic OCR analyzes the screenshot to pre-extract transaction numbers for admin convenience.
7. Real Administrator reviews the request in `web/admin/subscriptions.html`:
   - Inspects farmer details, submitted UTR vs. OCR detected UTR.
   - Views zoomable full-resolution payment screenshot.
   - Checks confirmation checkbox affirming funds receipt in bank statement.
   - Clicks **Approve & Activate Premium**.
8. Subscription activates immediately, expiry date is calculated atomically, and an in-app notification is sent to the farmer.

---

## 5. Mobile Application Architecture (React Native + Expo)

The Android mobile application is structured inside `mobile/`:
- **Navigation**: Bottom Tab Navigator for primary flows (Dashboard, Milk Records, Expenses, Subscriptions, Profile) wrapped in a Native Stack Navigator for auth and modals.
- **Offline Storage**: Local pending mutations stored in `AsyncStorage` with duplicate prevention via client UUIDs.
- **Network Sync Engine**: `NetInfo` listens for network state changes. When connectivity is restored, pending entries sync sequentially to the backend API.
- **Secure Token Storage**: Authentication tokens stored securely using `expo-secure-store`.
- **Environment Support**: Dynamic API host selection supporting Android Emulator (`10.0.2.2`), Physical LAN IP (`192.168.x.x`), and Production HTTPS endpoints.
