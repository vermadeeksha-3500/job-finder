<?php
/**
 * Portal Email Helper (PHPMailer Manual Integration - No Composer)
 * Loads PHPMailer from includes/phpmailer/ aur config/mail.php se SMTP settings use karta hai.
 */

require_once __DIR__ . '/../config/mail.php';

if (!function_exists('portal_base_url_full')) {
    /**
     * Email links ke liye full scheme + host + BASE_URL return karta hai.
     */
    function portal_base_url_full(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        return $scheme . '://' . $host . rtrim(BASE_URL, '/');
    }
}

if (!function_exists('build_portal_email_html')) {
    /**
     * Clean, branded HTML email template wrapper banata hai.
     */
    function build_portal_email_html(string $subject, string $bodyHtml): string
    {
        $siteName = htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8');
        $safeSubject = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
        $year = date('Y');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{$safeSubject}</title>
</head>
<body style="margin:0;padding:0;background-color:#F8FAFC;font-family:Arial,Helvetica,sans-serif;color:#0F172A;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F8FAFC;padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#FFFFFF;border:1px solid #E2E8F0;border-radius:12px;overflow:hidden;">
          <tr>
            <td style="background:#2563EB;padding:20px 28px;color:#FFFFFF;font-size:20px;font-weight:700;">
              {$siteName}
            </td>
          </tr>
          <tr>
            <td style="padding:28px;font-size:15px;line-height:1.6;color:#334155;">
              {$bodyHtml}
            </td>
          </tr>
          <tr>
            <td style="background:#F8FAFC;padding:16px 28px;border-top:1px solid #E2E8F0;font-size:12px;color:#64748B;text-align:center;">
              &copy; {$year} {$siteName}. This is an automated notification.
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
}

if (!function_exists('send_portal_email')) {
    /**
     * PHPMailer ke zariye SMTP email send karta hai; failures ko gracefully log karta hai.
     */
    function send_portal_email(
        string $toEmail,
        string $toName,
        string $subject,
        string $bodyHtml,
        string $altBody = ''
    ): bool {
        if (!MAIL_ENABLED) {
            return false;
        }

        $toEmail = trim($toEmail);
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $phpMailerDir = __DIR__ . '/phpmailer';
        $exceptionFile = $phpMailerDir . '/Exception.php';
        $mailerFile = $phpMailerDir . '/PHPMailer.php';
        $smtpFile = $phpMailerDir . '/SMTP.php';

        if (!is_file($exceptionFile) || !is_file($mailerFile) || !is_file($smtpFile)) {
            error_log('PHPMailer files missing in includes/phpmailer/ (Exception.php, PHPMailer.php, SMTP.php).');
            return false;
        }

        require_once $exceptionFile;
        require_once $mailerFile;
        require_once $smtpFile;

        if (SMTP_AUTH && (SMTP_USERNAME === '' || SMTP_PASSWORD === '')) {
            error_log('SMTP credentials not configured in config/mail.php; skipping email to ' . $toEmail);
            return false;
        }

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->Port = (int) SMTP_PORT;
            $mail->SMTPAuth = (bool) SMTP_AUTH;

            if (SMTP_AUTH) {
                $mail->Username = SMTP_USERNAME;
                $mail->Password = SMTP_PASSWORD;
            }

            $enc = strtolower((string) SMTP_ENCRYPTION);
            if ($enc === 'ssl' || $enc === 'smtps') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($enc === 'tls' || $enc === 'starttls') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            }

            $mail->CharSet = 'UTF-8';
            $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
            $mail->addAddress($toEmail, $toName);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = build_portal_email_html($subject, $bodyHtml);
            $mail->AltBody = $altBody !== '' ? $altBody : trim(strip_tags(str_replace(['<br>', '<br/>', '</p>'], "\n", $bodyHtml)));

            return $mail->send();
        } catch (\Throwable $e) {
            error_log('PHPMailer send error (' . $toEmail . '): ' . $e->getMessage());
            return false;
        }
    }
}
