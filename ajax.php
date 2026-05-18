<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/notify.php';

// Single async handler — all calls via ajax.php?action=...

$action = (string)($_GET['action'] ?? '');
if ($action === '') {
    json_response(['ok' => false, 'error' => 'Missing action.'], 400);
}

function ajax_error(string $message, int $status = 400, array $extra = []): void
{
    json_response(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

function ajax_ok(array $data = []): void
{
    json_response(array_merge(['ok' => true], $data), 200);
}

/** @param string|array $roles */
function ajax_require_role(string|array $roles): array
{
    $u = current_user();
    if (!$u) {
        ajax_error('Not authenticated.', 401);
    }

    $rolesList = is_array($roles) ? $roles : [$roles];
    if (!in_array((string)$u['role'], $rolesList, true)) {
        ajax_error('Access denied.', 403);
    }

    return $u;
}

function ajax_require_csrf(): void
{
    if (!is_post()) {
        ajax_error('Invalid method.', 405);
    }
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        ajax_error('Invalid CSRF token.', 403);
    }
}

function parse_int(mixed $raw): ?int
{
    if ($raw === null || $raw === '') {
        return null;
    }
    if (is_numeric($raw) && (string)(int)$raw === (string)$raw) {
        return (int)$raw;
    }
    if (is_string($raw) && preg_match('/^\d+$/', $raw)) {
        return (int)$raw;
    }
    return null;
}

function parse_decimal(mixed $raw, int $maxDecimals = 4): ?float
{
    if ($raw === null) {
        return null;
    }
    $s = trim((string)$raw);
    if ($s === '') {
        return null;
    }
    $re = '/^\d+(?:\.\d{1,' . $maxDecimals . '})?$/';
    if (!preg_match($re, $s)) {
        return null;
    }
    return (float)$s;
}

function parse_weightage(mixed $raw): ?float
{
    $val = parse_decimal($raw, 2);
    if ($val === null) {
        return null;
    }
    $val = round($val, 2);
    if ($val < MIN_GOAL_WEIGHTAGE || $val > MAX_GOAL_WEIGHTAGE) {
        return null;
    }
    return $val;
}

function parse_date_ymd(mixed $raw): ?string
{
    $s = trim((string)($raw ?? ''));
    if ($s === '') {
        return null;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $s);
    if (!$dt || $dt->format('Y-m-d') !== $s) {
        return null;
    }
    return $s;
}

$pdo = get_db();
$cycle = get_active_cycle($pdo);
if (!$cycle) {
    ajax_error('No active cycle configured.', 409);
}

$cycleId = (int)$cycle['id'];

try {
    // ------------------------------------------------------------
    // EMPLOYEE: goals CRUD
    // ------------------------------------------------------------
    if ($action === 'add_goal') {
        $u = ajax_require_role('employee');
        ajax_require_csrf();

        $sheet = get_or_create_goal_sheet($pdo, (int)$u['id'], $cycleId);
        if (!in_array((string)$sheet['status'], ['draft', 'returned'], true)) {
            ajax_error('Goal sheet is not editable in its current status.', 409);
        }

        $countStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM goals WHERE goal_sheet_id = ?');
        $countStmt->execute([(int)$sheet['id']]);
        $goalCount = (int)($countStmt->fetch()['c'] ?? 0);
        if ($goalCount >= MAX_GOALS_PER_SHEET) {
            ajax_error('Maximum 8 goals per sheet reached.', 409);
        }

        $thrustId = parse_int($_POST['thrust_area_id'] ?? null);
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $uom = (string)($_POST['uom_type'] ?? '');
        $weightage = parse_weightage($_POST['weightage'] ?? null);

        if (!$thrustId) {
            ajax_error('Thrust Area is required.');
        }
        if ($title === '' || mb_strlen($title) > 255) {
            ajax_error('Goal Title is required (max 255 chars).');
        }
        if (!array_key_exists($uom, UOM_TYPES)) {
            ajax_error('Invalid UoM type.');
        }
        if ($weightage === null) {
            ajax_error('Weightage must be between 10 and 100 (up to 2 decimals).');
        }

        $thrustCheck = $pdo->prepare('SELECT id FROM thrust_areas WHERE id = ? AND is_active = 1');
        $thrustCheck->execute([$thrustId]);
        if (!$thrustCheck->fetch()) {
            ajax_error('Selected thrust area is not available.', 409);
        }

        $targetValue = null;
        $targetDate = null;

        if ($uom === 'min' || $uom === 'max') {
            $targetValue = parse_decimal($_POST['target_value'] ?? null, 4);
            if ($targetValue === null || $targetValue <= 0) {
                ajax_error('Target Value is required for Min/Max goals.');
            }
        } elseif ($uom === 'timeline') {
            $targetDate = parse_date_ymd($_POST['target_date'] ?? null);
            if ($targetDate === null) {
                ajax_error('Target Date is required for Timeline goals.');
            }
        }

        $currentTotal = (float)$sheet['total_weightage'];
        if (($currentTotal + $weightage) > TOTAL_WEIGHTAGE_REQUIRED + 0.0001) {
            ajax_error('Total weightage cannot exceed 100%.', 409, [
                'current_total' => round($currentTotal, 2),
            ]);
        }

        $sortStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) AS m FROM goals WHERE goal_sheet_id = ?');
        $sortStmt->execute([(int)$sheet['id']]);
        $sortOrder = ((int)($sortStmt->fetch()['m'] ?? 0)) + 1;

        $ins = $pdo->prepare(
            'INSERT INTO goals (goal_sheet_id, thrust_area_id, title, description, uom_type, target_value, target_date, weightage, is_shared, parent_goal_id, primary_owner_id, weightage_locked, sort_order)
             VALUES (?,?,?,?,?,?,?,?,0,NULL,NULL,0,?)'
        );
        $ins->execute([
            (int)$sheet['id'],
            $thrustId,
            $title,
            ($description === '' ? null : $description),
            $uom,
            $targetValue,
            $targetDate,
            $weightage,
            $sortOrder,
        ]);

        $goalId = (int)$pdo->lastInsertId();
        $newTotal = recalc_sheet_weightage($pdo, (int)$sheet['id']);

        audit_log($pdo, 'goal', $goalId, 'created', (int)$u['id'], null, ['weightage' => $weightage], 'Goal created');

        ajax_ok([
            'message' => 'Goal added.',
            'goal_id' => $goalId,
            'total_weightage' => $newTotal,
            'goal_count' => $goalCount + 1,
        ]);
    }

    if ($action === 'edit_goal') {
        $u = ajax_require_role('employee');
        ajax_require_csrf();

        $goalId = parse_int($_POST['goal_id'] ?? null);
        if (!$goalId) {
            ajax_error('Invalid goal id.');
        }

        $stmt = $pdo->prepare(
            'SELECT g.*, gs.id AS sheet_id, gs.employee_id, gs.cycle_id, gs.status AS sheet_status, gs.total_weightage
             FROM goals g
             JOIN goal_sheets gs ON gs.id = g.goal_sheet_id
             WHERE g.id = ?
             LIMIT 1'
        );
        $stmt->execute([$goalId]);
        $goal = $stmt->fetch();
        if (!$goal || (int)$goal['employee_id'] !== (int)$u['id'] || (int)$goal['cycle_id'] !== $cycleId) {
            ajax_error('Goal not found.', 404);
        }
        if (!in_array((string)$goal['sheet_status'], ['draft', 'returned'], true)) {
            ajax_error('Goal sheet is not editable in its current status.', 409);
        }

        $isShared = ((int)$goal['is_shared'] === 1);
        $weightage = parse_weightage($_POST['weightage'] ?? null);
        if ($weightage === null) {
            ajax_error('Weightage must be between 10 and 100 (up to 2 decimals).');
        }

        $oldWeight = (float)$goal['weightage'];
        $currentTotal = (float)$goal['total_weightage'];
        $newTotalProjected = $currentTotal - $oldWeight + $weightage;
        if ($newTotalProjected > TOTAL_WEIGHTAGE_REQUIRED + 0.0001) {
            ajax_error('Total weightage cannot exceed 100%.', 409);
        }

        $fields = [];
        $params = [];

        // For shared goals, recipients can only change weightage.
        if (!$isShared) {
            $thrustId = parse_int($_POST['thrust_area_id'] ?? null);
            $title = trim((string)($_POST['title'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $uom = (string)($_POST['uom_type'] ?? '');

            if (!$thrustId) {
                ajax_error('Thrust Area is required.');
            }
            if ($title === '' || mb_strlen($title) > 255) {
                ajax_error('Goal Title is required (max 255 chars).');
            }
            if (!array_key_exists($uom, UOM_TYPES)) {
                ajax_error('Invalid UoM type.');
            }

            $thrustCheck = $pdo->prepare('SELECT id FROM thrust_areas WHERE id = ? AND is_active = 1');
            $thrustCheck->execute([$thrustId]);
            if (!$thrustCheck->fetch()) {
                ajax_error('Selected thrust area is not available.', 409);
            }

            $targetValue = null;
            $targetDate = null;
            if ($uom === 'min' || $uom === 'max') {
                $targetValue = parse_decimal($_POST['target_value'] ?? null, 4);
                if ($targetValue === null || $targetValue <= 0) {
                    ajax_error('Target Value is required for Min/Max goals.');
                }
            } elseif ($uom === 'timeline') {
                $targetDate = parse_date_ymd($_POST['target_date'] ?? null);
                if ($targetDate === null) {
                    ajax_error('Target Date is required for Timeline goals.');
                }
            }

            $fields[] = 'thrust_area_id = ?';
            $params[] = $thrustId;
            $fields[] = 'title = ?';
            $params[] = $title;
            $fields[] = 'description = ?';
            $params[] = ($description === '' ? null : $description);
            $fields[] = 'uom_type = ?';
            $params[] = $uom;
            $fields[] = 'target_value = ?';
            $params[] = $targetValue;
            $fields[] = 'target_date = ?';
            $params[] = $targetDate;
        }

        $fields[] = 'weightage = ?';
        $params[] = $weightage;
        $params[] = $goalId;

        $old = ['weightage' => $oldWeight];

        $upd = $pdo->prepare('UPDATE goals SET ' . implode(', ', $fields) . ' WHERE id = ?');
        $upd->execute($params);

        $newTotal = recalc_sheet_weightage($pdo, (int)$goal['sheet_id']);
        audit_log($pdo, 'goal', $goalId, 'updated', (int)$u['id'], $old, ['weightage' => $weightage], 'Goal updated');

        ajax_ok([
            'message' => 'Goal updated.',
            'total_weightage' => $newTotal,
        ]);
    }

    if ($action === 'delete_goal') {
        $u = ajax_require_role('employee');
        ajax_require_csrf();

        $goalId = parse_int($_POST['goal_id'] ?? null);
        if (!$goalId) {
            ajax_error('Invalid goal id.');
        }

        $stmt = $pdo->prepare(
            'SELECT g.id, g.goal_sheet_id, gs.employee_id, gs.cycle_id, gs.status AS sheet_status
             FROM goals g
             JOIN goal_sheets gs ON gs.id = g.goal_sheet_id
             WHERE g.id = ?
             LIMIT 1'
        );
        $stmt->execute([$goalId]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['employee_id'] !== (int)$u['id'] || (int)$row['cycle_id'] !== $cycleId) {
            ajax_error('Goal not found.', 404);
        }
        if (!in_array((string)$row['sheet_status'], ['draft', 'returned'], true)) {
            ajax_error('Goal sheet is not editable in its current status.', 409);
        }

        $del = $pdo->prepare('DELETE FROM goals WHERE id = ?');
        $del->execute([$goalId]);
        $newTotal = recalc_sheet_weightage($pdo, (int)$row['goal_sheet_id']);

        audit_log($pdo, 'goal', $goalId, 'deleted', (int)$u['id'], null, null, 'Goal deleted');

        ajax_ok([
            'message' => 'Goal deleted.',
            'total_weightage' => $newTotal,
        ]);
    }

    if ($action === 'submit_sheet') {
        $u = ajax_require_role('employee');
        ajax_require_csrf();

        $sheet = get_or_create_goal_sheet($pdo, (int)$u['id'], $cycleId);
        if (!in_array((string)$sheet['status'], ['draft', 'returned'], true)) {
            ajax_error('Goal sheet cannot be submitted in its current status.', 409);
        }

        $total = recalc_sheet_weightage($pdo, (int)$sheet['id']);

        $goalsStmt = $pdo->prepare('SELECT * FROM goals WHERE goal_sheet_id = ? ORDER BY sort_order ASC, id ASC');
        $goalsStmt->execute([(int)$sheet['id']]);
        $goals = $goalsStmt->fetchAll();
        $goalCount = count($goals);

        if ($goalCount < 1 || $goalCount > MAX_GOALS_PER_SHEET) {
            ajax_error('Goal sheet must have between 1 and 8 goals.', 409);
        }
        if (abs($total - TOTAL_WEIGHTAGE_REQUIRED) > 0.01) {
            ajax_error('Total weightage must equal exactly 100% to submit.', 409, ['total_weightage' => $total]);
        }

        foreach ($goals as $g) {
            $title = trim((string)$g['title']);
            $uom = (string)$g['uom_type'];
            if ($title === '') {
                ajax_error('All goals must have a title before submission.', 409);
            }
            if (!array_key_exists($uom, UOM_TYPES)) {
                ajax_error('Invalid goal UoM found; please edit and correct.', 409);
            }
            if (($uom === 'min' || $uom === 'max') && ($g['target_value'] === null || (float)$g['target_value'] <= 0)) {
                ajax_error('All Min/Max goals must have a target value.', 409);
            }
            if ($uom === 'timeline' && empty($g['target_date'])) {
                ajax_error('All Timeline goals must have a target date.', 409);
            }
        }

        $upd = $pdo->prepare(
            'UPDATE goal_sheets
             SET status = \'submitted\', submitted_at = NOW(), returned_at = NULL, return_reason = NULL
             WHERE id = ?'
        );
        $upd->execute([(int)$sheet['id']]);

        audit_log($pdo, 'goal_sheet', (int)$sheet['id'], 'submitted', (int)$u['id'], ['status' => $sheet['status']], ['status' => 'submitted'], 'Goal sheet submitted');

        // Notify manager
        $managerId = $u['manager_id'] ?? null;
        if ($managerId) {
            notify_goal_submitted($pdo, (int)$managerId, (string)$u['full_name'], (int)$sheet['id']);
        }

        // Email manager (SMTP) — best-effort
        if ($managerId) {
            try {
                require_once __DIR__ . '/mailer.php';

                $managerStmt = $pdo->prepare('SELECT full_name, email FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
                $managerStmt->execute([(int)$managerId]);
                $manager = $managerStmt->fetch();

                if ($manager && !empty($manager['email'])) {
                    $empName = (string)$u['full_name'];
                    $cycleName = (string)($cycle['cycle_name'] ?? 'Current Cycle');
                    $reviewUrl = url('mgr_review.php');

                    $eEmp = htmlspecialchars($empName, ENT_QUOTES, 'UTF-8');
                    $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                    $eUrl = htmlspecialchars($reviewUrl, ENT_QUOTES, 'UTF-8');

                    $emailBody = emailTemplate('Action Required: Goal Sheet Submitted', "
                        <p style='color:#374151; font-size:15px; line-height:1.7;'>
                            <strong>{$eEmp}</strong> has submitted their goal sheet for <strong>{$eCycle}</strong> and it is awaiting your approval.
                        </p>
                        <p style='color:#374151; font-size:14px; line-height:1.6;'>
                            Please review the goals, and either approve them or return them with feedback comments.
                        </p>
                        <div style='text-align:center; margin:28px 0;'>
                            <a href='{$eUrl}'
                               style='background:#1e3a5f; color:#ffffff; text-decoration:none;
                                      padding:12px 32px; border-radius:6px; font-size:15px; font-weight:600;
                                      display:inline-block;'>
                                Review Goal Sheet
                            </a>
                        </div>
                    ");

                    sendEmail((string)$manager['email'], (string)$manager['full_name'], "GoalPilot: {$empName} submitted goals for review", $emailBody);
                }
            } catch (Throwable $e) {
                error_log('[GoalPilot] submit_sheet email failed: ' . $e->getMessage());
            }
        }

        ajax_ok([
            'message' => 'Goal sheet submitted for approval.',
            'status' => 'submitted',
        ]);
    }

    // ------------------------------------------------------------
    // MANAGER: review / edit / return / approve
    // ------------------------------------------------------------

    if ($action === 'manager_edit_goal') {
        $u = ajax_require_role('manager');
        ajax_require_csrf();

        $goalId = parse_int($_POST['goal_id'] ?? null);
        if (!$goalId) {
            ajax_error('Invalid goal id.');
        }

        $stmt = $pdo->prepare(
            'SELECT g.*, gs.id AS sheet_id, gs.status AS sheet_status, gs.total_weightage, gs.cycle_id,
                    emp.id AS employee_id, emp.manager_id
             FROM goals g
             JOIN goal_sheets gs ON gs.id = g.goal_sheet_id
             JOIN users emp ON emp.id = gs.employee_id
             WHERE g.id = ?
             LIMIT 1'
        );
        $stmt->execute([$goalId]);
        $goal = $stmt->fetch();
        if (!$goal || (int)$goal['cycle_id'] !== $cycleId) {
            ajax_error('Goal not found.', 404);
        }
        if ((int)$goal['manager_id'] !== (int)$u['id']) {
            ajax_error('Access denied.', 403);
        }
        if ((string)$goal['sheet_status'] !== 'submitted') {
            ajax_error('Goals can only be edited during submission review.', 409);
        }

        $isShared = ((int)$goal['is_shared'] === 1);

        $newWeight = parse_weightage($_POST['weightage'] ?? null);
        if ($newWeight === null) {
            ajax_error('Weightage must be between 10 and 100 (up to 2 decimals).');
        }

        $old = [
            'weightage' => (float)$goal['weightage'],
            'target_value' => $goal['target_value'],
            'target_date' => $goal['target_date'],
        ];

        $fields = ['weightage = ?'];
        $params = [$newWeight];

        if (!$isShared) {
            $uom = (string)$goal['uom_type'];
            if ($uom === 'min' || $uom === 'max' || $uom === 'zero') {
                $targetValue = parse_decimal($_POST['target_value'] ?? null, 4);
                if ($uom !== 'zero' && ($targetValue === null || $targetValue <= 0)) {
                    ajax_error('Target Value is required for Min/Max goals.');
                }
                // For zero goals, target is implicit.
                $fields[] = 'target_value = ?';
                $params[] = ($uom === 'zero') ? null : $targetValue;
            } elseif ($uom === 'timeline') {
                $targetDate = parse_date_ymd($_POST['target_date'] ?? null);
                if ($targetDate === null) {
                    ajax_error('Target Date is required for Timeline goals.');
                }
                $fields[] = 'target_date = ?';
                $params[] = $targetDate;
            }
        }

        // Prevent exceeding 100 after this change.
        $projectedTotal = (float)$goal['total_weightage'] - (float)$goal['weightage'] + $newWeight;
        if ($projectedTotal > TOTAL_WEIGHTAGE_REQUIRED + 0.0001) {
            ajax_error('Total weightage cannot exceed 100%.', 409);
        }

        $params[] = $goalId;
        $upd = $pdo->prepare('UPDATE goals SET ' . implode(', ', $fields) . ' WHERE id = ?');
        $upd->execute($params);
        $newTotal = recalc_sheet_weightage($pdo, (int)$goal['sheet_id']);

        $new = ['weightage' => $newWeight];
        audit_log($pdo, 'goal', $goalId, 'manager_edited', (int)$u['id'], $old, $new, 'Manager edited goal during approval');

        ajax_ok([
            'message' => 'Goal updated.',
            'total_weightage' => $newTotal,
        ]);
    }

    if ($action === 'return_sheet') {
        $u = ajax_require_role('manager');
        ajax_require_csrf();

        $sheetId = parse_int($_POST['sheet_id'] ?? null);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if (!$sheetId) {
            ajax_error('Invalid sheet id.');
        }
        if ($reason === '') {
            ajax_error('Return reason is required.');
        }

        $stmt = $pdo->prepare(
            'SELECT gs.*, emp.manager_id
             FROM goal_sheets gs
             JOIN users emp ON emp.id = gs.employee_id
             WHERE gs.id = ? AND gs.cycle_id = ?
             LIMIT 1'
        );
        $stmt->execute([$sheetId, $cycleId]);
        $sheet = $stmt->fetch();
        if (!$sheet) {
            ajax_error('Sheet not found.', 404);
        }
        if ((int)$sheet['manager_id'] !== (int)$u['id']) {
            ajax_error('Access denied.', 403);
        }
        if ((string)$sheet['status'] !== 'submitted') {
            ajax_error('Only submitted sheets can be returned.', 409);
        }

        $upd = $pdo->prepare(
            'UPDATE goal_sheets
             SET status = \'returned\', return_reason = ?, returned_at = NOW()
             WHERE id = ?'
        );
        $upd->execute([$reason, $sheetId]);

        audit_log($pdo, 'goal_sheet', (int)$sheetId, 'returned', (int)$u['id'], ['status' => 'submitted'], ['status' => 'returned'], $reason);

        // Notify employee
        notify_goal_returned($pdo, (int)$sheet['employee_id'], (string)$u['full_name'], $reason);

        // Email employee (SMTP) — best-effort
        try {
            require_once __DIR__ . '/mailer.php';

            $empStmt = $pdo->prepare('SELECT full_name, email FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
            $empStmt->execute([(int)$sheet['employee_id']]);
            $employee = $empStmt->fetch();

            if ($employee && !empty($employee['email'])) {
                $cycleName = (string)($cycle['cycle_name'] ?? 'Current Cycle');
                $goalsUrl = url('emp_goals.php');

                $eManager = htmlspecialchars((string)$u['full_name'], ENT_QUOTES, 'UTF-8');
                $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                $eReason = htmlspecialchars($reason, ENT_QUOTES, 'UTF-8');
                $eUrl = htmlspecialchars($goalsUrl, ENT_QUOTES, 'UTF-8');

                $emailBody = emailTemplate('Action Required: Goals Returned for Revision', "
                    <p style='color:#374151; font-size:15px; line-height:1.7;'>
                        Your goal sheet for <strong>{$eCycle}</strong> has been
                        <strong style='color:#dc2626;'>returned for rework</strong> by <strong>{$eManager}</strong>.
                    </p>

                    <div style='background:#fef2f2; border-left:4px solid #dc2626; padding:14px 16px; border-radius:0 6px 6px 0; margin:20px 0;'>
                        <p style='margin:0 0 6px; color:#991b1b; font-size:13px; font-weight:600;'>Manager's Feedback:</p>
                        <p style='margin:0; color:#7f1d1d; font-size:14px; line-height:1.6;'>{$eReason}</p>
                    </div>

                    <p style='color:#374151; font-size:14px; line-height:1.6;'>
                        Please address the feedback above, update your goal sheet, and resubmit it for approval.
                    </p>

                    <div style='text-align:center; margin:28px 0;'>
                        <a href='{$eUrl}'
                           style='background:#dc2626; color:#ffffff; text-decoration:none;
                                  padding:12px 32px; border-radius:6px; font-size:15px; font-weight:600;
                                  display:inline-block;'>
                            Revise My Goals
                        </a>
                    </div>
                ");

                sendEmail((string)$employee['email'], (string)$employee['full_name'], 'GoalPilot: Action Required — Goals returned', $emailBody);
            }
        } catch (Throwable $e) {
            error_log('[GoalPilot] return_sheet email failed: ' . $e->getMessage());
        }

        ajax_ok(['message' => 'Sheet returned for rework.', 'status' => 'returned']);
    }

    if ($action === 'approve_sheet') {
        $u = ajax_require_role('manager');
        ajax_require_csrf();

        $sheetId = parse_int($_POST['sheet_id'] ?? null);
        if (!$sheetId) {
            ajax_error('Invalid sheet id.');
        }

        $stmt = $pdo->prepare(
            'SELECT gs.*, emp.manager_id
             FROM goal_sheets gs
             JOIN users emp ON emp.id = gs.employee_id
             WHERE gs.id = ? AND gs.cycle_id = ?
             LIMIT 1'
        );
        $stmt->execute([$sheetId, $cycleId]);
        $sheet = $stmt->fetch();
        if (!$sheet) {
            ajax_error('Sheet not found.', 404);
        }
        if ((int)$sheet['manager_id'] !== (int)$u['id']) {
            ajax_error('Access denied.', 403);
        }
        if ((string)$sheet['status'] !== 'submitted') {
            ajax_error('Only submitted sheets can be approved.', 409);
        }

        $total = recalc_sheet_weightage($pdo, (int)$sheetId);
        if (abs($total - TOTAL_WEIGHTAGE_REQUIRED) > 0.01) {
            ajax_error('Total weightage must equal exactly 100% to approve.', 409, ['total_weightage' => $total]);
        }

        $goalsStmt = $pdo->prepare('SELECT * FROM goals WHERE goal_sheet_id = ?');
        $goalsStmt->execute([$sheetId]);
        $goals = $goalsStmt->fetchAll();
        $goalCount = count($goals);
        if ($goalCount < 1 || $goalCount > MAX_GOALS_PER_SHEET) {
            ajax_error('Sheet must contain 1–8 goals to approve.', 409);
        }
        foreach ($goals as $g) {
            $title = trim((string)$g['title']);
            $uomType = (string)$g['uom_type'];
            if ($title === '' || !array_key_exists($uomType, UOM_TYPES)) {
                ajax_error('One or more goals are invalid; please edit before approving.', 409);
            }
            if (($uomType === 'min' || $uomType === 'max') && ($g['target_value'] === null || (float)$g['target_value'] <= 0)) {
                ajax_error('All Min/Max goals must have a target value.', 409);
            }
            if ($uomType === 'timeline' && empty($g['target_date'])) {
                ajax_error('All Timeline goals must have a target date.', 409);
            }
        }

        // Approve then lock
        $upd1 = $pdo->prepare('UPDATE goal_sheets SET status=\'approved\', approved_at=NOW(), approved_by=? WHERE id=?');
        $upd1->execute([(int)$u['id'], $sheetId]);
        audit_log($pdo, 'goal_sheet', (int)$sheetId, 'approved', (int)$u['id'], ['status' => 'submitted'], ['status' => 'approved'], 'Goal sheet approved');

        $upd2 = $pdo->prepare('UPDATE goal_sheets SET status=\'locked\' WHERE id=?');
        $upd2->execute([$sheetId]);
        audit_log($pdo, 'goal_sheet', (int)$sheetId, 'locked', (int)$u['id'], ['status' => 'approved'], ['status' => 'locked'], 'Sheet locked after approval');

        // Notify employee
        notify_goal_approved($pdo, (int)$sheet['employee_id'], (string)$u['full_name']);

        // Email employee (SMTP) — best-effort
        try {
            require_once __DIR__ . '/mailer.php';

            $empStmt = $pdo->prepare('SELECT full_name, email FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
            $empStmt->execute([(int)$sheet['employee_id']]);
            $employee = $empStmt->fetch();

            if ($employee && !empty($employee['email'])) {
                $cycleName = (string)($cycle['cycle_name'] ?? 'Current Cycle');
                $dashboardUrl = url('emp_dashboard.php');

                $eManager = htmlspecialchars((string)$u['full_name'], ENT_QUOTES, 'UTF-8');
                $eCycle = htmlspecialchars($cycleName, ENT_QUOTES, 'UTF-8');
                $eUrl = htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8');

                $emailBody = emailTemplate('Your Goals Have Been Approved', "
                    <p style='color:#374151; font-size:15px; line-height:1.7;'>
                        Great news! Your goal sheet for <strong>{$eCycle}</strong> has been
                        <strong style='color:#16a34a;'>approved</strong> by <strong>{$eManager}</strong>.
                    </p>

                    <div style='background:#f0fdf4; border-left:4px solid #16a34a; padding:14px 16px; border-radius:0 6px 6px 0; margin:20px 0;'>
                        <p style='margin:0; color:#166534; font-size:14px;'>
                            Your goals are now locked. Achievement tracking is active as per the quarterly schedule.
                        </p>
                    </div>

                    <div style='text-align:center; margin:28px 0;'>
                        <a href='{$eUrl}'
                           style='background:#1e3a5f; color:#ffffff; text-decoration:none;
                                  padding:12px 32px; border-radius:6px; font-size:15px; font-weight:600;
                                  display:inline-block;'>
                            View My Dashboard
                        </a>
                    </div>
                ");

                sendEmail((string)$employee['email'], (string)$employee['full_name'], 'GoalPilot: Your goals have been approved', $emailBody);
            }
        } catch (Throwable $e) {
            error_log('[GoalPilot] approve_sheet email failed: ' . $e->getMessage());
        }

        ajax_ok(['message' => 'Sheet approved and locked.', 'status' => 'locked']);
    }

    // ------------------------------------------------------------
    // EMPLOYEE: quarterly achievements
    // ------------------------------------------------------------

    if ($action === 'save_achievement') {
        $u = ajax_require_role('employee');
        ajax_require_csrf();

        $goalId = parse_int($_POST['goal_id'] ?? null);
        $quarter = (string)($_POST['quarter'] ?? '');
        $status = (string)($_POST['status'] ?? 'not_started');
        $notes = trim((string)($_POST['employee_notes'] ?? ''));

        if (!$goalId) {
            ajax_error('Invalid goal id.');
        }
        if (!in_array($quarter, QUARTERS, true)) {
            ajax_error('Invalid quarter.');
        }

        $cycleRow = $cycle;
        if (!is_window_open($quarter, $cycleRow)) {
            ajax_error('Quarter window is not open for updates.', 409);
        }

        if (!array_key_exists($status, ACHIEVEMENT_STATUSES)) {
            ajax_error('Invalid achievement status.');
        }

        $stmt = $pdo->prepare(
            'SELECT g.*, gs.id AS sheet_id, gs.employee_id, gs.cycle_id, gs.status AS sheet_status
             FROM goals g
             JOIN goal_sheets gs ON gs.id = g.goal_sheet_id
             WHERE g.id = ?
             LIMIT 1'
        );
        $stmt->execute([$goalId]);
        $goal = $stmt->fetch();
        if (!$goal || (int)$goal['employee_id'] !== (int)$u['id'] || (int)$goal['cycle_id'] !== $cycleId) {
            ajax_error('Goal not found.', 404);
        }
        if ((string)$goal['sheet_status'] !== 'locked') {
            ajax_error('Achievements can only be entered after goals are locked (approved).', 409);
        }

        // Shared goal: only the primary owner can update; recipients are synced.
        $isShared = ((int)$goal['is_shared'] === 1);
        if ($isShared && (int)($goal['primary_owner_id'] ?? 0) !== (int)$u['id']) {
            ajax_error('This is a shared goal. Only the primary owner can update achievements.', 403);
        }

        $uomType = (string)$goal['uom_type'];
        $actualValue = null;
        $actualDate = null;

        if ($uomType === 'timeline') {
            $actualDate = parse_date_ymd($_POST['actual_date'] ?? null);
            if ($actualDate === null) {
                ajax_error('Actual Date is required for timeline goals.');
            }
        } else {
            $actualValue = parse_decimal($_POST['actual_value'] ?? null, 4);
            if ($actualValue === null) {
                ajax_error('Actual Value is required.');
            }
        }

        $achievement = [
            'actual_value' => $actualValue,
            'actual_date' => $actualDate,
            'status' => $status,
        ];
        $progressScore = compute_progress_score($goal, $achievement);

        $up = $pdo->prepare(
            'INSERT INTO quarterly_achievements (goal_id, quarter, actual_value, actual_date, status, progress_score, employee_notes, submitted_at)
             VALUES (?,?,?,?,?,?,?,NOW())
             ON DUPLICATE KEY UPDATE
               actual_value=VALUES(actual_value),
               actual_date=VALUES(actual_date),
               status=VALUES(status),
               progress_score=VALUES(progress_score),
               employee_notes=VALUES(employee_notes),
               submitted_at=IFNULL(submitted_at, NOW())'
        );
        $up->execute([$goalId, $quarter, $actualValue, $actualDate, $status, $progressScore, ($notes === '' ? null : $notes)]);

        audit_log($pdo, 'quarterly_achievement', $goalId, 'achievement_updated', (int)$u['id'], null, ['quarter' => $quarter, 'score' => $progressScore], 'Achievement saved');

        $synced = 0;
        if ($isShared) {
            $primaryGoalId = ($goal['parent_goal_id'] ?? null) ? (int)$goal['parent_goal_id'] : (int)$goal['id'];
            $sibStmt = $pdo->prepare('SELECT id FROM goals WHERE parent_goal_id = ?');
            $sibStmt->execute([$primaryGoalId]);
            $siblings = $sibStmt->fetchAll();
            foreach ($siblings as $sib) {
                $sibGoalId = (int)$sib['id'];
                $up->execute([$sibGoalId, $quarter, $actualValue, $actualDate, $status, $progressScore, ($notes === '' ? null : $notes)]);
                $synced++;
            }
        }

        $overall = calculate_overall_progress($pdo, (int)$goal['sheet_id'], $quarter);

        if ($u['manager_id']) {
            notify_checkin_updated($pdo, (int)$u['manager_id'], (string)$u['full_name'], (string)$goal['title'], $quarter);
        }

        ajax_ok([
            'message' => 'Achievement saved.',
            'progress_score' => $progressScore,
            'overall_score' => $overall,
            'synced_to' => $synced,
        ]);
    }

    // ------------------------------------------------------------
    // MANAGER: check-in comments
    // ------------------------------------------------------------

    if ($action === 'save_checkin_comment') {
        $u = ajax_require_role('manager');
        ajax_require_csrf();

        $sheetId = parse_int($_POST['sheet_id'] ?? null);
        $quarter = (string)($_POST['quarter'] ?? '');
        $comment = trim((string)($_POST['comment'] ?? ''));

        if (!$sheetId) {
            ajax_error('Invalid sheet id.');
        }
        if (!in_array($quarter, QUARTERS, true)) {
            ajax_error('Invalid quarter.');
        }
        if ($comment === '') {
            ajax_error('Comment is required.');
        }
        if (!is_window_open($quarter, $cycle)) {
            ajax_error('Quarter window is not open for updates.', 409);
        }

        $stmt = $pdo->prepare(
            'SELECT gs.id, gs.cycle_id, gs.status, emp.manager_id, emp.id AS employee_id
             FROM goal_sheets gs
             JOIN users emp ON emp.id = gs.employee_id
             WHERE gs.id = ? AND gs.cycle_id = ?
             LIMIT 1'
        );
        $stmt->execute([$sheetId, $cycleId]);
        $sheet = $stmt->fetch();
        if (!$sheet) {
            ajax_error('Sheet not found.', 404);
        }
        if ((int)$sheet['manager_id'] !== (int)$u['id']) {
            ajax_error('Access denied.', 403);
        }
        if ((string)$sheet['status'] !== 'locked') {
            ajax_error('Check-in comments can only be added after goals are locked (approved).', 409);
        }

        $existingStmt = $pdo->prepare('SELECT id FROM checkin_comments WHERE goal_sheet_id = ? AND quarter = ? LIMIT 1');
        $existingStmt->execute([$sheetId, $quarter]);
        $existing = $existingStmt->fetch();

        if ($existing) {
            $upd = $pdo->prepare('UPDATE checkin_comments SET comment = ?, manager_id = ? WHERE id = ?');
            $upd->execute([$comment, (int)$u['id'], (int)$existing['id']]);
        } else {
            $ins = $pdo->prepare('INSERT INTO checkin_comments (goal_sheet_id, quarter, manager_id, comment) VALUES (?,?,?,?)');
            $ins->execute([$sheetId, $quarter, (int)$u['id'], $comment]);
        }

        audit_log($pdo, 'goal_sheet', (int)$sheetId, 'checkin_comment_saved', (int)$u['id'], null, ['quarter' => $quarter], 'Manager check-in comment saved');

        notify_manager_commented($pdo, (int)$sheet['employee_id'], (string)$u['full_name'], $quarter);

        ajax_ok(['message' => 'Comment saved.']);
    }

    // ------------------------------------------------------------
    // NOTIFICATIONS
    // ------------------------------------------------------------

    if ($action === 'mark_notification_read') {
        $u = current_user();
        ajax_require_csrf();
        $id = parse_int($_POST['id'] ?? null);
        if (!$id) {
            ajax_error('Invalid ID.');
        }
        $upd = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $upd->execute([$id, (int)$u['id']]);
        ajax_ok(['message' => 'Notification marked as read.']);
    }

    if ($action === 'mark_all_notifications_read') {
        $u = current_user();
        ajax_require_csrf();
        $upd = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $upd->execute([(int)$u['id']]);
        ajax_ok(['message' => 'All notifications marked as read.']);
    }

    ajax_error('Unknown action.', 404);
} catch (PDOException $e) {
    error_log('[GoalPilot] AJAX error (' . $action . '): ' . $e->getMessage());
    ajax_error('An error occurred. Please try again.', 500);
}
