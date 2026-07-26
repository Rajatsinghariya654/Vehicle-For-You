<?php
/**
 * includes/Mailer.php
 * Small wrapper around PHPMailer so the rest of the app can just call
 * Mailer::send($to, $toName, $subject, $htmlBody) without worrying
 * about SMTP setup, and without breaking anything if email isn't
 * configured yet (config/mail.php 'enabled' => false).
 */

require_once __DIR__ . '/../lib/PHPMailer/Exception.php';
require_once __DIR__ . '/../lib/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/../lib/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

class Mailer
{
    private static ?array $config = null;

    private static function config(): array
    {
        if (self::$config === null) {
            self::$config = require __DIR__ . '/../config/mail.php';
        }
        return self::$config;
    }

    public static function isEnabled(): bool
    {
        $cfg = self::config();
        return !empty($cfg['enabled'])
            && !empty($cfg['username'])
            && !empty($cfg['password'])
            && $cfg['username'] !== 'yourbusiness@gmail.com';
    }

    /**
     * Sends an HTML email. Returns true on success, false otherwise.
     * Never throws — logs failures instead so a broken mail server
     * never breaks a booking/payment flow.
     */
    public static function send(string $toEmail, string $toName, string $subject, string $htmlBody): bool
    {
        if (!self::isEnabled()) {
            self::log("Email skipped (mail not configured): [$subject] to $toEmail");
            return false;
        }

        $cfg = self::config();
        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host       = $cfg['host'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $cfg['username'];
            $mail->Password   = $cfg['password'];
            $mail->SMTPSecure = $cfg['encryption'] === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = (int) $cfg['port'];
            $mail->Timeout    = 10; // seconds — never let a slow/unreachable mail server hang a booking/payment flow
            $mail->SMTPKeepAlive = false;

            $mail->setFrom($cfg['from_email'], $cfg['from_name']);
            $mail->addAddress($toEmail, $toName);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody  = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody));

            $mail->send();
            return true;
        } catch (PHPMailerException|Exception $e) {
            self::log("Email FAILED: [$subject] to $toEmail — " . $mail->ErrorInfo);
            return false;
        }
    }

    private static function log(string $line): void
    {
        try {
            file_put_contents(
                __DIR__ . '/../email_logs.txt',
                '[' . date('Y-m-d H:i:s') . '] ' . $line . PHP_EOL,
                FILE_APPEND
            );
        } catch (Throwable $e) {
            // Even logging is best-effort.
        }
    }

    /** Simple, consistent HTML wrapper so every email looks branded. */
    public static function wrap(string $title, string $bodyHtml): string
    {
        return '
        <div style="font-family: Arial, sans-serif; max-width: 560px; margin: 0 auto; background:#f8fafc; padding: 24px;">
          <div style="background:#111827; padding: 20px 24px; border-radius: 12px 12px 0 0;">
            <span style="color:#fff; font-size: 20px; font-weight: 800;">Vehicle <span style="color:#f59e0b;">For You</span></span>
          </div>
          <div style="background:#fff; padding: 28px 24px; border-radius: 0 0 12px 12px; border: 1px solid #e2e8f0; border-top:none;">
            <h2 style="margin:0 0 16px; color:#111827;">' . htmlspecialchars($title) . '</h2>
            ' . $bodyHtml . '
          </div>
          <p style="text-align:center; color:#94a3b8; font-size:12px; margin-top:16px;">
            Vehicle For You &middot; Drive Your Dream
          </p>
        </div>';
    }
}
