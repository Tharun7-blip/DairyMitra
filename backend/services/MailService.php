<?php
declare(strict_types=1);

namespace DairyMitra\Services;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Real SMTP Email Delivery Service via PHPMailer (Composer)
 *
 * Security & Integrity Guarantees:
 * - Never fakes email delivery when SMTP is unconfigured or fails.
 * - Never logs plaintext OTPs or SMTP credentials.
 * - Uses environment variables exclusively for SMTP credentials.
 */
class MailService
{
    private array $mailConfig;
    /** @var callable|null Optional transport callback used strictly in automated test suites */
    private $testTransport;

    public function __construct(?array $mailConfig = null, ?callable $testTransport = null)
    {
        if ($mailConfig === null) {
            $appConfig = require dirname(__DIR__) . '/config/app.php';
            $mailConfig = $appConfig['mail'] ?? [];
        }
        $this->mailConfig = $mailConfig;
        $this->testTransport = $testTransport;
    }

    /**
     * Checks whether real SMTP settings are configured (rejecting example placeholders).
     */
    public function isConfigured(): bool
    {
        $host = trim((string) ($this->mailConfig['host'] ?? ''));
        $port = (int) ($this->mailConfig['port'] ?? 0);
        $fromAddress = trim((string) ($this->mailConfig['from_address'] ?? ''));
        $username = trim((string) ($this->mailConfig['username'] ?? ''));
        $password = trim((string) ($this->mailConfig['password'] ?? ''));

        $placeholders = [
            '',
            'smtp.example.com',
            'your_smtp_username',
            'your_smtp_password_or_app_password',
            'no-reply@dairymitra.example.com',
        ];

        if (in_array($host, $placeholders, true) || $port <= 0) {
            return false;
        }

        if (in_array($fromAddress, $placeholders, true) || filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        // Local dev relays (e.g., localhost/127.0.0.1 Mailpit/Mailhog on port 1025) may not require auth
        $isLocalRelay = in_array(strtolower($host), ['localhost', '127.0.0.1'], true);
        if (!$isLocalRelay) {
            if (in_array($username, $placeholders, true) || in_array($password, $placeholders, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Returns true if either a real SMTP config is present (with PHPMailer) or an automated test transport is attached.
     */
    public function canAttemptDelivery(): bool
    {
        if ($this->testTransport !== null) {
            return true;
        }
        return class_exists(PHPMailer::class) && $this->isConfigured();
    }

    /**
     * Sends an HTML + plain-text email over configured SMTP.
     *
     * @return array{sent: bool, code: ?string, error: ?string}
     */
    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): array {
        $toEmail = strtolower(trim($toEmail));
        if (filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
            return [
                'sent' => false,
                'code' => 'invalid_recipient',
                'error' => 'Invalid recipient email address.',
            ];
        }

        // Automated unit test transport hook (never active in production HTTP requests)
        if ($this->testTransport !== null) {
            $result = ($this->testTransport)([
                'to_email' => $toEmail,
                'to_name' => $toName,
                'subject' => $subject,
                'html' => $htmlBody,
                'text' => $textBody,
            ]);
            if (is_array($result) && array_key_exists('sent', $result)) {
                return [
                    'sent' => (bool) $result['sent'],
                    'code' => $result['code'] ?? null,
                    'error' => $result['error'] ?? null,
                ];
            }
            return ['sent' => (bool) $result, 'code' => $result ? null : 'smtp_send_failed', 'error' => $result ? null : 'Test transport rejected email.'];
        }

        if (!class_exists(PHPMailer::class)) {
            app_log('error', 'PHPMailer library is not installed via Composer');
            return [
                'sent' => false,
                'code' => 'phpmailer_missing',
                'error' => 'Email delivery service is unavailable (PHPMailer not installed). Run composer install in backend/.',
            ];
        }

        if (!$this->isConfigured()) {
            app_log('warning', 'SMTP email delivery skipped because SMTP credentials are not configured', [
                'recipient_domain' => substr(strrchr($toEmail, '@') ?: '', 1),
            ]);
            return [
                'sent' => false,
                'code' => 'smtp_not_configured',
                'error' => 'Email delivery is not configured on this server. Configure SMTP settings in backend/.env to send OTP emails.',
            ];
        }

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->CharSet = 'UTF-8';
            $mail->Host = (string) $this->mailConfig['host'];
            $mail->Port = (int) $this->mailConfig['port'];
            $mail->Timeout = 15;

            $username = trim((string) ($this->mailConfig['username'] ?? ''));
            $password = (string) ($this->mailConfig['password'] ?? '');
            if ($username !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $username;
                $mail->Password = $password;
            } else {
                $mail->SMTPAuth = false;
            }

            $encryption = strtolower(trim((string) ($this->mailConfig['encryption'] ?? 'tls')));
            if ($encryption === 'ssl' || $encryption === 'smtps') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption === 'tls' || $encryption === 'starttls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            }

            $fromAddress = (string) $this->mailConfig['from_address'];
            $fromName = (string) ($this->mailConfig['from_name'] ?: 'DairyMitra');
            $mail->setFrom($fromAddress, $fromName);
            $mail->addAddress($toEmail, $toName);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $textBody;

            $sent = $mail->send();
            if (!$sent) {
                app_log('error', 'PHPMailer send() returned false', [
                    'recipient_domain' => substr(strrchr($toEmail, '@') ?: '', 1),
                ]);
                return [
                    'sent' => false,
                    'code' => 'smtp_send_failed',
                    'error' => 'Failed to deliver email via SMTP. Please try again shortly.',
                ];
            }

            return [
                'sent' => true,
                'code' => null,
                'error' => null,
            ];
        } catch (PHPMailerException $e) {
            // Log transport error safely without leaking credentials or OTP body
            app_log('error', 'SMTP email delivery failed', [
                'recipient_domain' => substr(strrchr($toEmail, '@') ?: '', 1),
                'smtp_error' => $e->getMessage(),
            ]);
            return [
                'sent' => false,
                'code' => 'smtp_send_failed',
                'error' => 'Unable to deliver verification email via SMTP. Please verify SMTP settings or try again later.',
            ];
        } catch (\Throwable $e) {
            app_log('error', 'Unexpected email delivery error', [
                'error' => $e->getMessage(),
            ]);
            return [
                'sent' => false,
                'code' => 'smtp_send_failed',
                'error' => 'Unable to deliver verification email at this time.',
            ];
        }
    }
}
