<?php
declare(strict_types=1);

// GoalPilot — PHPMailer (SMTP) helper
// - Configure SMTP via environment variables (recommended)
// - If PHPMailer or SMTP config is missing, sendEmail() returns false (no fatal errors)

require_once __DIR__ . '/db.php';

$autoload = __DIR__ . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function gp_mailer_config(): array
{
    $host = (string)(getenv('GP_SMTP_HOST') ?: '');
    $username = (string)(getenv('GP_SMTP_USERNAME') ?: '');
    $password = (string)(getenv('GP_SMTP_PASSWORD') ?: '');
    $portRaw = (string)(getenv('GP_SMTP_PORT') ?: '');
    $secure = (string)(getenv('GP_SMTP_SECURE') ?: 'tls'); // tls | ssl | none

  $authEnv = getenv('GP_SMTP_AUTH');
  $authRaw = (string)($authEnv === false ? '1' : $authEnv); // 1|0, true|false
  $auth = !in_array(strtolower(trim($authRaw)), ['0', 'false', 'no', 'off'], true);

    $fromEmail = (string)(getenv('GP_MAIL_FROM_EMAIL') ?: '');
    if ($fromEmail === '') {
        $hostName = (string)($_SERVER['HTTP_HOST'] ?? 'goalpilot.local');
        $fromEmail = 'noreply@' . preg_replace('/:\d+$/', '', $hostName);
    }

    return [
        'host' => $host,
        'username' => $username,
        'password' => $password,
        'port' => ($portRaw !== '' ? (int)$portRaw : 587),
        'secure' => strtolower(trim($secure)),
      'auth' => $auth,
        'from_email' => $fromEmail,
        'from_name' => (string)(getenv('GP_MAIL_FROM_NAME') ?: APP_NAME),
    ];
}

/**
 * Sends an HTML email via SMTP.
 */
function sendEmail(string $toEmail, string $toName, string $subject, string $htmlBody, ?string $plainText = null): bool
{
    if (!class_exists(PHPMailer::class)) {
        error_log('[GoalPilot] PHPMailer not installed. Run: composer require phpmailer/phpmailer');
        return false;
    }

    $cfg = gp_mailer_config();
  if ($cfg['host'] === '') {
    error_log('[GoalPilot] SMTP not configured. Set env GP_SMTP_HOST.');
    return false;
  }

  if ($cfg['auth'] && ($cfg['username'] === '' || $cfg['password'] === '')) {
    error_log('[GoalPilot] SMTP auth enabled but credentials missing. Set env GP_SMTP_USERNAME/GP_SMTP_PASSWORD (or set GP_SMTP_AUTH=0 for local debug SMTP).');
    return false;
  }

    $mail = new PHPMailer(true);

    try {
        $mail->CharSet = 'UTF-8';

        $mail->isSMTP();
        $mail->Host = $cfg['host'];
        $mail->SMTPAuth = (bool)$cfg['auth'];
        if ($cfg['auth']) {
          $mail->Username = $cfg['username'];
          $mail->Password = $cfg['password'];
        }

        if ($cfg['secure'] === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = $cfg['port'] ?: 465;
        } elseif ($cfg['secure'] === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $cfg['port'] ?: 587;
        } else {
            // No encryption (not recommended) — keep app functional for local demos.
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
            $mail->Port = $cfg['port'] ?: 25;
        }

        $mail->setFrom($cfg['from_email'], $cfg['from_name']);
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $plainText ?? strip_tags($htmlBody);

        $mail->send();
        return true;
    } catch (Throwable $e) {
        $err = $mail->ErrorInfo ?: $e->getMessage();
        error_log('[GoalPilot] Mailer error: ' . $err);
        return false;
    }
}

/**
 * Wraps content in a consistent GoalPilot email HTML shell.
 * Pass `$contentHtml` as already-constructed HTML (keep it simple).
 */
function emailTemplate(string $title, string $contentHtml): string
{
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $brand = htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8');

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$safeTitle}</title>
</head>
<body style="margin:0; padding:0; background:#f4f6f9; font-family: Arial, sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f9; padding: 32px 16px;">
    <tr>
      <td align="center">
        <table width="600" cellpadding="0" cellspacing="0" style="background:#ffffff; border-radius:8px; overflow:hidden; border:1px solid #e2e8f0;">

          <tr>
            <td style="background:#1e3a5f; padding:24px 32px;">
              <h1 style="margin:0; color:#ffffff; font-size:22px; font-weight:600; letter-spacing:0.5px;">{$brand}</h1>
              <p style="margin:4px 0 0; color:#94b8d9; font-size:13px;">Set. Track. Achieve.</p>
            </td>
          </tr>

          <tr>
            <td style="padding:32px;">
              <h2 style="margin:0 0 16px; color:#1e3a5f; font-size:18px; font-weight:600;">{$safeTitle}</h2>
              {$contentHtml}
            </td>
          </tr>

          <tr>
            <td style="background:#f8fafc; padding:20px 32px; border-top:1px solid #e2e8f0;">
              <p style="margin:0; color:#94a3b8; font-size:12px;">
                This is an automated message from {$brand}. Please do not reply to this email.<br>
                &copy; 2026 {$brand}. All rights reserved.
              </p>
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
