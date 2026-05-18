<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';
require_role('admin');
require_once __DIR__ . '/header.php';

$pdo = get_db();
$u = current_user();

function parse_int_or_null(mixed $raw): ?int
{
    if ($raw === null) return null;
    $s = trim((string)$raw);
    if ($s === '') return null;
    if (!preg_match('/^\d+$/', $s)) return null;
    return (int)$s;
}

function run_escalations(PDO $pdo, array $cycle, int $changedBy): array
{
    $cycleId = (int)$cycle['id'];
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $currentQuarter = get_current_window($cycle);

  $cycleName = (string)($cycle['cycle_name'] ?? 'Current Cycle');
  $adminRecipients = $pdo->query("SELECT full_name, email FROM users WHERE role='admin' AND is_active=1 AND email <> '' ORDER BY id ASC")
    ->fetchAll();

    $rules = $pdo->query('SELECT * FROM escalation_rules WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    $results = [];

    foreach ($rules as $rule) {
        $event = (string)$rule['trigger_event'];
        $days = (int)$rule['trigger_days'];
        $count = 0;

        if ($event === 'goal_not_submitted') {
            // Employees without submitted/locked sheet after goal_setting_open + days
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
                audit_log($pdo, 'user', (int)$t['employee_id'], 'escalation_triggered', $changedBy, null, [
                    'rule_id' => (int)$rule['id'],
                    'trigger_event' => $event,
                    'trigger_days' => $days,
                ], 'Escalation triggered: goal not submitted');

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
              audit_log($pdo, 'goal_sheet', (int)$t['sheet_id'], 'escalation_triggered', $changedBy, null, [
                'rule_id' => (int)$rule['id'],
                'trigger_event' => $event,
                'trigger_days' => $days,
              ], 'Escalation triggered: goal not approved');

              $empEmail = (string)($t['employee_email'] ?? '');
              $empName = (string)($t['employee_name'] ?? 'Employee');
              $mgrId = (int)($t['manager_id'] ?? 0);
              $mgrEmail = (string)($t['manager_email'] ?? '');
              $mgrName = (string)($t['manager_name'] ?? 'Manager');

              if ($notifyEmployee && $empEmail !== '') {
                try {
                  $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                  $body = emailTemplate('Update: Goals pending manager approval', "
                    <p style='color:#374151; font-size:15px; line-height:1.7;'>
                      Your goal sheet for <strong>{$eCycle}</strong> is still awaiting manager approval.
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
               LEFT JOIN checkin_comments c
               ON c.goal_sheet_id = gs.id AND c.quarter = ?
               WHERE gs.cycle_id = ? AND gs.status='locked' AND c.id IS NULL"
            );
            $stmt->execute([$currentQuarter, $cycleId]);
            $targets = $stmt->fetchAll();

            $notifyManager = ((int)($rule['notify_manager'] ?? 1) === 1);
            $notifyHr = ((int)($rule['notify_hr'] ?? 0) === 1);

            $byManager = [];
            foreach ($targets as $t) {
                audit_log($pdo, 'goal_sheet', (int)$t['sheet_id'], 'escalation_triggered', $changedBy, null, [
                    'rule_id' => (int)$rule['id'],
                    'trigger_event' => $event,
                    'trigger_days' => $days,
                    'quarter' => $currentQuarter,
              ], 'Escalation triggered: employee check-in not done');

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
                  $eQuarter = htmlspecialchars((string)$currentQuarter, ENT_QUOTES, 'UTF-8');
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
                  $eQuarter = htmlspecialchars((string)$currentQuarter, ENT_QUOTES, 'UTF-8');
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

if (is_post()) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid CSRF token.');
        redirect('escalation.php');
    }
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'add_rule') {
            $name = trim((string)($_POST['rule_name'] ?? ''));
            $event = (string)($_POST['trigger_event'] ?? '');
            $days = parse_int_or_null($_POST['trigger_days'] ?? null);
            $notifyEmployee = isset($_POST['notify_employee']) ? 1 : 0;
            $notifyManager = isset($_POST['notify_manager']) ? 1 : 0;
            $notifyHr = isset($_POST['notify_hr']) ? 1 : 0;
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($name === '' || mb_strlen($name) > 150) throw new RuntimeException('Rule name is required (max 150 chars).');
            if (!in_array($event, ['goal_not_submitted', 'goal_not_approved', 'checkin_not_done'], true)) throw new RuntimeException('Invalid trigger event.');
            if ($days === null || $days < 0 || $days > 365) throw new RuntimeException('Trigger days must be between 0 and 365.');

            $ins = $pdo->prepare('INSERT INTO escalation_rules (rule_name, trigger_event, trigger_days, notify_employee, notify_manager, notify_hr, is_active) VALUES (?,?,?,?,?,?,?)');
            $ins->execute([$name, $event, $days, $notifyEmployee, $notifyManager, $notifyHr, $isActive]);
            set_flash('success', 'Escalation rule added.');
            redirect('escalation.php');
        }

        if ($action === 'edit_rule') {
            $id = parse_int_or_null($_POST['id'] ?? null);
            $name = trim((string)($_POST['rule_name'] ?? ''));
            $event = (string)($_POST['trigger_event'] ?? '');
            $days = parse_int_or_null($_POST['trigger_days'] ?? null);
            $notifyEmployee = isset($_POST['notify_employee']) ? 1 : 0;
            $notifyManager = isset($_POST['notify_manager']) ? 1 : 0;
            $notifyHr = isset($_POST['notify_hr']) ? 1 : 0;
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if (!$id) throw new RuntimeException('Invalid rule.');
            if ($name === '' || mb_strlen($name) > 150) throw new RuntimeException('Rule name is required (max 150 chars).');
            if (!in_array($event, ['goal_not_submitted', 'goal_not_approved', 'checkin_not_done'], true)) throw new RuntimeException('Invalid trigger event.');
            if ($days === null || $days < 0 || $days > 365) throw new RuntimeException('Trigger days must be between 0 and 365.');

            $upd = $pdo->prepare('UPDATE escalation_rules SET rule_name=?, trigger_event=?, trigger_days=?, notify_employee=?, notify_manager=?, notify_hr=?, is_active=? WHERE id=?');
            $upd->execute([$name, $event, $days, $notifyEmployee, $notifyManager, $notifyHr, $isActive, $id]);
            set_flash('success', 'Escalation rule updated.');
            redirect('escalation.php');
        }

        if ($action === 'toggle_rule') {
            $id = parse_int_or_null($_POST['id'] ?? null);
            $newState = parse_int_or_null($_POST['new_state'] ?? null);
            if (!$id || ($newState !== 0 && $newState !== 1)) throw new RuntimeException('Invalid request.');
            $upd = $pdo->prepare('UPDATE escalation_rules SET is_active=? WHERE id=?');
            $upd->execute([$newState, $id]);
            set_flash('success', 'Rule status updated.');
            redirect('escalation.php');
        }

        if ($action === 'run_now') {
            $cycle = get_active_cycle($pdo);
            if (!$cycle) throw new RuntimeException('No active cycle.');
            $result = run_escalations($pdo, $cycle, (int)$u['id']);
            $total = 0;
            foreach ($result as $r) $total += (int)$r['triggered'];
            set_flash('success', 'Escalation run complete. Triggers logged: ' . $total . '.');
            redirect('escalation.php');
        }

        throw new RuntimeException('Unknown action.');
    } catch (Throwable $e) {
        set_flash('error', $e instanceof PDOException ? 'Database error.' : $e->getMessage());
        redirect('escalation.php');
    }
}

$rules = $pdo->query('SELECT * FROM escalation_rules ORDER BY id DESC')->fetchAll();

page_start('Escalation Rules (Bonus)', 'escalation');

?>

<div class="flex items-center justify-between mb-4">
  <div class="text-sm text-slate-500">Define rule thresholds and run checks manually (logs to Audit).</div>
  <div class="flex gap-2">
    <form method="post">
      <?= csrf_input() ?>
      <input type="hidden" name="action" value="run_now">
      <button type="submit" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm font-medium hover:bg-slate-50">Run Now</button>
    </form>
    <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" onclick="openRuleModal('add')">Add Rule</button>
  </div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Rule</th>
          <th class="text-left px-4 py-3">Event</th>
          <th class="text-left px-4 py-3">Days</th>
          <th class="text-left px-4 py-3">Notify</th>
          <th class="text-left px-4 py-3">Status</th>
          <th class="text-left px-4 py-3">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rules): ?>
          <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No escalation rules yet.</td></tr>
        <?php else: ?>
          <?php foreach ($rules as $r): ?>
            <?php
              $active = ((int)$r['is_active'] === 1);
              $notify = [];
              if ((int)$r['notify_employee'] === 1) $notify[] = 'Employee';
              if ((int)$r['notify_manager'] === 1) $notify[] = 'Manager';
              if ((int)$r['notify_hr'] === 1) $notify[] = 'HR';
              $payload = [
                  'id' => (int)$r['id'],
                  'rule_name' => (string)$r['rule_name'],
                  'trigger_event' => (string)$r['trigger_event'],
                  'trigger_days' => (int)$r['trigger_days'],
                  'notify_employee' => (int)$r['notify_employee'],
                  'notify_manager' => (int)$r['notify_manager'],
                  'notify_hr' => (int)$r['notify_hr'],
                  'is_active' => (int)$r['is_active'],
              ];
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$r['rule_name']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$r['trigger_event']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$r['trigger_days']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h($notify ? implode(', ', $notify) : '—') ?></td>
              <td class="px-4 py-3">
                <?php if ($active): ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Active</span>
                <?php else: ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700">Inactive</span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3 flex items-center gap-2">
                <button class="text-sm font-medium text-indigo-600 hover:text-indigo-700" data-rule='<?= h(json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>' onclick="openRuleModal('edit', this)">Edit</button>
                <form method="post">
                  <?= csrf_input() ?>
                  <input type="hidden" name="action" value="toggle_rule">
                  <input type="hidden" name="id" value="<?= h((string)$r['id']) ?>">
                  <input type="hidden" name="new_state" value="<?= h((string)($active ? 0 : 1)) ?>">
                  <button type="submit" class="text-sm font-medium <?= $active ? 'text-red-600 hover:text-red-700' : 'text-emerald-700 hover:text-emerald-800' ?>">
                    <?= $active ? 'Deactivate' : 'Activate' ?>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div id="ruleModal" class="fixed inset-0 bg-black/50 z-50 hidden">
  <div class="bg-white rounded-2xl shadow-xl max-w-2xl mx-auto mt-14 p-6 relative">
    <button type="button" class="absolute top-4 right-4 text-slate-400 hover:text-slate-700" onclick="closeRuleModal()" aria-label="Close">✕</button>
    <div class="text-lg font-semibold text-slate-900" id="ruleTitle">Rule</div>

    <form method="post" class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4" id="ruleForm">
      <?= csrf_input() ?>
      <input type="hidden" name="action" id="ruleAction" value="add_rule">
      <input type="hidden" name="id" id="ruleId" value="">

      <div class="md:col-span-2">
        <label class="block text-sm font-medium text-slate-700" for="rule_name">Rule Name</label>
        <input id="rule_name" name="rule_name" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
      </div>

      <div>
        <label class="block text-sm font-medium text-slate-700" for="trigger_event">Trigger Event</label>
        <select id="trigger_event" name="trigger_event" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
          <option value="goal_not_submitted">goal_not_submitted</option>
          <option value="goal_not_approved">goal_not_approved</option>
          <option value="checkin_not_done">checkin_not_done</option>
        </select>
      </div>

      <div>
        <label class="block text-sm font-medium text-slate-700" for="trigger_days">Trigger Days</label>
        <input id="trigger_days" name="trigger_days" type="number" min="0" max="365" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
      </div>

      <div class="md:col-span-2">
        <label class="block text-sm font-medium text-slate-700">Notify</label>
        <div class="mt-2 flex flex-wrap gap-4">
          <label class="inline-flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="notify_employee" id="notify_employee" class="rounded border-slate-300"> Employee</label>
          <label class="inline-flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="notify_manager" id="notify_manager" class="rounded border-slate-300"> Manager</label>
          <label class="inline-flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="notify_hr" id="notify_hr" class="rounded border-slate-300"> HR</label>
        </div>
        <div class="text-xs text-slate-400 mt-1">(Demo) Notifications are not sent; triggers are logged to Audit.</div>
      </div>

      <div class="md:col-span-2">
        <label class="inline-flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="is_active" id="rule_active" class="rounded border-slate-300" checked> Active</label>
      </div>

      <div class="md:col-span-2 flex justify-end gap-2">
        <button type="button" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50" onclick="closeRuleModal()">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-medium hover:bg-indigo-700">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
  function openRuleModal(mode, btn){
    const modal = document.getElementById('ruleModal');
    const title = document.getElementById('ruleTitle');
    const action = document.getElementById('ruleAction');
    const id = document.getElementById('ruleId');
    const name = document.getElementById('rule_name');
    const event = document.getElementById('trigger_event');
    const days = document.getElementById('trigger_days');
    const ne = document.getElementById('notify_employee');
    const nm = document.getElementById('notify_manager');
    const nh = document.getElementById('notify_hr');
    const active = document.getElementById('rule_active');

    if(mode==='add'){
      title.textContent = 'Add Escalation Rule';
      action.value = 'add_rule';
      id.value = '';
      name.value = '';
      event.value = 'goal_not_submitted';
      days.value = '3';
      ne.checked = true;
      nm.checked = true;
      nh.checked = false;
      active.checked = true;
    } else {
      const r = JSON.parse(btn.getAttribute('data-rule'));
      title.textContent = 'Edit Escalation Rule';
      action.value = 'edit_rule';
      id.value = r.id;
      name.value = r.rule_name;
      event.value = r.trigger_event;
      days.value = r.trigger_days;
      ne.checked = (Number(r.notify_employee) === 1);
      nm.checked = (Number(r.notify_manager) === 1);
      nh.checked = (Number(r.notify_hr) === 1);
      active.checked = (Number(r.is_active) === 1);
    }

    modal.classList.remove('hidden');
  }
  function closeRuleModal(){ document.getElementById('ruleModal').classList.add('hidden'); }
</script>

<?php
page_end();
