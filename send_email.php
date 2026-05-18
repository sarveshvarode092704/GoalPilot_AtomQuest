<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';

// Endpoint used by mail_tester.php (admin-only)

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo 'Method not allowed.';
    exit;
}

$u = current_user();
if (!$u || (string)$u['role'] !== 'admin') {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$token = (string)($_POST['token'] ?? '');

if ($auth === '' || $token === '' || $auth !== $token || !verify_csrf($token)) {
    http_response_code(403);
    echo 'Invalid token.';
    exit;
}

$to = trim((string)($_POST['to'] ?? ''));
$subject = trim((string)($_POST['subject'] ?? ''));
$body = trim((string)($_POST['body'] ?? ''));

if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo 'Invalid recipient email.';
    exit;
}

if ($subject === '') {
    http_response_code(400);
    echo 'Subject is required.';
    exit;
}

if ($body === '') {
    http_response_code(400);
    echo 'Message body is required.';
    exit;
}

$safeBody = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
$emailBody = emailTemplate(htmlspecialchars($subject, ENT_QUOTES, 'UTF-8'), "
    <p style='color:#374151; font-size:15px; line-height:1.7;'>
        {$safeBody}
    </p>
");

$sent = sendEmail($to, $to, $subject, $emailBody, $body);

if (!$sent) {
    http_response_code(500);
    echo 'Email could not be sent (SMTP not configured or mailer failed).';
    exit;
}

echo 'OK';
