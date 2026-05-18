<?php
declare(strict_types=1);

// This script can be called via cron job to run escalations daily.
// Example: php c:\xampp\htdocs\GoalPilot_AtomQuest\cron\run_escalations.php

require_once dirname(__DIR__) . '/functions.php';
require_once dirname(__DIR__) . '/mailer.php';

// Include escalation.php to use the run_escalations logic
// but we just redefine the function here or we can require it.
// Since escalation.php has UI logic and require_role('admin'), 
// we will just recreate the run logic for CLI.

if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.");
}

$pdo = get_db();

function run_cli_escalations(PDO $pdo, array $cycle): array
{
    $cycleId = (int)$cycle['id'];
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $currentQuarter = get_current_window($cycle);

    $cycleName = (string)($cycle['cycle_name'] ?? 'Current Cycle');
    $adminRecipients = $pdo->query("SELECT full_name, email FROM users WHERE role='admin' AND is_active=1 AND email <> '' ORDER BY id ASC")
        ->fetchAll();

    $rules = $pdo->query('SELECT * FROM escalation_rules WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    $results = [];

    // System User ID for logging (Admin user, ID = 1)
    $systemUserId = 1;

    foreach ($rules as $rule) {
        $event = (string)$rule['trigger_event'];
        $days = (int)$rule['trigger_days'];
        $count = 0;

        if ($event === 'goal_not_submitted') {
            $triggerDate = (new DateTimeImmutable((string)$cycle['goal_setting_open']))->modify('+' . $days . ' days')->format('Y-m-d');
            if ($today < $triggerDate) {
                $results[] = ['rule' => (string)$rule['rule_name'], 'event' => $event, 'triggered' => 0, 'skipped' => true];
                continue;
            }
            $stmt = $pdo->prepare(
                "SELECT emp.id AS employee_id, emp.full_name AS employee_name, emp.email AS employee_email,
                        m.id AS manager_id, m.full_name AS manager_name, m.email AS manager_email
                 FROM users emp
                 LEFT JOIN users m ON m.id = emp.manager_id AND m.is_active = 1
                 LEFT JOIN goal_sheets gs ON gs.employee_id = emp.id AND gs.cycle_id = ?
                 WHERE emp.role='employee' AND emp.is_active=1
                   AND (gs.id IS NULL OR gs.status IN ('draft','returned'))"
            );
            $stmt->execute([$cycleId]);
            $targets = $stmt->fetchAll();
            $notifyEmployee = ((int)($rule['notify_employee'] ?? 1) === 1);
            $notifyManager = ((int)($rule['notify_manager'] ?? 1) === 1);
            $notifyHr = ((int)($rule['notify_hr'] ?? 0) === 1);

            $byManager = [];
            $employeeNames = [];

            foreach ($targets as $t) {
                audit_log($pdo, 'user', (int)$t['employee_id'], 'escalation_triggered', $systemUserId, null, [
                    'rule_id' => (int)$rule['id'],
                    'trigger_event' => $event,
                    'trigger_days' => $days,
                ], 'CLI Escalation triggered: goal not submitted');

                $empEmail = (string)($t['employee_email'] ?? '');
                $empName = (string)($t['employee_name'] ?? 'Employee');
                $mgrId = (int)($t['manager_id'] ?? 0);
                $mgrEmail = (string)($t['manager_email'] ?? '');
                $mgrName = (string)($t['manager_name'] ?? 'Manager');

                $employeeNames[] = $empName;

                if ($notifyEmployee && $empEmail !== '') {
                    try {
                        $goalsUrl = url('emp_goals.php');
                        $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                        $eUrl = htmlspecialchars($goalsUrl, ENT_QUOTES, 'UTF-8');

                        $body = emailTemplate('Reminder: Please Submit Your Goals', "
                            <p style='color:#374151; font-size:15px; line-height:1.7;'>
                                This is a reminder that your goals for <strong>{$eCycle}</strong> have not been submitted yet.
                            </p>
                            <p style='color:#374151; font-size:14px; line-height:1.6;'>
                                Please submit your goal sheet as soon as possible.
                            </p>
                            <div style='text-align:center; margin:28px 0;'>
                                <a href='{$eUrl}'
                                   style='background:#f59e0b; color:#ffffff; text-decoration:none;
                                          padding:12px 32px; border-radius:6px; font-size:15px; font-weight:600;
                                          display:inline-block;'>
                                    Submit My Goals
                                </a>
                            </div>
                        ");

                        sendEmail($empEmail, $empName, "GoalPilot Escalation: Goal submission overdue — {$cycleName}", $body);
                    } catch (Throwable $e) {
                        error_log('[GoalPilot] escalation email (goal_not_submitted->employee) failed: ' . $e->getMessage());
                    }
                }

                if ($notifyManager && $mgrId > 0 && $mgrEmail !== '') {
                    if (!isset($byManager[$mgrId])) {
                        $byManager[$mgrId] = ['name' => $mgrName, 'email' => $mgrEmail, 'employees' => []];
                    }
                    $byManager[$mgrId]['employees'][] = $empName;
                }

                $count++;
            }

            if ($notifyManager && $byManager) {
                foreach ($byManager as $mgr) {
                    try {
                        $pendingCount = count($mgr['employees']);
                        $employeeList = htmlspecialchars(implode(', ', array_values(array_unique($mgr['employees']))), ENT_QUOTES, 'UTF-8');
                        $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                        $reviewUrl = url('mgr_review.php');
                        $eUrl = htmlspecialchars($reviewUrl, ENT_QUOTES, 'UTF-8');

                        $body = emailTemplate('Escalation Summary: Missing goal submissions', "
                            <p style='color:#374151; font-size:15px; line-height:1.7;'>
                                You have <strong>{$pendingCount}</strong> team member(s) who have not submitted goals for <strong>{$eCycle}</strong>.
                            </p>
                            <p style='color:#64748b; font-size:13px; line-height:1.6;'>Pending employees: {$employeeList}</p>
                            <div style='text-align:center; margin:28px 0;'>
                                <a href='{$eUrl}'
                                   style='background:#1e3a5f; color:#ffffff; text-decoration:none;
                                          padding:12px 32px; border-radius:6px; font-size:15px; font-weight:600;
                                          display:inline-block;'>
                                    Review Team Goals
                                </a>
                            </div>
                        ");

                        sendEmail((string)$mgr['email'], (string)$mgr['name'], "GoalPilot Escalation: Missing goal submissions — {$cycleName}", $body);
                    } catch (Throwable $e) {
                        error_log('[GoalPilot] escalation email (goal_not_submitted->manager) failed: ' . $e->getMessage());
                    }
                }
            }

            if ($notifyHr && $adminRecipients && $targets) {
                $pending = (int)count($targets);
                $employeeList = htmlspecialchars(implode(', ', array_values(array_unique($employeeNames))), ENT_QUOTES, 'UTF-8');
                foreach ($adminRecipients as $admin) {
                    $aEmail = (string)($admin['email'] ?? '');
                    $aName = (string)($admin['full_name'] ?? 'Admin');
                    if ($aEmail === '') continue;
                    try {
                        $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                        $body = emailTemplate('Escalation Summary: Missing goal submissions', "
                            <p style='color:#374151; font-size:15px; line-height:1.7;'>
                                There are <strong>{$pending}</strong> employee(s) who have not submitted goals for <strong>{$eCycle}</strong>.
                            </p>
                            <p style='color:#64748b; font-size:13px; line-height:1.6;'>Employees: {$employeeList}</p>
                        ");
                        sendEmail($aEmail, $aName, "GoalPilot Escalation: Missing goal submissions — {$cycleName}", $body);
                    } catch (Throwable $e) {
                        // ignore
                    }
                }
            }
        } elseif ($event === 'goal_not_approved') {
            $stmt = $pdo->prepare(
                "SELECT gs.id AS sheet_id,
                        emp.id AS employee_id, emp.full_name AS employee_name, emp.email AS employee_email,
                        m.id AS manager_id, m.full_name AS manager_name, m.email AS manager_email
                 FROM goal_sheets gs
                 JOIN users emp ON emp.id = gs.employee_id
                 LEFT JOIN users m ON m.id = emp.manager_id AND m.is_active = 1
                 WHERE gs.cycle_id = ? AND gs.status='submitted' AND gs.submitted_at IS NOT NULL
                   AND DATE_ADD(DATE(gs.submitted_at), INTERVAL ? DAY) <= ?"
            );
            $stmt->execute([$cycleId, $days, $today]);
            $targets = $stmt->fetchAll();

            $notifyEmployee = ((int)($rule['notify_employee'] ?? 1) === 1);
            $notifyManager = ((int)($rule['notify_manager'] ?? 1) === 1);
            $notifyHr = ((int)($rule['notify_hr'] ?? 0) === 1);

            $byManager = [];

            foreach ($targets as $t) {
                $sheetId = (int)$t['sheet_id'];
                audit_log($pdo, 'goal_sheet', $sheetId, 'escalation_triggered', $systemUserId, null, [
                    'rule_id' => (int)$rule['id'],
                    'trigger_event' => $event,
                    'trigger_days' => $days,
                ], 'CLI Escalation triggered: goal not approved');

                $empEmail = (string)($t['employee_email'] ?? '');
                $empName = (string)($t['employee_name'] ?? 'Employee');
                $mgrId = (int)($t['manager_id'] ?? 0);
                $mgrEmail = (string)($t['manager_email'] ?? '');
                $mgrName = (string)($t['manager_name'] ?? 'Manager');

                if ($notifyEmployee && $empEmail !== '') {
                    try {
                        $eEmp = htmlspecialchars($empName, ENT_QUOTES, 'UTF-8');
                        $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                        $body = emailTemplate('Update: Goals pending manager approval', "
                            <p style='color:#374151; font-size:15px; line-height:1.7;'>
                                Your goal sheet for <strong>{$eCycle}</strong> is still awaiting manager approval.
                            </p>
                            <p style='color:#374151; font-size:14px; line-height:1.6;'>
                                No action is required from you right now.
                            </p>
                        ");
                        sendEmail($empEmail, $empName, "GoalPilot: Goals pending approval — {$cycleName}", $body);
                    } catch (Throwable $e) {
                        error_log('[GoalPilot] escalation email (goal_not_approved->employee) failed: ' . $e->getMessage());
                    }
                }

                if ($notifyManager && $mgrId > 0 && $mgrEmail !== '') {
                    if (!isset($byManager[$mgrId])) {
                        $byManager[$mgrId] = ['name' => $mgrName, 'email' => $mgrEmail, 'employees' => []];
                    }
                    $byManager[$mgrId]['employees'][] = $empName;
                }

                if ($notifyHr && $adminRecipients) {
                    // HR/Admin summary email sent after grouping below
                }

                $count++;
            }

            if ($notifyManager && $byManager) {
                foreach ($byManager as $mgr) {
                    try {
                        $pendingCount = count($mgr['employees']);
                        $employeeList = htmlspecialchars(implode(', ', array_values(array_unique($mgr['employees']))), ENT_QUOTES, 'UTF-8');
                        $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                        $reviewUrl = url('mgr_review.php');
                        $eUrl = htmlspecialchars($reviewUrl, ENT_QUOTES, 'UTF-8');

                        $body = emailTemplate('Action Required: Pending Goal Sheet Approvals', "
                            <p style='color:#374151; font-size:15px; line-height:1.7;'>
                                You have <strong>{$pendingCount}</strong> goal sheet(s) awaiting your approval for <strong>{$eCycle}</strong>.
                            </p>
                            <p style='color:#64748b; font-size:13px; line-height:1.6;'>Pending employees: {$employeeList}</p>
                            <div style='text-align:center; margin:28px 0;'>
                                <a href='{$eUrl}'
                                   style='background:#dc2626; color:#ffffff; text-decoration:none;
                                          padding:12px 32px; border-radius:6px; font-size:15px; font-weight:600;
                                          display:inline-block;'>
                                    Review Pending Goals
                                </a>
                            </div>
                        ");

                        sendEmail((string)$mgr['email'], (string)$mgr['name'], 'GoalPilot Escalation: Unapproved goals pending your action', $body);
                    } catch (Throwable $e) {
                        error_log('[GoalPilot] escalation email (goal_not_approved->manager) failed: ' . $e->getMessage());
                    }
                }
            }

            if ($notifyHr && $adminRecipients && $targets) {
                foreach ($adminRecipients as $admin) {
                    $aEmail = (string)($admin['email'] ?? '');
                    $aName = (string)($admin['full_name'] ?? 'Admin');
                    if ($aEmail === '') continue;
                    try {
                        $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                        $pending = (int)count($targets);
                        $body = emailTemplate('Escalation Summary: Pending approvals', "
                            <p style='color:#374151; font-size:15px; line-height:1.7;'>
                                There are <strong>{$pending}</strong> submitted goal sheet(s) still pending manager approval for <strong>{$eCycle}</strong>.
                            </p>
                        ");
                        sendEmail($aEmail, $aName, "GoalPilot Escalation: Pending approvals — {$cycleName}", $body);
                    } catch (Throwable $e) {
                        // ignore
                    }
                }
            }
        } elseif ($event === 'checkin_not_done') {
            if (!$currentQuarter || !in_array($currentQuarter, QUARTERS, true)) {
                $results[] = ['rule' => (string)$rule['rule_name'], 'event' => $event, 'triggered' => 0, 'skipped' => true];
                continue;
            }
            $open = match ($currentQuarter) {
                'Q1' => (string)$cycle['q1_open'],
                'Q2' => (string)$cycle['q2_open'],
                'Q3' => (string)$cycle['q3_open'],
                'Q4' => (string)$cycle['q4_open'],
                default => '9999-12-31',
            };
            $triggerDate = (new DateTimeImmutable($open))->modify('+' . $days . ' days')->format('Y-m-d');
            if ($today < $triggerDate) {
                $results[] = ['rule' => (string)$rule['rule_name'], 'event' => $event, 'triggered' => 0, 'skipped' => true];
                continue;
            }
            $stmt = $pdo->prepare(
                "SELECT gs.id AS sheet_id,
                        emp.id AS employee_id, emp.full_name AS employee_name,
                        m.id AS manager_id, m.full_name AS manager_name, m.email AS manager_email
                 FROM goal_sheets gs
                 JOIN users emp ON emp.id = gs.employee_id
                 LEFT JOIN users m ON m.id = emp.manager_id AND m.is_active = 1
                 LEFT JOIN checkin_comments c ON c.goal_sheet_id = gs.id AND c.quarter = ?
                 WHERE gs.cycle_id = ? AND gs.status='locked' AND c.id IS NULL"
            );
            $stmt->execute([$currentQuarter, $cycleId]);
            $targets = $stmt->fetchAll();

            $notifyManager = ((int)($rule['notify_manager'] ?? 1) === 1);
            $notifyHr = ((int)($rule['notify_hr'] ?? 0) === 1);

            $byManager = [];

            foreach ($targets as $t) {
                audit_log($pdo, 'goal_sheet', (int)$t['sheet_id'], 'escalation_triggered', $systemUserId, null, [
                    'rule_id' => (int)$rule['id'],
                    'trigger_event' => $event,
                    'trigger_days' => $days,
                    'quarter' => $currentQuarter,
                ], 'CLI Escalation triggered: check-in not done');

                $mgrId = (int)($t['manager_id'] ?? 0);
                $mgrEmail = (string)($t['manager_email'] ?? '');
                $mgrName = (string)($t['manager_name'] ?? 'Manager');
                $empName = (string)($t['employee_name'] ?? 'Employee');

                if ($notifyManager && $mgrId > 0 && $mgrEmail !== '') {
                    if (!isset($byManager[$mgrId])) {
                        $byManager[$mgrId] = ['name' => $mgrName, 'email' => $mgrEmail, 'employees' => []];
                    }
                    $byManager[$mgrId]['employees'][] = $empName;
                }

                $count++;
            }

            if ($notifyManager && $byManager) {
                foreach ($byManager as $mgr) {
                    try {
                        $pendingCount = count($mgr['employees']);
                        $employeeList = htmlspecialchars(implode(', ', array_values(array_unique($mgr['employees']))), ENT_QUOTES, 'UTF-8');
                        $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                        $eQuarter = htmlspecialchars($currentQuarter, ENT_QUOTES, 'UTF-8');
                        $checkinUrl = url('mgr_checkin.php');
                        $eUrl = htmlspecialchars($checkinUrl, ENT_QUOTES, 'UTF-8');

                        $body = emailTemplate("Reminder: Complete Team {$eQuarter} Check-In", "
                            <p style='color:#374151; font-size:15px; line-height:1.7;'>
                                You have <strong>{$pendingCount}</strong> team member(s) pending check-in comments for <strong>{$eCycle}</strong> ({$eQuarter}).
                            </p>
                            <p style='color:#64748b; font-size:13px; line-height:1.6;'>Pending employees: {$employeeList}</p>
                            <div style='text-align:center; margin:28px 0;'>
                                <a href='{$eUrl}'
                                   style='background:#1e3a5f; color:#ffffff; text-decoration:none;
                                          padding:12px 32px; border-radius:6px; font-size:15px; font-weight:600;
                                          display:inline-block;'>
                                    Complete Check-Ins
                                </a>
                            </div>
                        ");

                        sendEmail((string)$mgr['email'], (string)$mgr['name'], "GoalPilot: {$currentQuarter} check-in pending", $body);
                    } catch (Throwable $e) {
                        error_log('[GoalPilot] escalation email (checkin_not_done->manager) failed: ' . $e->getMessage());
                    }
                }
            }

            if ($notifyHr && $adminRecipients && $targets) {
                foreach ($adminRecipients as $admin) {
                    $aEmail = (string)($admin['email'] ?? '');
                    $aName = (string)($admin['full_name'] ?? 'Admin');
                    if ($aEmail === '') continue;
                    try {
                        $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                        $eQuarter = htmlspecialchars($currentQuarter, ENT_QUOTES, 'UTF-8');
                        $pending = (int)count($targets);
                        $body = emailTemplate('Escalation Summary: Check-ins pending', "
                            <p style='color:#374151; font-size:15px; line-height:1.7;'>
                                There are <strong>{$pending}</strong> goal sheet(s) missing manager check-in comments for <strong>{$eCycle}</strong> ({$eQuarter}).
                            </p>
                        ");
                        sendEmail($aEmail, $aName, "GoalPilot Escalation: Check-ins pending — {$cycleName}", $body);
                    } catch (Throwable $e) {
                        // ignore
                    }
                }
            }
        }

        $results[] = ['rule' => (string)$rule['rule_name'], 'event' => $event, 'triggered' => $count, 'skipped' => false];
    }

    return $results;
}

echo "[GoalPilot CLI] Starting escalation job...\n";
$cycle = get_active_cycle($pdo);
if (!$cycle) {
    echo "[GoalPilot CLI] Error: No active cycle found.\n";
    exit(1);
}

$results = run_cli_escalations($pdo, $cycle);
$total = 0;
foreach ($results as $r) {
    if ($r['skipped']) {
        echo " - [SKIPPED] {$r['rule']} (Conditions not met)\n";
    } else {
        echo " - [RUN] {$r['rule']} - Triggered {$r['triggered']} events.\n";
        $total += $r['triggered'];
    }
}

echo "[GoalPilot CLI] Escalation job completed successfully. Total triggers logged: {$total}.\n";
