<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role(['admin', 'manager']);
require_once __DIR__ . '/header.php';

$pdo = get_db();
$u = current_user();
$cycle = get_active_cycle($pdo);
if (!$cycle) {
    set_flash('error', 'No active cycle configured.');
    redirect('login.php');
}

$cycleId = (int)$cycle['id'];

$summaryQuarter = (string)($_GET['summary_quarter'] ?? '');
if ($summaryQuarter === '' || !in_array($summaryQuarter, QUARTERS, true)) {
    $summaryQuarter = get_current_window($cycle) ?? 'Q1';
    if (!in_array($summaryQuarter, QUARTERS, true)) {
        $summaryQuarter = 'Q1';
    }
}

// Pull employee list + sheet status
$params = [];
if ($u['role'] === 'manager') {
  $where = "WHERE emp.role='employee' AND emp.is_active=1 AND emp.manager_id = ?";
  $params[] = (int)$u['id'];
} else {
  $where = "WHERE emp.role IN ('employee','manager') AND emp.is_active=1";
}

$sql =
    "SELECT
        emp.id AS employee_id,
        emp.employee_code,
        emp.full_name AS employee_name,
        d.name AS department_name,
        mgr.full_name AS manager_name,
        gs.id AS sheet_id,
        gs.status AS sheet_status,
        c1.id AS q1_comment_id,
        c2.id AS q2_comment_id,
        c3.id AS q3_comment_id,
        c4.id AS q4_comment_id
     FROM users emp
     LEFT JOIN departments d ON d.id = emp.department_id
     LEFT JOIN users mgr ON mgr.id = emp.manager_id
     LEFT JOIN goal_sheets gs ON gs.employee_id = emp.id AND gs.cycle_id = ?
     LEFT JOIN checkin_comments c1 ON c1.goal_sheet_id = gs.id AND c1.quarter='Q1'
     LEFT JOIN checkin_comments c2 ON c2.goal_sheet_id = gs.id AND c2.quarter='Q2'
     LEFT JOIN checkin_comments c3 ON c3.goal_sheet_id = gs.id AND c3.quarter='Q3'
     LEFT JOIN checkin_comments c4 ON c4.goal_sheet_id = gs.id AND c4.quarter='Q4'
     " . $where .
    " ORDER BY emp.full_name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute(array_merge([$cycleId], $params));
$rows = $stmt->fetchAll();

function quarter_open_date(array $cycle, string $quarter): string
{
    return match ($quarter) {
        'Q1' => (string)$cycle['q1_open'],
        'Q2' => (string)$cycle['q2_open'],
        'Q3' => (string)$cycle['q3_open'],
        'Q4' => (string)$cycle['q4_open'],
        default => '9999-12-31',
    };
}

function badge(string $state): array
{
    return match ($state) {
        'Done' => ['Done', 'bg-green-100 text-green-700'],
        'Pending' => ['Pending', 'bg-amber-100 text-amber-800'],
        'Not Open' => ['Not Open', 'bg-gray-100 text-gray-700'],
        default => ['—', 'bg-gray-100 text-gray-700'],
    };
}

$today = (new DateTimeImmutable('today'))->format('Y-m-d');

$eligible = 0;
$done = 0;
foreach ($rows as $r) {
    if ((string)($r['sheet_status'] ?? '') !== 'locked') {
        continue;
    }
    $eligible++;
    $has = (int)($r[strtolower($summaryQuarter) . '_comment_id'] ?? 0) > 0;
    if ($has) $done++;
}

$pct = $eligible > 0 ? round(($done / $eligible) * 100.0, 2) : 0.0;

// Employee achievement entry tracking
$empAchievementStmt = $pdo->prepare(
    "SELECT emp.id, emp.employee_code, emp.full_name,
            COUNT(DISTINCT g.id) AS total_goals,
            SUM(CASE WHEN (qa.actual_value IS NOT NULL OR qa.actual_date IS NOT NULL) THEN 1 ELSE 0 END) AS entered_goals
     FROM users emp
     LEFT JOIN goal_sheets gs ON gs.employee_id = emp.id AND gs.cycle_id = ?
     LEFT JOIN goals g ON g.goal_sheet_id = gs.id
     LEFT JOIN quarterly_achievements qa ON qa.goal_id = g.id AND qa.quarter = ?
     WHERE emp.role = 'employee' AND emp.is_active = 1" . ($u['role'] === 'manager' ? " AND emp.manager_id = ?" : "") . "
     GROUP BY emp.id ORDER BY emp.full_name"
);
if ($u['role'] === 'manager') {
    $empAchievementStmt->execute([$cycleId, $summaryQuarter, (int)$u['id']]);
} else {
    $empAchievementStmt->execute([$cycleId, $summaryQuarter]);
}
$empAchievements = $empAchievementStmt->fetchAll();

page_start('Completion Dashboard', 'completion');

?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
    <div>
      <div class="font-semibold text-slate-900">Check-in Completion (Manager Comments)</div>
      <div class="text-sm text-slate-500 mt-1"><?= h((string)$done) ?> of <?= h((string)$eligible) ?> eligible employees completed <?= h($summaryQuarter) ?> check-in (<?= h(number_format($pct, 2)) ?>%).</div>
      <div class="text-xs text-slate-400 mt-1">Eligible = goal sheet is locked (approved).</div>
    </div>
    <form method="get" class="flex items-end gap-2">
      <div>
        <label class="block text-sm font-medium text-slate-700" for="summary_quarter">Summary Quarter</label>
        <select id="summary_quarter" name="summary_quarter" class="mt-1 rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
          <?php foreach (QUARTERS as $qtr): ?>
            <option value="<?= h($qtr) ?>" <?= $summaryQuarter === $qtr ? 'selected' : '' ?>><?= h($qtr) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" type="submit">Apply</button>
    </form>
  </div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
    <div class="font-semibold text-slate-900">Employees</div>
    <div class="text-sm text-slate-500"><?= h((string)count($rows)) ?> total</div>
  </div>
  <div class="overflow-x-auto">
    <table class="min-w-[1100px] w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Emp Code</th>
          <th class="text-left px-4 py-3">Employee</th>
          <th class="text-left px-4 py-3">Department</th>
          <th class="text-left px-4 py-3">Manager</th>
          <th class="text-left px-4 py-3">Goal Sheet</th>
          <th class="text-left px-4 py-3">Q1</th>
          <th class="text-left px-4 py-3">Q2</th>
          <th class="text-left px-4 py-3">Q3</th>
          <th class="text-left px-4 py-3">Q4</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="9" class="px-4 py-10 text-center text-slate-500">No employees found.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <?php
              $sheetStatus = (string)($r['sheet_status'] ?? '');
              $isEligible = ($sheetStatus === 'locked');

              $cells = [];
              foreach (QUARTERS as $qtr) {
                  if (!$isEligible) {
                      $cells[$qtr] = '—';
                      continue;
                  }
                  $open = quarter_open_date($cycle, $qtr);
                  if ($today < $open) {
                      $cells[$qtr] = 'Not Open';
                      continue;
                  }
                  $has = (int)($r[strtolower($qtr) . '_comment_id'] ?? 0) > 0;
                  $cells[$qtr] = $has ? 'Done' : 'Pending';
              }
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$r['employee_code']) ?></td>
              <td class="px-4 py-3 text-slate-900"><?= h((string)$r['employee_name']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['department_name'] ?? '—')) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['manager_name'] ?? '—')) ?></td>
              <td class="px-4 py-3">
                <?php if ($sheetStatus === ''): ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700">No sheet</span>
                <?php elseif ($sheetStatus === 'locked'): ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Locked</span>
                <?php elseif ($sheetStatus === 'submitted'): ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-blue-100 text-blue-700">Submitted</span>
                <?php elseif ($sheetStatus === 'returned'): ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-800">Returned</span>
                <?php else: ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700"><?= h(ucfirst($sheetStatus)) ?></span>
                <?php endif; ?>
              </td>
              <?php foreach (QUARTERS as $qtr): ?>
                <?php [$lbl, $cls] = badge($cells[$qtr]); ?>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-xs <?= h($cls) ?>"><?= h($lbl) ?></span></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6 mt-6">
  <div class="font-semibold text-slate-900 mb-4">Employee Achievement Entry Progress (<?= h($summaryQuarter) ?>)</div>
  <div class="text-xs text-slate-400 mb-4">Tracks whether employees have entered actual achievements for their goals this quarter.</div>
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Employee</th>
          <th class="text-left px-4 py-3">Total Goals</th>
          <th class="text-left px-4 py-3">Entries Made</th>
          <th class="text-left px-4 py-3">Completion %</th>
          <th class="text-left px-4 py-3">Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$empAchievements): ?>
          <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No employees found.</td></tr>
        <?php else: ?>
          <?php foreach ($empAchievements as $ea): ?>
            <?php
              $totalGoals = (int)($ea['total_goals'] ?? 0);
              $entriesCount = (int)($ea['entered_goals'] ?? 0);
              $pctEntry = $totalGoals > 0 ? round(($entriesCount / $totalGoals) * 100.0, 0) : 0;
              $statusBg = $pctEntry === 100 ? 'bg-green-100 text-green-700' : ($pctEntry > 0 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700');
              $statusText = $pctEntry === 100 ? 'Complete' : ($pctEntry > 0 ? 'In Progress' : 'Not Started');
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 text-slate-900"><?= h((string)$ea['full_name']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$totalGoals) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$entriesCount) ?></td>
              <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$pctEntry) ?>%</td>
              <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-xs <?= h($statusBg) ?>"><?= h($statusText) ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php
page_end();
