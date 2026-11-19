# DairyMitra — Security Architecture & Production Audit Report

**Document Version:** 1.0.0 (Phase 8 Final Quality Assurance)  
**Classification:** Technical Security Documentation  
**Project:** DairyMitra Dairy Management Platform  

---

## 1. Executive Summary

DairyMitra implements a defense-in-depth security model designed specifically for agricultural financial and operational data in India. All milk collection records, financial income, operational expenses, subscription statuses, and payment proofs are strictly guarded on the backend. No sensitive operation relies solely on client-side state or frontend validation.

This document details the security controls, authentication mechanisms, authorization boundaries, data protection practices, and production hardening requirements implemented across DairyMitra.

---

## 2. Authentication & Session Security

### 2.1 Password Hashing & Storage
- Passwords are never stored in plaintext.
- Hashing utilizes PHP's native `password_hash()` implementing the **Bcrypt** algorithm (`PASSWORD_DEFAULT` with cost factor 10).
- Verification uses `password_verify()` which is timing-attack resistant.
- Passwords must meet minimum complexity criteria (minimum 8 characters, requiring at least one numeric digit and one letter).

### 2.2 Bearer Token Architecture
- Authentication generates cryptographically secure 64-character hexadecimal bearer tokens using `random_bytes(32)`.
- **Database Storage**: The raw token is returned once to the client upon login. In the database (`auth_tokens` table), only the **SHA-256 hash** of the token is stored (`hash('sha256', $token)`). If the database is compromised, active session tokens cannot be derived.
- **Expiration & Revocation**: Tokens carry an explicit expiration timestamp (`expires_at`, default 168 hours / 7 days). On logout or password reset, all tokens associated with the user or device are permanently revoked.
- **Demo Token Isolation**: Demo sessions receive short-lived tokens (2 hours TTL) tagged with `is_demo = 1` and isolated demo scopes (`farmer` or `admin`).

### 2.3 Email OTP Security
- Multi-factor authentication and email verification use 6-digit numeric OTPs.
- **Salted Hashing**: Plaintext OTPs are never stored in the database. The database records `hash_hmac('sha256', $otp, $appSecret)`.
- **Lifespan**: OTPs automatically expire after 5 minutes (`OTP_EXPIRY_MINUTES=5`).
- **Resend Cooldown**: A strict 60-second cooldown is enforced on the server before a new OTP can be requested for the same email/purpose.
- **Brute Force Lockout**: Maximum 5 failed verification attempts per OTP cycle. Exceeding 5 attempts permanently invalidates the OTP.
- **One-Time Consumption**: Once verified, the OTP record is marked consumed (`is_used = 1`) and cannot be replayed.

---

## 3. Authorization & Role-Based Access Control (RBAC)

DairyMitra enforces authorization at the middleware layer on every incoming API request:

```text
[Incoming HTTP Request]
          │
          ▼
   [CORS Middleware] ────────► Origin validation & preflight headers
          │
          ▼
   [AuthMiddleware] ─────────► Bearer token extraction, SHA-256 DB lookup, expiry check
          │
          ├────────────────────────────────┬───────────────────────────────┐
          ▼                                ▼                               ▼
[Farmer Routes]                  [SubscriptionMiddleware]           [AdminMiddleware]
  • Verify user owns record        • Verify active Premium plan       • Verify role === 'admin'
  • Filter WHERE user_id = ?       • Block OCR if on Free plan        • Block farmers & demo farmers
          │                                │                               │
          └────────────────────────────────┴───────────────────────────────┘
                                           │
                                           ▼
                                [DemoReadOnlyMiddleware]
                                  • If is_demo === 1 and method in (POST, PUT, DELETE, PATCH):
                                    RETURN HTTP 403 FORBIDDEN ("Read-only demo mode")
```

### 3.1 Farmer Tenant Isolation
- Every database query for milk records, expenses, slips, payment requests, and notifications strictly includes `WHERE user_id = :user_id` or `WHERE farmer_id = :farmer_id`.
- Farmers cannot query, view, edit, or delete another farmer's records, even by guessing IDs.

### 3.2 Dual Demo Account Isolation
- **Demo Farmer**:
  - Authenticated via `POST /api/v1/auth/demo-login`.
  - Grants access only to fictional demonstration dairy data (`DM-DEMO-0001`).
  - `DemoReadOnlyMiddleware` intercepts all mutation requests (`POST`, `PUT`, `DELETE`) and returns `HTTP 403 Forbidden` with a user-friendly message.
  - Demo Farmers cannot access admin routes or initiate real payment verification requests.
- **Demo Admin**:
  - Authenticated via `POST /api/v1/admin/demo-login`.
  - Strictly limited to fictional, aggregated platform analytics.
  - Real farmer personal identifiable information (PII), phone numbers, email addresses, and financial transaction records are never returned to Demo Admin.
  - Write attempts (such as modifying payment settings or approving payments) are blocked with `HTTP 403`.

### 3.3 Real Administrator Security
- Real administrators authenticate via `POST /api/v1/auth/login` and must possess `role = 'admin'` with `is_demo = 0`.
- Protected routes require both `AuthMiddleware` and `AdminMiddleware`.
- Suspending a user account immediately revokes all active auth tokens for that user.

---

## 4. Web Server & File System Hardening

### 4.1 Apache Web Server Protection (`.htaccess`)
Because DairyMitra runs on Apache within `htdocs`, robust directory-level protections prevent unauthorized file access:

1. **Root Directory Protection** (`backend/.htaccess`):
   - Direct web access to the backend source code is restricted.
   - Only requests destined for `backend/public/` are permitted.
   - Direct web requests to `.env`, `.env.*`, `storage/logs/`, `config/`, `core/`, `models/`, `controllers/`, `services/`, and `tests/` return **HTTP 403 Forbidden**.
2. **Database Protection** (`database/.htaccess`):
   - Contains `Require all denied` to block downloading `schema.sql`, `seed.sql`, or migration files over HTTP.
3. **Uploads Protection** (`backend/public/uploads/.htaccess`):
   - Upload directories (`profiles/`, `slips/`, `payment_qr/`, `payment_screenshots/`) store user-submitted files.
   - Script execution is strictly blocked:
     ```apache
     Options -Indexes -ExecCGI
     <FilesMatch "\.(php|phtml|php3|php4|php5|php7|php8|phar|pl|py|jsp|asp|sh|cgi)$">
         Require all denied
     </FilesMatch>
     ```
   - Directory listing is disabled (`Options -Indexes`).

### 4.2 Secure File Upload Pipeline
Uploaded files (profile pictures, milk slip photos, and payment screenshots) undergo rigorous multi-step validation:
- **Client & Server Size Limit**: Maximum 5 MB (`MAX_UPLOAD_SIZE_BYTES=5242880`).
- **MIME Type Inspection**: The file type is verified using PHP's `finfo_file()` and `getimagesize()` rather than trusting client-sent HTTP headers.
- **Allowed MIME Types**: Strictly restricted to `image/jpeg`, `image/png`, and `image/webp`.
- **Randomized Storage Names**: Uploaded files are renamed using cryptographically random UUIDs (`bin2hex(random_bytes(16))`) plus the verified extension. Original user-supplied filenames are never used on disk, mitigating null-byte injection and directory traversal attacks.

---

## 5. Input Validation, SQL Injection & XSS Prevention

### 5.1 SQL Injection Prevention
- **100% Prepared Statements**: Every database query across all models and services uses native PDO prepared statements with bound parameters.
- **Emulated Prepares Disabled**: `PDO::ATTR_EMULATE_PREPARES => false` is enforced in `Database.php`, ensuring queries and data are sent to MySQL in separate network packets.
- Dynamic table names or unescaped variables are never concatenated into SQL strings.

### 5.2 Cross-Site Scripting (XSS) Prevention
- In the frontend Vanilla JavaScript codebase, user-provided strings rendered into the DOM are sanitized using `DM_FMT.escapeHtml()`:
  ```javascript
  escapeHtml(str) {
    if (str === null || str === undefined) return '';
    const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
    return String(str).replace(/[&<>"']/g, (m) => map[m]);
  }
  ```
- Direct `innerHTML` assignment of raw API responses without escaping is strictly avoided.

### 5.3 Cross-Origin Resource Sharing (CORS)
- CORS origin matching uses a strict whitelist (`CORS_ALLOWED_ORIGINS` in `.env`).
- In production, wildcard `*` origins are disallowed when credentials/Authorization headers are transmitted.
- Preflight `OPTIONS` requests are handled cleanly with `204 No Content` and appropriate security headers.

---

## 6. Rate Limiting & Abuse Prevention

DairyMitra implements database-backed rate limiting to defend against automated brute-force attacks:
- **Login Attempts**: Maximum 5 failed attempts per IP address/mobile within a 15-minute sliding window (`AUTH_RATE_LIMIT_MAX_ATTEMPTS=5`).
- **OTP Generation**: Maximum 5 OTP requests per 15-minute window (`OTP_RATE_LIMIT_MAX_REQUESTS=5`) with a mandatory 60-second cooldown between requests.
- **Manual Payment Submissions**: Maximum 3 pending verification requests per farmer to prevent queue flooding.

---

## 7. Sensitive Log Redaction

The application logger (`backend/storage/logs/`) implements automatic recursive redaction:
- Fields named `password`, `password_hash`, `token`, `otp`, `otp_hash`, `smtp_password`, `secret`, and `authorization` are replaced with `[REDACTED]` before writing to disk.
- Log directories are outside the Apache document root or protected with `Require all denied`.

---

## 8. Third-Party Integrations Policy

Per project governance, third-party services are never faked or mocked in production:
- **Email Delivery (SMTP)**: Configured exclusively through `backend/.env`. If SMTP credentials are invalid or missing, `MailService` returns `otp_sent: false` with clear diagnostics.
- **Payment Gateways (Razorpay)**: Automated online checkout is disabled until verified live keys and webhook secrets are configured. Manual UPI / Bank Transfer payment verification is available as the primary payment method.
- **OCR Processing**: Automatically falls back to manual entry when an external OCR API key or local Tesseract binary is not installed, prompting the farmer transparently.

---

## 9. Production Deployment Hardening Checklist

When transitioning DairyMitra from local XAMPP to a production Linux/Cloud server (e.g., Ubuntu + Nginx / Apache + MySQL):

| Category | Requirement | Verification Action |
|---|---|---|
| **Environment** | Set `APP_ENV=production` and `APP_DEBUG=false` | Ensures fatal error stack traces and database credentials are never rendered in HTTP responses. |
| **Secrets** | Generate a unique 64-char `APP_SECRET` | Run `php -r "echo bin2hex(random_bytes(32));"` and update `APP_SECRET` in `backend/.env`. |
| **HTTPS** | Enforce TLS 1.3 with Let's Encrypt | Configure HTTP-to-HTTPS 301 redirection and HSTS (`Strict-Transport-Security`). |
| **Web Root** | Point DocumentRoot to `backend/public/` | Never expose the parent `backend/` directory or root project folder as the web server document root in production. |
| **Database** | Create dedicated unprivileged MySQL user | Create a `dairymitra_user` granted only `SELECT, INSERT, UPDATE, DELETE` on `dairymitra_db` (no `DROP` or `SUPER` privileges). |
| **File Permissions** | Restrict directory ownership | Set web files to `chmod 644 / chmod 755`, with `chown -R www-data:www-data` applied only to `storage/logs/` and `public/uploads/`. |
| **Firewall** | Restrict MySQL port 3306 | Ensure MySQL listens on `127.0.0.1` only and is not accessible from the public internet. |
