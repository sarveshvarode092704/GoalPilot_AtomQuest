<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role(['admin', 'manager']);
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/notify.php';

$pdo = get_db();
$cycle = get_active_cycle($pdo);
if (!$cycle) {
    set_flash('error', 'No active cycle configured.');
    redirect('login.php');
}

$current = current_user();
$cycleId = (int)$cycle['id'];

function parse_int_list(array $raw): array
{
    $out = [];
    foreach ($raw as $v) {
        if (!is_scalar($v)) continue;
        $s = trim((string)$v);
        if ($s === '' || !preg_match('/^\d+$/', $s)) continue;
        $out[] = (int)$s;
    }
    $out = array_values(array_unique($out));
    return $out;
}

function parse_int_or_null(mixed $raw): ?int
{
    if ($raw === null) return null;
    $s = trim((string)$raw);
    if ($s === '') return null;
    if (!preg_match('/^\d+$/', $s)) return null;
    return (int)$s;
}

function parse_decimal_or_null(mixed $raw, int $decimals = 4): ?float
{
    if ($raw === null) return null;
    $s = trim((string)$raw);
    if ($s === '') return null;
    $re = '/^\d+(?:\.\d{1,' . $decimals . '})?$/';
    if (!preg_match($re, $s)) return null;
    return (float)$s;
}

function parse_date_or_null(mixed $raw): ?string
{
    $s = trim((string)($raw ?? ''));
    if ($s === '') return null;
    $dt = DateTime::createFromFormat('Y-m-d', $s);
    if (!$dt || $dt->format('Y-m-d') !== $s) return null;
    return $s;
}

function is_editable_sheet_status(string $status): bool
{
    return in_array($status, ['draft', 'returned'], true);
}

// ------------------------------------------------------------
// Prepare selectable data
// ------------------------------------------------------------

$thrustAreas = $pdo->query('SELECT id, name FROM thrust_areas WHERE is_active=1 ORDER BY name ASC')->fetchAll();
$departments = $pdo->query('SELECT id, name FROM departments ORDER BY name ASC')->fetchAll();

if ($current['role'] === 'admin') {
    $employees = $pdo->query("SELECT id, full_name, employee_code, department_id FROM users WHERE role='employee' AND is_active=1 ORDER BY full_name ASC")->fetchAll();
} else {
    $empStmt = $pdo->prepare("SELECT id, full_name, employee_code, department_id FROM users WHERE role='employee' AND is_active=1 AND manager_id = ? ORDER BY full_name ASC");
    $empStmt->execute([(int)$current['id']]);
    $employees = $empStmt->fetchAll();
}

$roleTitle = ($current['role'] === 'admin') ? 'Shared Goals (Admin)' : 'Shared Goals (Manager)';

// ------------------------------------------------------------
// Handle push
// ------------------------------------------------------------

if (is_post()) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid CSRF token.');
        redirect('admin_shared.php');
    }

    try {
        $mode = (string)($_POST['target_mode'] ?? 'employees');
        if ($current['role'] !== 'admin') {
            $mode = 'employees';
        }

        $recipientIds = [];
        if ($mode === 'department') {
            $deptId = parse_int_or_null($_POST['department_id'] ?? null);
            if (!$deptId) {
                throw new RuntimeException('Department is required.');
            }
            $empByDept = $pdo->prepare("SELECT id FROM users WHERE role='employee' AND is_active=1 AND department_id = ? ORDER BY id ASC");
            $empByDept->execute([$deptId]);
            $recipientIds = array_map(fn($r) => (int)$r['id'], $empByDept->fetchAll());
        } else {
            $recipientIds = parse_int_list($_POST['recipient_ids'] ?? []);
        }

        if (!$recipientIds) {
            throw new RuntimeException('Please select at least one recipient.');
        }

        // Role-based scope enforcement (manager can only push to direct reports)
        if ($current['role'] === 'manager') {
            $check = $pdo->prepare('SELECT COUNT(*) AS c FROM users WHERE id IN (' . implode(',', array_fill(0, count($recipientIds), '?')) . ') AND manager_id = ? AND role = \'employee\' AND is_active=1');
            $params = $recipientIds;
            $params[] = (int)$current['id'];
            $check->execute($params);
            $allowed = (int)($check->fetch()['c'] ?? 0);
            if ($allowed !== count($recipientIds)) {
                throw new RuntimeException('You can only push shared goals to your direct reports.');
            }
        }

        $primaryOwnerId = parse_int_or_null($_POST['primary_owner_id'] ?? null);
        if (!$primaryOwnerId || !in_array($primaryOwnerId, $recipientIds, true)) {
            throw new RuntimeException('Primary owner must be one of the recipients.');
        }

        $thrustId = parse_int_or_null($_POST['thrust_area_id'] ?? null);
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $uom = (string)($_POST['uom_type'] ?? '');

        if (!$thrustId) {
            throw new RuntimeException('Thrust Area is required.');
        }
        if ($title === '' || mb_strlen($title) > 255) {
            throw new RuntimeException('Goal title is required (max 255 chars).');
        }
        if (!array_key_exists($uom, UOM_TYPES)) {
            throw new RuntimeException('Invalid UoM type.');
        }

        $targetValue = null;
        $targetDate = null;
        if ($uom === 'min' || $uom === 'max') {
            $targetValue = parse_decimal_or_null($_POST['target_value'] ?? null, 4);
            if ($targetValue === null || $targetValue <= 0) {
                throw new RuntimeException('Target value is required for Min/Max goals.');
            }
        } elseif ($uom === 'timeline') {
            $targetDate = parse_date_or_null($_POST['target_date'] ?? null);
            if ($targetDate === null) {
                throw new RuntimeException('Target date is required for timeline goals.');
            }
        }

        $thrustCheck = $pdo->prepare('SELECT id FROM thrust_areas WHERE id = ? AND is_active=1');
        $thrustCheck->execute([$thrustId]);
        if (!$thrustCheck->fetch()) {
            throw new RuntimeException('Selected thrust area is not available.');
        }

        $pdo->beginTransaction();

        // Primary owner's sheet must be editable and have space.
        $ownerSheet = get_or_create_goal_sheet($pdo, $primaryOwnerId, $cycleId);
        if (!is_editable_sheet_status((string)$ownerSheet['status'])) {
            throw new RuntimeException('Primary owner has a non-editable sheet status (' . $ownerSheet['status'] . ').');
        }
        $cntStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM goals WHERE goal_sheet_id = ?');
        $cntStmt->execute([(int)$ownerSheet['id']]);
        $ownerGoalCount = (int)($cntStmt->fetch()['c'] ?? 0);
        if ($ownerGoalCount >= MAX_GOALS_PER_SHEET) {
            throw new RuntimeException('Primary owner already has 8 goals; cannot push shared goal.');
        }

        $maxSort = $pdo->prepare('SELECT COALESCE(MAX(sort_order),0) AS m FROM goals WHERE goal_sheet_id = ?');

        $maxSort->execute([(int)$ownerSheet['id']]);
        $ownerSort = ((int)($maxSort->fetch()['m'] ?? 0)) + 1;

        $insGoal = $pdo->prepare(
            'INSERT INTO goals (goal_sheet_id, thrust_area_id, title, description, uom_type, target_value, target_date, weightage, is_shared, parent_goal_id, primary_owner_id, weightage_locked, sort_order)
             VALUES (?,?,?,?,?,?,?,?,1,?,?,0,?)'
        );

        $defaultWeight = (float)MIN_GOAL_WEIGHTAGE;
        $insGoal->execute([
            (int)$ownerSheet['id'],
            $thrustId,
            $title,
            ($description === '' ? null : $description),
            $uom,
            $targetValue,
            $targetDate,
            $defaultWeight,
            null,
            $primaryOwnerId,
            $ownerSort,
        ]);
        $primaryGoalId = (int)$pdo->lastInsertId();
        recalc_sheet_weightage($pdo, (int)$ownerSheet['id']);

        $pushed = 1;
        $skipped = [];

        foreach ($recipientIds as $empId) {
            if ($empId === $primaryOwnerId) {
                continue;
            }

            $sheet = get_or_create_goal_sheet($pdo, $empId, $cycleId);
            $status = (string)$sheet['status'];
            if (!is_editable_sheet_status($status)) {
                $skipped[] = ['employee_id' => $empId, 'reason' => 'Sheet not editable (' . $status . ')'];
                continue;
            }

            $cntStmt->execute([(int)$sheet['id']]);
            $c = (int)($cntStmt->fetch()['c'] ?? 0);
            if ($c >= MAX_GOALS_PER_SHEET) {
                $skipped[] = ['employee_id' => $empId, 'reason' => 'Already has 8 goals'];
                continue;
            }

            $maxSort->execute([(int)$sheet['id']]);
            $sortOrder = ((int)($maxSort->fetch()['m'] ?? 0)) + 1;

            $insGoal->execute([
                (int)$sheet['id'],
                $thrustId,
                $title,
                ($description === '' ? null : $description),
                $uom,
                $targetValue,
                $targetDate,
                $defaultWeight,
                $primaryGoalId,
                $primaryOwnerId,
                $sortOrder,
            ]);
            recalc_sheet_weightage($pdo, (int)$sheet['id']);
            $pushed++;

            // Trigger notification
            notify_shared_goal_assigned($pdo, $empId, $title, (string)$current['full_name']);
        }

        audit_log($pdo, 'goal', $primaryGoalId, 'shared_goal_pushed', (int)$current['id'], null, [
            'primary_owner_id' => $primaryOwnerId,
            'recipients' => $recipientIds,
            'skipped' => $skipped,
            'title' => $title,
            'uom_type' => $uom,
        ], 'Shared goal pushed');

        $pdo->commit();

        $msg = 'Shared goal pushed to ' . $pushed . ' employee(s).';
        if ($skipped) {
            $msg .= ' Skipped: ' . count($skipped) . '.';
        }
        set_flash('success', $msg);
        redirect('admin_shared.php');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', $e instanceof PDOException ? 'Database error.' : $e->getMessage());
        redirect('admin_shared.php');
    }
}

// Existing shared goals list (primary goals only)
if ($current['role'] === 'admin') {
    $listStmt = $pdo->prepare(
        "SELECT g.id, g.title, g.uom_type, g.target_value, g.target_date, g.created_at,
                t.name AS thrust_name,
                owner.full_name AS owner_name
         FROM goals g
         JOIN goal_sheets gs ON gs.id = g.goal_sheet_id
         JOIN thrust_areas t ON t.id = g.thrust_area_id
         JOIN users owner ON owner.id = g.primary_owner_id
         WHERE gs.cycle_id = ? AND g.is_shared = 1 AND g.parent_goal_id IS NULL
         ORDER BY g.created_at DESC"
    );
    $listStmt->execute([$cycleId]);
} else {
    $listStmt = $pdo->prepare(
        "SELECT g.id, g.title, g.uom_type, g.target_value, g.target_date, g.created_at,
                t.name AS thrust_name,
                owner.full_name AS owner_name
         FROM goals g
         JOIN goal_sheets gs ON gs.id = g.goal_sheet_id
         JOIN thrust_areas t ON t.id = g.thrust_area_id
         JOIN users owner ON owner.id = g.primary_owner_id
         WHERE gs.cycle_id = ? AND g.is_shared = 1 AND g.parent_goal_id IS NULL AND owner.manager_id = ?
         ORDER BY g.created_at DESC"
    );
    $listStmt->execute([$cycleId, (int)$current['id']]);
}

$sharedGoals = $listStmt->fetchAll();

$recipientCounts = [];
if ($sharedGoals) {
    $ids = array_map(fn($r) => (int)$r['id'], $sharedGoals);
    $cnt = $pdo->prepare('SELECT parent_goal_id, COUNT(*) AS c FROM goals WHERE parent_goal_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY parent_goal_id');
    $cnt->execute($ids);
    foreach ($cnt->fetchAll() as $r) {
        $recipientCounts[(int)$r['parent_goal_id']] = (int)$r['c'];
    }
}

page_start($roleTitle, 'shared_goals');

?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
  <div class="font-semibold text-slate-900">Push Shared / Departmental Goal</div>
  <div class="text-sm text-slate-500 mt-1">Shared goals are locked for recipients (only weightage editable). Achievements are updated by the primary owner and synced.</div>

  <form method="post" class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-4" id="sharedForm">
    <?= csrf_input() ?>

    <?php if ($current['role'] === 'admin'): ?>
      <div class="md:col-span-2">
        <label class="block text-sm font-medium text-slate-700">Target Mode</label>
        <div class="mt-2 flex items-center gap-4">
          <label class="inline-flex items-center gap-2 text-sm text-slate-700">
            <input type="radio" name="target_mode" value="employees" checked onchange="toggleTargetMode()">
            Selected Employees
          </label>
          <label class="inline-flex items-center gap-2 text-sm text-slate-700">
            <input type="radio" name="target_mode" value="department" onchange="toggleTargetMode()">
            Entire Department
          </label>
        </div>
      </div>
    <?php else: ?>
      <input type="hidden" name="target_mode" value="employees">
    <?php endif; ?>

    <div id="deptBlock" class="hidden">
      <label class="block text-sm font-medium text-slate-700" for="department_id">Department</label>
      <select id="department_id" name="department_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
        <option value="">— Select —</option>
        <?php foreach ($departments as $d): ?>
          <option value="<?= h((string)$d['id']) ?>"><?= h((string)$d['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div id="empBlock" class="md:col-span-2">
      <label class="block text-sm font-medium text-slate-700">Recipients (employees)</label>
      <div class="mt-2 max-h-48 overflow-auto rounded-lg border border-slate-200 p-3 bg-slate-50">
        <?php if (!$employees): ?>
          <div class="text-sm text-slate-500">No eligible employees found.</div>
        <?php else: ?>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
            <?php foreach ($employees as $e): ?>
              <label class="inline-flex items-center gap-2 text-sm text-slate-800">
                <input type="checkbox" name="recipient_ids[]" value="<?= h((string)$e['id']) ?>" class="rounded border-slate-300">
                <?= h((string)$e['full_name']) ?> <span class="text-xs text-slate-500">(<?= h((string)$e['employee_code']) ?>)</span>
              </label>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="text-xs text-slate-400 mt-1">Managers can only push to their direct reports.</div>
    </div>

    <div class="md:col-span-2">
      <label class="block text-sm font-medium text-slate-700" for="primary_owner_id">Primary Owner</label>
      <select id="primary_owner_id" name="primary_owner_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
        <option value="">— Select —</option>
        <?php foreach ($employees as $e): ?>
          <option value="<?= h((string)$e['id']) ?>"><?= h((string)$e['full_name']) ?> (<?= h((string)$e['employee_code']) ?>)</option>
        <?php endforeach; ?>
      </select>
      <div class="text-xs text-slate-400 mt-1">Must be one of the recipients.</div>
    </div>

    <div>
      <label class="block text-sm font-medium text-slate-700" for="thrust_area_id">Thrust Area</label>
      <select id="thrust_area_id" name="thrust_area_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
        <option value="">— Select —</option>
        <?php foreach ($thrustAreas as $t): ?>
          <option value="<?= h((string)$t['id']) ?>"><?= h((string)$t['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <label class="block text-sm font-medium text-slate-700" for="uom_type">UoM</label>
      <select id="uom_type" name="uom_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" onchange="toggleUomFields()" required>
        <?php foreach (UOM_TYPES as $k => $label): ?>
          <option value="<?= h($k) ?>"><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <label class="block text-sm font-medium text-slate-700" for="title">Title</label>
      <input id="title" name="title" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
    </div>

    <div>
      <label class="block text-sm font-medium text-slate-700" for="description">Description</label>
      <input id="description" name="description" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
    </div>

    <div id="targetValueBlock">
      <label class="block text-sm font-medium text-slate-700" for="target_value">Target Value</label>
      <input id="target_value" name="target_value" type="number" step="0.0001" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
    </div>

    <div id="targetDateBlock" class="hidden">
      <label class="block text-sm font-medium text-slate-700" for="target_date">Target Date</label>
      <input id="target_date" name="target_date" type="date" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
    </div>

    <div class="md:col-span-2 flex justify-end">
      <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" type="submit">Push Shared Goal</button>
    </div>
  </form>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
    <div class="font-semibold text-slate-900">Shared Goals — Active Cycle</div>
    <div class="text-sm text-slate-500">Primary goals (owner + recipients)</div>
  </div>
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Title</th>
          <th class="text-left px-4 py-3">Thrust</th>
          <th class="text-left px-4 py-3">Owner</th>
          <th class="text-left px-4 py-3">Recipients</th>
          <th class="text-left px-4 py-3">Target</th>
          <th class="text-left px-4 py-3">Created</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$sharedGoals): ?>
          <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No shared goals pushed yet.</td></tr>
        <?php else: ?>
          <?php foreach ($sharedGoals as $g): ?>
            <?php
              $id = (int)$g['id'];
              $recipientCount = ($recipientCounts[$id] ?? 0) + 1; // include owner
              $target = format_uom_display((string)$g['uom_type'], $g['target_value'], $g['target_date']);
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$g['title']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$g['thrust_name']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$g['owner_name']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$recipientCount) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h($target) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$g['created_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
  function toggleTargetMode(){
    const selected = document.querySelector('input[name="target_mode"]:checked')?.value || 'employees';
    const dept = document.getElementById('deptBlock');
    const emp = document.getElementById('empBlock');
    if(selected === 'department'){
      dept.classList.remove('hidden');
      emp.classList.add('hidden');
    } else {
      dept.classList.add('hidden');
      emp.classList.remove('hidden');
    }
  }
  function toggleUomFields(){
    const uom = document.getElementById('uom_type').value;
    const tv = document.getElementById('targetValueBlock');
    const td = document.getElementById('targetDateBlock');
    if(uom === 'timeline'){
      tv.classList.add('hidden');
      td.classList.remove('hidden');
    } else if(uom === 'min' || uom === 'max'){
      tv.classList.remove('hidden');
      td.classList.add('hidden');
    } else {
      tv.classList.add('hidden');
      td.classList.add('hidden');
    }
  }
  toggleUomFields();
  <?php if ($current['role'] === 'admin'): ?>
    toggleTargetMode();
  <?php endif; ?>
</script>

<?php
page_end();
