# DairyMitra — Project Overview & Architecture

## 1. Purpose
DairyMitra is a unified dairy management platform tailored for Indian dairy farmers. Both the responsive web application and the React Native Android application communicate with a single PHP 8.2+ REST API and MySQL database so every farmer's data stays consistent across devices.

## 2. System Architecture

```text
+---------------------------+        +-------------------------------+
|  Website & Admin Panel    |        |  Android Mobile App           |
|  HTML5 / CSS3 / VanillaJS |        |  React Native + JS + Expo     |
|  web/ & web/admin/        |        |  mobile/ (with Offline Queue) |
+-------------+-------------+        +---------------+---------------+
              |                                      |
              |  HTTPS / HTTP JSON + Bearer Token    |
              +------------------+-------------------+
                                 v
              +--------------------------------------+
              |   PHP 8.2+ REST API (/api/v1)        |
              |   backend/public/index.php           |
              |   Router -> Middleware -> Controller |
              |   -> Service -> Model (PDO)          |
              +------------------+-------------------+
                                 |
              +------------------+-------------------+
              |                                      |
              v                                      v
+---------------------------+        +-------------------------------+
|  MySQL 8 / MariaDB 10.4   |        |  PHPMailer SMTP / OCR Driver  |
|  Database: dairymitra_db  |        |  Configured via backend/.env  |
+---------------------------+        +-------------------------------+
```

## 3. Core Business Rules Enforced on the Server
1. **Free Manual Milk Slip Entry**: Every registered farmer can create, edit, search, and delete manual milk slips (`POST /api/v1/slips/manual`) at zero cost forever. Saving a manual slip atomically creates a linked `milk_records` row so dashboards and reports update immediately.
2. **Premium-Only OCR Slip Scanning**: `POST /api/v1/slips/ocr` is guarded by `SubscriptionMiddleware`, which verifies an active non-expired Premium plan in MySQL (`is_premium = 1`). Unconfigured OCR providers return an honest `503` instead of fake extracted data.
3. **Email OTP Verification**: Newly registered farmer accounts start in `status = 'pending_verification'` with `email_verified = 0`. Accounts cannot log in or access protected routes until verified via a 6-digit OTP sent by email.
4. **Read-Only Demo Mode**: Demo sessions are authenticated strictly through `POST /api/v1/auth/demo-login`, tagged with `is_demo = 1` on both `users` and `auth_tokens`, isolated to the fictional demo farmer (`DM-DEMO-0001`), and blocked on all write endpoints by `DemoReadOnlyMiddleware` (`403`).
5. **Role-Based Admin Isolation**: Every `/api/v1/admin/*` route requires both `AuthMiddleware` and `AdminMiddleware`. Farmers and demo sessions are strictly denied (`403`).
6. **Verified Payments Only**: Subscriptions never activate simply from a frontend button click; `POST /api/v1/subscriptions/orders` refuses to invent fake payment orders when gateway credentials are unconfigured.
7. **Manual UPI / Bank Transfer Verification**: Farmers can purchase Premium by transferring via UPI QR, UPI ID, or NEFT/IMPS Bank Transfer and submitting their UTR reference and payment screenshot (`POST /api/v1/subscriptions/manual-payment`). Submissions undergo dedicated Payment OCR comparison (`matched`, `mismatched`, `not_detected`, `ocr_unavailable`) and enter `pending_review`. Subscriptions NEVER auto-activate from uploads or OCR matches; a real administrator must inspect the submission, verify fund receipt, and approve the request via atomic DB transaction which activates the subscription, records the payment in `payments`, and sends an in-app notification to the farmer.

## 4. Request Lifecycle
1. Apache `backend/public/.htaccess` forwards all non-static requests to `backend/public/index.php` while preserving `HTTP_AUTHORIZATION`.
2. `index.php` registers Composer + PSR-4 autoloaders, applies CORS & security headers (`config/cors.php`), sets global JSON exception handlers, and dispatches via `DairyMitra\Core\Router`.
3. Route middleware runs sequentially (`AuthMiddleware`, `DemoReadOnlyMiddleware`, `SubscriptionMiddleware`, `AdminMiddleware`).
4. Controllers validate inputs with `DairyMitra\Core\Validator` and delegate business logic & PDO transactions to Services and Models.
5. `DairyMitra\Core\Response` emits consistent JSON (`{ success, message, data|errors }`) or UTF-8 BOM CSV exports.
