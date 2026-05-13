<?php

use PHPMailer\PHPMailer\PHPMailer;

class EmailService {
    public function sendActivation(string $toEmail, string $displayName, string $activationUrl): array {
        $subject = 'Activate your Noternal account';
        $message = "Hi {$this->escape($displayName)}, thanks for joining Noternal. Confirm your email address to verify your account.";
        $footer = 'If the button does not work, copy and paste this link into your browser: ' . $activationUrl;
        $body = $this->emailTemplate(
            'Activate your Noternal account',
            $message,
            'Activate account',
            $activationUrl,
            $footer
        );
        $text = $this->textTemplate('Activate your Noternal account', strip_tags($message), $activationUrl, $footer);

        return $this->send($toEmail, $subject, $body, $text, $activationUrl);
    }

    public function sendResetOtp(string $toEmail, string $otp): array {
        $subject = 'Your Noternal password reset code';
        $message = "Use this OTP to reset your password: <strong>{$this->escape($otp)}</strong>. The code expires in 15 minutes.";
        $footer = 'If you did not request this password reset, you can ignore this email.';
        $body = $this->emailTemplate(
            'Reset your Noternal password',
            $message,
            'Open Noternal',
            frontend_base_url(),
            $footer
        );
        $text = $this->textTemplate('Reset your Noternal password', "Use this OTP to reset your password: {$otp}. The code expires in 15 minutes.", frontend_base_url(), $footer);

        return $this->send($toEmail, $subject, $body, $text, $otp);
    }

    private function send(string $toEmail, string $subject, string $htmlBody, string $textBody, string $previewValue): array {
        $autoload = __DIR__ . '/../vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }

        if (!class_exists(PHPMailer::class)) {
            return $this->handleUnavailableMailer($toEmail, $subject, $previewValue, 'PHPMailer is not installed. Run composer install in backend/.');
        }

        $settings = $this->gmailSmtpSettings();
        if ($settings['username'] === '' || $settings['password'] === '' || $settings['fromAddress'] === '') {
            return $this->handleUnavailableMailer($toEmail, $subject, $previewValue, 'Gmail SMTP settings are incomplete.');
        }
        if (!filter_var($settings['fromAddress'], FILTER_VALIDATE_EMAIL)) {
            return $this->handleUnavailableMailer($toEmail, $subject, $previewValue, 'MAIL_FROM_ADDRESS must be a valid email address.');
        }
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return $this->handleUnavailableMailer($toEmail, $subject, $previewValue, 'Recipient email address is invalid.');
        }

        $secureMode = $this->smtpSecureMode($settings['encryption']);
        if ($secureMode === null) {
            return $this->handleUnavailableMailer($toEmail, $subject, $previewValue, 'MAIL_ENCRYPTION must be tls, ssl, or none.');
        }

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $settings['host'];
            $mail->SMTPAuth = true;
            $mail->Username = $settings['username'];
            $mail->Password = $settings['password'];
            $mail->Port = $settings['port'];
            $mail->SMTPSecure = $secureMode;
            $mail->SMTPAutoTLS = $secureMode !== '';
            $mail->Timeout = $settings['timeout'];
            $mail->CharSet = 'UTF-8';

            $mail->setFrom($settings['fromAddress'], $settings['fromName']);
            $mail->addAddress($toEmail);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $textBody;
            $mail->send();
        } catch (Throwable $e) {
            return $this->handleUnavailableMailer($toEmail, $subject, $previewValue, 'Gmail SMTP delivery failed: ' . $e->getMessage());
        }

        return ['sent' => true, 'error' => null, 'provider' => 'gmail-smtp'];
    }

    private function gmailSmtpSettings(): array {
        $username = trim((string)($_ENV['MAIL_USERNAME'] ?? ''));

        return [
            'host' => trim((string)($_ENV['MAIL_HOST'] ?? 'smtp.gmail.com')) ?: 'smtp.gmail.com',
            'port' => max(1, (int)($_ENV['MAIL_PORT'] ?? 587)),
            'encryption' => strtolower(trim((string)($_ENV['MAIL_ENCRYPTION'] ?? 'tls')) ?: 'tls'),
            'username' => $username,
            'password' => (string)($_ENV['MAIL_PASSWORD'] ?? ''),
            'fromAddress' => trim((string)($_ENV['MAIL_FROM_ADDRESS'] ?? $username)),
            'fromName' => trim(str_replace(["\r", "\n"], '', (string)($_ENV['MAIL_FROM_NAME'] ?? 'Noternal'))) ?: 'Noternal',
            'timeout' => max(1, (int)($_ENV['MAIL_TIMEOUT'] ?? 10)),
        ];
    }

    private function smtpSecureMode(string $encryption): ?string {
        return match ($encryption) {
            'tls', 'starttls' => PHPMailer::ENCRYPTION_STARTTLS,
            'ssl', 'smtps' => PHPMailer::ENCRYPTION_SMTPS,
            'none', '' => '',
            default => null,
        };
    }

    private function handleUnavailableMailer(string $toEmail, string $subject, string $previewValue, string $reason): array {
        $this->writePreview($toEmail, $subject, $previewValue, $reason);

        if (filter_var($_ENV['MAIL_REQUIRE_DELIVERY'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException($reason);
        }

        return ['sent' => false, 'error' => $reason];
    }

    private function writePreview(string $toEmail, string $subject, string $previewValue, string $reason): void {
        $dir = __DIR__ . '/../storage/mail';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $line = sprintf(
            "[%s] To: %s | Subject: %s | Preview: %s | Reason: %s%s",
            date('Y-m-d H:i:s'),
            $toEmail,
            $subject,
            $previewValue,
            $reason,
            PHP_EOL
        );
        file_put_contents($dir . '/mail-preview.log', $line, FILE_APPEND);
    }

    private function emailTemplate(string $title, string $message, string $buttonText, string $buttonUrl, string $footer): string {
        $safeTitle = $this->escape($title);
        $safeButtonText = $this->escape($buttonText);
        $safeButtonUrl = $this->escape($buttonUrl);

        return <<<HTML
        <!doctype html>
        <html>
        <body style="margin:0;background:#f6f2ff;font-family:Arial,Helvetica,sans-serif;color:#242033;">
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:32px 16px;background:#f6f2ff;">
            <tr>
              <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #d9cbff;">
                  <tr>
                    <td style="background:#5d3fd3;color:#ffffff;padding:24px 28px;font-size:24px;font-weight:700;">Noternal</td>
                  </tr>
                  <tr>
                    <td style="padding:30px 28px;">
                      <h1 style="font-size:22px;margin:0 0 14px;color:#332266;">{$safeTitle}</h1>
                      <p style="font-size:15px;line-height:1.6;margin:0 0 24px;">{$message}</p>
                      <p style="margin:0 0 24px;">
                        <a href="{$safeButtonUrl}" style="display:inline-block;background:#5d3fd3;color:#ffffff;text-decoration:none;border-radius:999px;padding:12px 22px;font-weight:700;">{$safeButtonText}</a>
                      </p>
                      <p style="font-size:13px;line-height:1.6;color:#6b6380;margin:0;">{$this->escape($footer)}</p>
                    </td>
                  </tr>
                </table>
              </td>
            </tr>
          </table>
        </body>
        </html>
        HTML;
    }

    private function textTemplate(string $title, string $message, string $actionUrl, string $footer): string {
        return implode("\n\n", array_filter([
            $title,
            $message,
            $actionUrl,
            $footer,
        ]));
    }

    private function escape(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
