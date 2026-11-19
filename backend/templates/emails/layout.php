<?php
declare(strict_types=1);

/**
 * Shared Responsive HTML Email Layout for DairyMitra
 *
 * @param array{
 *   preheader: string,
 *   heading: string,
 *   recipient_name: string,
 *   intro: string,
 *   otp: string,
 *   expiry_minutes: int,
 *   security_note: string,
 *   footer_note?: string
 * } $vars
 */
return static function (array $vars): string {
    $preheader = htmlspecialchars($vars['preheader'], ENT_QUOTES, 'UTF-8');
    $heading = htmlspecialchars($vars['heading'], ENT_QUOTES, 'UTF-8');
    $recipientName = htmlspecialchars($vars['recipient_name'] ?: 'DairyMitra Farmer', ENT_QUOTES, 'UTF-8');
    $intro = htmlspecialchars($vars['intro'], ENT_QUOTES, 'UTF-8');
    $otp = htmlspecialchars($vars['otp'], ENT_QUOTES, 'UTF-8');
    $expiryMinutes = (int) $vars['expiry_minutes'];
    $securityNote = htmlspecialchars($vars['security_note'], ENT_QUOTES, 'UTF-8');
    $footerNote = htmlspecialchars(
        $vars['footer_note'] ?? 'This is an automated security email from DairyMitra. Please do not reply.',
        ENT_QUOTES,
        'UTF-8'
    );
    $year = date('Y');

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$heading} - DairyMitra</title>
</head>
<body style="margin:0;padding:0;background-color:#f0fdf4;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1f2937;">
  <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{$preheader}</div>
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f0fdf4;padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #dcfce7;box-shadow:0 4px 16px rgba(21,128,61,0.08);">
          <!-- Header -->
          <tr>
            <td style="background:linear-gradient(135deg,#15803d,#16a34a);padding:24px 28px;text-align:left;">
              <div style="font-size:22px;font-weight:700;color:#ffffff;letter-spacing:0.3px;">DairyMitra</div>
              <div style="font-size:13px;color:#dcfce7;margin-top:4px;">Smart Dairy Management Platform for Indian Farmers</div>
            </td>
          </tr>
          <!-- Body -->
          <tr>
            <td style="padding:28px;">
              <h1 style="margin:0 0 12px 0;font-size:20px;line-height:1.3;color:#14532d;">{$heading}</h1>
              <p style="margin:0 0 14px 0;font-size:15px;line-height:1.6;color:#374151;">Namaste {$recipientName},</p>
              <p style="margin:0 0 22px 0;font-size:15px;line-height:1.6;color:#374151;">{$intro}</p>

              <!-- OTP Box -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 22px 0;">
                <tr>
                  <td align="center" style="background-color:#f0fdf4;border:2px dashed #16a34a;border-radius:10px;padding:18px 16px;">
                    <div style="font-size:12px;text-transform:uppercase;letter-spacing:1.2px;color:#15803d;font-weight:600;margin-bottom:8px;">One-Time Verification Code (OTP)</div>
                    <div style="font-size:34px;font-weight:800;letter-spacing:10px;color:#14532d;font-family:'Courier New',Courier,monospace;">{$otp}</div>
                    <div style="font-size:13px;color:#166534;margin-top:10px;">Valid for <strong>{$expiryMinutes} minutes</strong> only</div>
                  </td>
                </tr>
              </table>

              <!-- Security Warning -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#fffbeb;border-left:4px solid #f59e0b;border-radius:6px;margin-bottom:20px;">
                <tr>
                  <td style="padding:12px 14px;font-size:13px;line-height:1.5;color:#92400e;">
                    <strong>Security Notice:</strong> {$securityNote}
                  </td>
                </tr>
              </table>

              <p style="margin:0;font-size:13px;line-height:1.6;color:#6b7280;">{$footerNote}</p>
            </td>
          </tr>
          <!-- Footer -->
          <tr>
            <td style="background-color:#f9fafb;padding:16px 28px;border-top:1px solid #e5e7eb;text-align:center;font-size:12px;color:#6b7280;">
              &copy; {$year} DairyMitra. Empowering Indian Dairy Farmers.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
};
