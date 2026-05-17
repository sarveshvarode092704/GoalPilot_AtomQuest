<?php
declare(strict_types=1);

/**
 * GoalPilot — Email Notification Helper
 *
 * Uses PHP's built-in mail() function. For production, replace with
 * PHPMailer + SMTP or Microsoft Graph Mail API.
 *
 * Every notification is also logged to the `notifications` table so
 * that even without a mail server, you have a full audit trail of
 * what was sent to whom.
 */

require_once __DIR__ . '/db.php';

// ============================================================
// Configuration
// ============================================================

define('NOTIFICATIONS_ENABLED', true);  // Set false to disable sending
define('MAIL_FROM', 'noreply@goalpilot.local');
define('MAIL_FROM_NAME', 'GoalPilot');

// ============================================================
// Core send function
// ============================================================

/**
 * Send a notification email and log it to the database.
 *
 * @param PDO    $pdo       Database connection
 * @param int    $userId    Recipient user ID
 * @param string $subject   Email subject
 * @param string $body      Plain-text email body
 * @param string $eventType Event type for logging (e.g., 'goal_submitted', 'goal_approved')
 * @return bool  Whether the email was sent (or logged if mail server unavailable)
 */
function send_notification(PDO $pdo, int $userId, string $subject, string $body, string $eventType = 'general'): bool
{
    // Fetch recipient email
    $stmt = $pdo->prepare('SELECT email, full_name FROM users WHERE id = ? AND is_active = 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user) {
        return false;
    }

    $email = (string)$user['email'];
    $name = (string)$user['full_name'];
    $sent = false;

    // Attempt to send email if enabled
    if (NOTIFICATIONS_ENABLED) {
        $headers = [
            'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM . '>',
            'Reply-To: ' . MAIL_FROM,
            'Content-Type: text/plain; charset=UTF-8',
            'X-Mailer: GoalPilot/1.0',
        ];

        // Suppress errors — mail() fails silently if no mail server
        $sent = @mail($email, $subject, $body, implode("\r\n", $headers));
    }

    // Always log the notification to the database
    $logStmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, email, event_type, subject, body, sent, created_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW())'
    );
    $logStmt->execute([
        $userId,
        $email,
        $eventType,
        $subject,
        $body,
        $sent ? 1 : 0,
    ]);

    return $sent;
}

// ============================================================
// Pre-built notification templates
// ============================================================

/**
 * Notify a manager when an employee submits their goal sheet.
 */
function notify_goal_submitted(PDO $pdo, int $managerId, string $employeeName, int $sheetId): bool
{
    $subject = "GoalPilot: {$employeeName} has submitted their goal sheet";
    $body = "Hi,\n\n{$employeeName} has submitted their goal sheet (ID: {$sheetId}) for your review.\n\nPlease log in to GoalPilot to review and approve the goals.\n\n— GoalPilot";

    return send_notification($pdo, $managerId, $subject, $body, 'goal_submitted');
}

/**
 * Notify an employee when their goals are approved.
 */
function notify_goal_approved(PDO $pdo, int $employeeId, string $managerName): bool
{
    $subject = "GoalPilot: Your goals have been approved by {$managerName}";
    $body = "Hi,\n\nYour goal sheet has been approved by {$managerName}. Your goals are now locked and achievement tracking is active.\n\nLog in to GoalPilot to start logging your quarterly progress.\n\n— GoalPilot";

    return send_notification($pdo, $employeeId, $subject, $body, 'goal_approved');
}

/**
 * Notify an employee when their goals are returned for rework.
 */
function notify_goal_returned(PDO $pdo, int $employeeId, string $managerName, string $reason): bool
{
    $subject = "GoalPilot: Your goals have been returned by {$managerName}";
    $body = "Hi,\n\nYour goal sheet has been returned for rework by {$managerName}.\n\nReason: {$reason}\n\nPlease log in to GoalPilot to revise and resubmit.\n\n— GoalPilot";

    return send_notification($pdo, $employeeId, $subject, $body, 'goal_returned');
}

/**
 * Notify an employee that a quarterly check-in window is now open.
 */
function notify_checkin_reminder(PDO $pdo, int $employeeId, string $quarter): bool
{
    $subject = "GoalPilot: {$quarter} Check-in Window is Now Open";
    $body = "Hi,\n\nThe {$quarter} check-in window is now open. Please log in to GoalPilot and enter your actual achievements for each goal.\n\n— GoalPilot";

    return send_notification($pdo, $employeeId, $subject, $body, 'checkin_reminder');
}

/**
 * Notify about an escalation event.
 */
function notify_escalation(PDO $pdo, int $userId, string $ruleName, string $details): bool
{
    $subject = "GoalPilot Escalation: {$ruleName}";
    $body = "Hi,\n\nAn escalation has been triggered:\n\nRule: {$ruleName}\nDetails: {$details}\n\nPlease take action immediately.\n\n— GoalPilot";

    return send_notification($pdo, $userId, $subject, $body, 'escalation');
}

/**
 * Notify an employee when a shared goal is pushed to them.
 */
function notify_shared_goal_assigned(PDO $pdo, int $employeeId, string $goalTitle, string $assignedBy): bool
{
    $subject = "GoalPilot: New Shared Goal Assigned - " . mb_strimwidth($goalTitle, 0, 30, '...');
    $body = "Hi,\n\nA new shared goal has been assigned to your goal sheet by {$assignedBy}:\n\n\"{$goalTitle}\"\n\nPlease log in to GoalPilot to review your updated goal sheet.\n\n— GoalPilot";

    return send_notification($pdo, $employeeId, $subject, $body, 'shared_goal_assigned');
}

/**
 * Notify a manager when an employee updates a check-in.
 */
function notify_checkin_updated(PDO $pdo, int $managerId, string $employeeName, string $goalTitle, string $quarter): bool
{
    $subject = "GoalPilot: {$employeeName} updated {$quarter} check-in";
    $body = "Hi,\n\n{$employeeName} has updated their {$quarter} check-in for the goal:\n\n\"{$goalTitle}\"\n\nPlease log in to GoalPilot to review and leave comments.\n\n— GoalPilot";

    return send_notification($pdo, $managerId, $subject, $body, 'checkin_updated');
}

/**
 * Notify an employee when a manager leaves a check-in comment.
 */
function notify_manager_commented(PDO $pdo, int $employeeId, string $managerName, string $quarter): bool
{
    $subject = "GoalPilot: {$managerName} commented on your {$quarter} check-in";
    $body = "Hi,\n\n{$managerName} has left a new comment on your {$quarter} check-in.\n\nPlease log in to GoalPilot to review the feedback.\n\n— GoalPilot";

    return send_notification($pdo, $employeeId, $subject, $body, 'manager_commented');
}
