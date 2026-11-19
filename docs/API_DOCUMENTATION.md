# DairyMitra — REST API Documentation (`/api/v1`)

- **Local Base URL**: `http://localhost/DairyMitra/backend/public/api/v1`
- **Content-Type**: `application/json` (except `POST /slips/ocr` which uses `multipart/form-data`)
- **Authentication Header**: `Authorization: Bearer <token>`
- **Optional Client Header**: `X-Client-Type: web | mobile | api`

### Standard JSON Response Envelope

**Success**:
```json
{
  "success": true,
  "message": "Milk record saved successfully.",
  "data": {}
}
```

**Error**:
```json
{
  "success": false,
  "message": "Validation failed",
  "errors": {
    "quantity_litres": "Quantity litres is required"
  }
}
```

**Common HTTP Status Codes**: `200 OK`, `201 Created`, `400 Bad Request`, `401 Unauthorized`, `403 Forbidden`, `404 Not Found`, `405 Method Not Allowed`, `409 Conflict`, `422 Unprocessable Entity`, `429 Too Many Requests`, `503 Service Unavailable`.

---

## 0. System Health

### `GET /health`
- **Auth**: Public
- **Response (`200`)**:
```json
{
  "success": true,
  "message": "DairyMitra API is healthy",
  "data": {
    "service": "DairyMitra",
    "version": "1.0.0",
    "environment": "development",
    "timezone": "Asia/Kolkata",
    "server_time": "2026-11-18 12:00:00",
    "database": "connected"
  }
}
```
- **Errors**: `503` if database is unreachable.

---

## 1. Authentication

### `POST /auth/register`
- **Auth**: Public (Rate-limited)
- **Required Fields**: `full_name`, `mobile` (10-digit Indian), `email`, `password` (min 8 chars with letters & digits), `confirm_password`.
- **Optional Fields**: `village`, `taluka`, `district`, `state`, `pincode`, `dairy_name`, `preferred_language`.
- **Example Request**:
```json
{
  "full_name": "Ramesh Patil",
  "mobile": "9822011223",
  "email": "ramesh.patil@example.com",
  "password": "DairyPass2026",
  "confirm_password": "DairyPass2026",
  "village": "Baramati",
  "district": "Pune",
  "state": "Maharashtra"
}
```
- **Example Response (`201`)**:
```json
{
  "success": true,
  "message": "Registration successful. A 6-digit verification OTP has been sent to your email address.",
  "data": {
    "user": { "id": 25, "farmer_id": 14, "farmer_code": "DM-2611-A1B2C3", "status": "pending_verification", "email_verified": false },
    "requires_email_verification": true,
    "masked_email": "ra******l@example.com",
    "otp_sent": true,
    "expires_in_seconds": 300,
    "resend_cooldown_seconds": 60
  }
}
```
- **Errors**: `422` validation failed, `409` duplicate mobile/email, `429` rate limited.

### `POST /auth/login`
- **Auth**: Public (Rate-limited)
- **Required Fields**: `mobile`, `password`. Optional: `device_name`.
- **Example Response (`200`)**:
```json
{
  "success": true,
  "message": "Login successful.",
  "data": {
    "token": "<64-char-hex-bearer-token>",
    "token_type": "Bearer",
    "expires_at": "2026-11-25 12:00:00",
    "user": { "id": 25, "full_name": "Ramesh Patil", "role": "farmer", "is_demo": false, "email_verified": true },
    "subscription": { "plan_code": "free", "plan_name": "Free Plan", "is_premium": false, "status": "active" }
  }
}
```
- **Errors**: `401` invalid mobile/password, `403` pending email verification / suspended / inactive, `429` rate limited.

### `POST /auth/demo-login`
- **Auth**: Public (Rate-limited; respects admin `demo_login_enabled` setting)
- **Optional Fields**: `device_name`.
- **Purpose**: Authenticates as Demo Farmer (`is_demo = 1`, `demo_scope = 'farmer'`) viewing sample dairy records (`DM-DEMO-0001`).
- **Example Response (`200`)**:
```json
{
  "success": true,
  "message": "Signed in to the DairyMitra Demo Account (read-only mode).",
  "data": {
    "token": "<64-char-hex-demo-token>",
    "token_type": "Bearer",
    "expires_at": "2026-11-18 14:00:00",
    "is_demo": true,
    "demo_scope": "farmer",
    "read_only": true,
    "session_type": "demo",
    "demo_notice": "You are viewing the DairyMitra Demo Account (read-only). Create a free account to manage your own dairy records.",
    "user": { "farmer_code": "DM-DEMO-0001", "is_demo": true }
  }
}
```
- **Errors**: `403` demo login disabled by admin, `429` rate limited, `503` demo account not seeded.

### `POST /admin/demo-login`
- **Auth**: Public (Rate-limited)
- **Optional Fields**: `device_name`.
- **Purpose**: Authenticates as Demo Admin (`is_demo = 1`, `demo_scope = 'admin'`) viewing fictional platform metrics without exposing real farmer PII.
- **Example Response (`200`)**:
```json
{
  "success": true,
  "message": "Signed in to DairyMitra Demo Admin Console (read-only mode).",
  "data": {
    "token": "<64-char-hex-demo-token>",
    "token_type": "Bearer",
    "expires_at": "2026-11-18 14:00:00",
    "is_demo": true,
    "demo_scope": "admin",
    "read_only": true,
    "user": { "full_name": "Demo Platform Admin", "role": "admin", "is_demo": true }
  }
}
```
- **Errors**: `403` demo admin login disabled, `429` rate limited.

### `POST /auth/logout`
- **Auth**: Bearer Token (`AuthMiddleware`)
- **Optional Fields**: `logout_all` (boolean, default `false` — revokes only current device token).
- **Response (`200`)**: `{ "success": true, "message": "Logged out successfully.", "data": { "revoked_sessions": 1 } }`

### `GET /auth/me`
- **Auth**: Bearer Token (`AuthMiddleware`)
- **Response (`200`)**: Returns sanitized `user` + `subscription` summary.
- **Errors**: `401` invalid/expired/revoked token, `403` unverified farmer account.

---

## 2. Email OTP Verification, Password Recovery & Email Change

### `POST /auth/verify-email`
- **Auth**: Public (Rate-limited)
- **Required Fields**: `email`, `otp` (6 numeric digits).
- **Response (`200`)**: Marks `email_verified = 1` and `status = 'active'`.
- **Errors**: `400` (`otp_invalid`, `otp_expired`, `otp_max_attempts`, `otp_not_found`), `422` format error, `429` rate limited.

### `POST /auth/resend-email-otp`
- **Auth**: Public (60s cooldown + rate limit)
- **Required Fields**: `email`.
- **Response (`200`)**: Invalidates previous active OTPs and sends a fresh 6-digit OTP; returns `masked_email`, `expires_in_seconds`, `resend_cooldown_seconds`.
- **Errors**: `400` ineligible/already verified, `429` cooldown active (`retry_after`), `503` SMTP unconfigured/failed.

### `POST /auth/forgot-password`
- **Auth**: Public (IP rate-limited, non-enumerating)
- **Required Fields**: `email`.
- **Response (`200`)**: Generic message `"If an active DairyMitra account is registered with this email address, a 6-digit password recovery OTP has been sent."`
- **Errors**: `422` invalid email, `429` rate limited/cooldown, `503` SMTP unconfigured/failed.

### `POST /auth/verify-reset-otp`
- **Auth**: Public (Rate-limited)
- **Required Fields**: `email`, `otp`.
- **Response (`200`)**: Returns single-use 15-minute `reset_token` (`expires_in_seconds: 900`).
- **Errors**: `400` invalid/expired OTP, `429` rate limited.

### `POST /auth/reset-password`
- **Auth**: Public
- **Required Fields**: `email`, `reset_token`, `new_password`, `confirm_password`.
- **Response (`200`)**: Hashes new password, consumes `reset_token`, invalidates reset OTPs, and revokes all active user sessions (`revoked_sessions`).
- **Errors**: `400` invalid/expired `reset_token`, `422` weak/mismatched password.

### `POST /auth/change-email`
- **Auth**: Bearer Token (`AuthMiddleware`, `DemoReadOnlyMiddleware`)
- **Required Fields**: `new_email`.
- **Response (`200`)**: Sends 6-digit OTP to `new_email`, stores `pending_email`, keeps existing verified email active.
- **Errors**: `403` demo account, `409` duplicate email, `422` same/invalid email, `429` cooldown, `503` SMTP error.

### `POST /auth/verify-new-email`
- **Auth**: Bearer Token (`AuthMiddleware`, `DemoReadOnlyMiddleware`)
- **Required Fields**: `otp`. Optional: `new_email`.
- **Response (`200`)**: Atomically promotes `pending_email` to `email` and returns updated `user`.
- **Errors**: `400` invalid/expired OTP or no pending email, `403` demo account, `409` email claimed by another user.

---

## 3. Farmer Profiles & Dashboard

### `GET /farmers/dashboard`
- **Auth**: Bearer Token (`AuthMiddleware`)
- **Response (`200`)**: Returns `is_demo`, `read_only`, `demo_banner`, `farmer`, `summary` (total/morning/evening/today/monthly litres & ₹ income, total/monthly ₹ expenses, net profit, avg fat/SNF, unread notifications), `monthly_expenses_by_category`, `recent_milk_records`, `recent_expenses`, `subscription`.

### `GET /farmers/profile`
- **Auth**: Bearer Token (`AuthMiddleware`)
- **Response (`200`)**: Returns authenticated farmer's `user` profile and `subscription`.

### `PUT /farmers/profile`
- **Auth**: Bearer Token (`AuthMiddleware`, `DemoReadOnlyMiddleware`)
- **Optional Editable Fields**: `full_name`, `village`, `taluka`, `district`, `state`, `pincode` (6 digits), `dairy_name`, `cow_count`, `buffalo_count`, `default_rate_per_litre`, `preferred_language`.
- **Errors**: `403` demo account, `422` direct email overwrite blocked or validation error.

---

## 4. Milk Records

### `GET /milk`
- **Auth**: Bearer Token (`AuthMiddleware`)
- **Query Filters**: `session` (`morning`|`evening`), `from_date`, `to_date`, `search`, `limit`, `offset`.
- **Response (`200`)**: `{ records: [...], total, limit, offset }`.

### `GET /milk/summary`
- **Auth**: Bearer Token (`AuthMiddleware`)
- **Response (`200`)**: Overall, today, and monthly litres, ₹ income, avg fat, avg SNF.

### `GET /milk/{id}`
- **Auth**: Bearer Token (`AuthMiddleware`, ownership enforced)
- **Errors**: `404` if record does not belong to authenticated farmer.

### `POST /milk`
- **Auth**: Bearer Token (`AuthMiddleware`, `DemoReadOnlyMiddleware`)
- **Required Fields**: `record_date` (`YYYY-MM-DD`), `session` (`morning`|`evening`), `quantity_litres`, `rate_per_litre`.
- **Optional Fields**: `fat_percentage`, `snf_percentage`, `notes`, `client_uuid` (idempotent offline sync duplicate guard).
- **Response (`201`)**: Server calculates `total_amount = round(quantity_litres * rate_per_litre, 2)` and returns `{ record }`.
- **Errors**: `403` demo account, `422` validation failed.

### `PUT /milk/{id}` & `DELETE /milk/{id}`
- **Auth**: Bearer Token (`AuthMiddleware`, `DemoReadOnlyMiddleware`, ownership enforced)
- **Responses**: `200 OK`, `403` demo account, `404` not found, `422` validation failed.

---

## 5. Manual Milk Slips (FREE)

### `GET /slips` & `GET /slips/{id}`
- **Auth**: Bearer Token (`AuthMiddleware`, ownership enforced)
- **Query Filters**: `entry_type` (`manual`|`ocr`), `session`, `from_date`, `to_date`, `search`, `limit`, `offset`.

### `POST /slips/manual`
- **Auth**: Bearer Token (`AuthMiddleware`, `DemoReadOnlyMiddleware` — **FREE, no Premium required**)
- **Required Fields**: `slip_date`, `session`, `quantity_litres`, `rate_per_litre`. Optional: `fat_percentage`, `snf_percentage`, `notes`, `client_uuid`.
- **Response (`201`)**: Atomically creates both `milk_records` and `slips` rows and returns `{ slip }`.

### `PUT /slips/{id}` & `DELETE /slips/{id}`
- **Auth**: Bearer Token (`AuthMiddleware`, `DemoReadOnlyMiddleware`, ownership enforced)

---

## 6. OCR Slip Scanning (PREMIUM-ONLY)

### `POST /slips/ocr`
- **Auth**: Bearer Token (`AuthMiddleware`, `DemoReadOnlyMiddleware`, **`SubscriptionMiddleware`**)
- **Content-Type**: `multipart/form-data` with field `slip_image` (JPG, PNG, or WEBP, max 5 MB).
- **Responses**:
  - `200`: Returns `image_path`, `extracted`, and `raw_text` when an OCR provider is configured and extraction succeeds.
  - `403`: Free-plan farmer (`errors.subscription = "premium_required"`) or Demo account (`errors.demo_account = "read_only"`).
  - `422`: Missing or invalid image file.
  - `503`: OCR provider not configured (`errors.code = "ocr_not_configured"`).

---

## 7. Expenses

### `GET /expenses/categories`
- **Auth**: Bearer Token (`AuthMiddleware`)
- **Response (`200`)**: Returns all 7 categories (`cattle_feed`, `veterinary`, `medicine`, `labour`, `transportation`, `equipment`, `other`).

### `GET /expenses` & `GET /expenses/{id}`
- **Auth**: Bearer Token (`AuthMiddleware`, ownership enforced)
- **Query Filters**: `category`, `from_date`, `to_date`, `search`, `limit`, `offset`.

### `POST /expenses`, `PUT /expenses/{id}`, `DELETE /expenses/{id}`
- **Auth**: Bearer Token (`AuthMiddleware`, `DemoReadOnlyMiddleware`, ownership enforced)
- **Required Fields (`POST`/`PUT`)**: `expense_date`, `category`, `amount`. Optional: `description`, `payment_mode` (`cash`|`upi`|`bank_transfer`|`other`), `client_uuid`.

---

## 8. Reports & CSV Export

All endpoints require Bearer Token (`AuthMiddleware`):
- `GET /reports/daily?date=YYYY-MM-DD`
- `GET /reports/weekly?to_date=YYYY-MM-DD&from_date=YYYY-MM-DD`
- `GET /reports/monthly?month=YYYY-MM`
- `GET /reports/summary?from_date=YYYY-MM-DD&to_date=YYYY-MM-DD`
- `GET /reports/export?from_date=YYYY-MM-DD&to_date=YYYY-MM-DD` → returns `text/csv; charset=utf-8` (with UTF-8 BOM for ₹ Excel compatibility).

---

## 9. Subscriptions & Payments

- `GET /subscriptions/plans` — Public list of active Free & Premium plans.
- `GET /subscriptions/status` — Auth required; active plan & expiry for authenticated farmer.
- `GET /subscriptions/payments` — Auth required; verified payment history for authenticated farmer.
- `GET /subscriptions/payment-details` — Public / Farmer endpoint returning active UPI QR URL, UPI ID, Bank Transfer details (Account holder, Bank, Account number, IFSC), and instructions.
- `POST /subscriptions/manual-payment` — Auth + `DemoReadOnlyMiddleware`. Multipart submission of manual payment receipt: `plan_code`, `payment_method` (`upi` | `bank_transfer`), `utr_number`, `amount`, and `payment_screenshot` image file (JPG, PNG, WEBP <= 5MB). Runs payment OCR comparison and stores request in `pending_review`.
- `GET /subscriptions/my-payment-requests` — Auth required; returns list of submitted manual payment requests with status (`pending_review`, `approved`, `rejected`), UTR, submitted amount, and rejection reasons.
- `POST /subscriptions/orders` — Auth + `DemoReadOnlyMiddleware`; returns `503` (`payment_provider_not_configured`) until real payment gateway keys are configured.
- `POST /subscriptions/verify-payment` — Auth + `DemoReadOnlyMiddleware`; verifies Razorpay payment signature before activation.

---

## 10. Notifications

- `GET /notifications?limit=50` — Auth required; returns `{ notifications, unread_count }`.
- `PATCH /notifications/{id}/read` — Auth + `DemoReadOnlyMiddleware`.
- `PATCH /notifications/read-all` — Auth + `DemoReadOnlyMiddleware`.

---

## 11. Administrator APIs

All routes under `/api/v1/admin/*` strictly require `AuthMiddleware` + `AdminMiddleware` (`401` if unauthenticated, `403` for farmer or demo sessions):

| Method | Endpoint | Purpose |
|---|---|---|
| `GET` | `/admin/me` | Verify active administrator session |
| `GET` | `/admin/dashboard` | Platform KPIs (real farmers, verified count, active Premium, revenue, milk volume, demo sessions) |
| `GET` | `/admin/farmers` | Search & filter registered farmers (`search`, `status`, `verified`, `limit`, `offset`) |
| `GET` | `/admin/farmers/{id}` | Inspect single farmer profile, dairy stats & subscription |
| `PUT` | `/admin/farmers/{id}/status` | Update status (`active` \| `inactive` \| `suspended`); revokes active tokens on suspend/deactivate |
| `GET` | `/admin/subscriptions` | View plans, farmer subscriptions & payment transactions |
| `POST` | `/admin/subscriptions/assign` | Admin-authorized plan grant (`farmer_id`, `plan_code`, `admin_notes`) without fake payments |
| `GET` | `/admin/payment-requests` | Filterable list of farmer payment submissions (`status`, `ocr_status`, `search`, `limit`, `offset`) |
| `GET` | `/admin/payment-requests/{id}` | Detailed inspection of single payment request with zoomable screenshot & OCR UTR detection |
| `POST` | `/admin/payment-requests/{id}/approve` | Approve payment request (`confirm_verified: true`, `admin_notes`); atomically activates subscription, logs payment, and notifies farmer |
| `POST` | `/admin/payment-requests/{id}/reject` | Reject payment request (`rejection_reason`, `admin_notes`); records reason and sends notification to farmer |
| `GET` | `/admin/payment-settings` | View current UPI ID, QR code path, bank account details & payment method toggles |
| `POST` | `/admin/payment-settings` | Update UPI ID, bank details, instructions, toggles, and upload new UPI QR image |
| `GET` | `/admin/reports` | Monthly registrations, monthly milk volume, plan distribution & revenue breakdown |
| `POST` | `/admin/notifications/broadcast` | Send system announcement (`title`, `message`, `target`, optional `farmer_user_id`) |
| `GET` | `/admin/settings/demo-login` | Check whether public demo login is enabled |
| `PUT` | `/admin/settings/demo-login` | Toggle demo login (`{ "enabled": true \| false }`); disabling immediately revokes active demo sessions |
