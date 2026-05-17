<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role(['admin', 'manager']);
require_once __DIR__ . '/header.php';

$pdo = get_db();
$u = current_user();

$cycles = $pdo->query('SELECT id, cycle_name, year, is_active FROM goal_cycles ORDER BY is_active DESC, id DESC')->fetchAll();
$activeCycle = get_active_cycle($pdo);
if (!$activeCycle) {
    set_flash('error', 'No active cycle configured.');
    redirect('login.php');
}

$cycleId = (int)($_GET['cycle_id'] ?? $activeCycle['id']);
$quarter = (string)($_GET['quarter'] ?? 'Annual');
$statusFilter = (string)($_GET['status'] ?? '');
$deptId = (int)($_GET['department_id'] ?? 0);
$q = trim((string)($_GET['q'] ?? ''));
$export = (int)($_GET['export'] ?? 0) === 1;
$format = (string)($_GET['format'] ?? 'csv');

if ($quarter !== 'Annual' && !in_array($quarter, QUARTERS, true)) {
    $quarter = 'Annual';
}

$departments = $pdo->query('SELECT id, name FROM departments ORDER BY name ASC')->fetchAll();

function format_actual(string $uomType, mixed $actualValue, mixed $actualDate): string
{
    if ($uomType === 'timeline') {
        return $actualDate ? (string)$actualDate : '—';
    }
    if ($uomType === 'zero') {
        return ($actualValue === null) ? '—' : (string)$actualValue;
    }
    return ($actualValue === null) ? '—' : (string)$actualValue;
}

function compute_overall_for_sheet(PDO $pdo, int $sheetId, string $quarter): float
{
    $stmt = $pdo->prepare(
        'SELECT g.weightage, qa.progress_score
         FROM goals g
         LEFT JOIN quarterly_achievements qa
           ON qa.goal_id = g.id AND qa.quarter = ?
         WHERE g.goal_sheet_id = ?'
    );
    $stmt->execute([$quarter, $sheetId]);
    $rows = $stmt->fetchAll();
    $sum = 0.0;
    foreach ($rows as $r) {
        $w = (float)$r['weightage'];
        $score = $r['progress_score'] === null ? 0.0 : (float)$r['progress_score'];
        $sum += ($w / 100.0) * $score;
    }
    return round($sum, 2);
}

// ------------------------------------------------------------
// Data query
// ------------------------------------------------------------

$where = ' WHERE gs.cycle_id = ?';
$params = [$cycleId];

if ($u['role'] === 'manager') {
    $where .= ' AND emp.manager_id = ?';
    $params[] = (int)$u['id'];
} else {
    if ($deptId > 0) {
        $where .= ' AND emp.department_id = ?';
        $params[] = $deptId;
    }
}

if ($q !== '') {
    $where .= ' AND (emp.full_name LIKE ? OR emp.employee_code LIKE ? OR emp.email LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($statusFilter === 'submitted') {
    $where .= " AND gs.status = 'submitted'";
} elseif ($statusFilter === 'approved') {
    $where .= " AND gs.status = 'locked'";
}

$sql =
    'SELECT
        emp.employee_code,
        emp.full_name AS employee_name,
        emp.email AS employee_email,
        d.name AS department_name,
        mgr.full_name AS manager_name,
        gs.id AS sheet_id,
        gs.status AS sheet_status,
        g.id AS goal_id,
        g.sort_order,
        t.name AS thrust_name,
        g.title AS goal_title,
        g.uom_type,
        g.target_value,
        g.target_date,
        g.weightage,
        qa1.actual_value AS q1_actual_value,
        qa1.actual_date  AS q1_actual_date,
        qa1.progress_score AS q1_score,
        qa2.actual_value AS q2_actual_value,
        qa2.actual_date  AS q2_actual_date,
        qa2.progress_score AS q2_score,
        qa3.actual_value AS q3_actual_value,
        qa3.actual_date  AS q3_actual_date,
        qa3.progress_score AS q3_score,
        qa4.actual_value AS q4_actual_value,
        qa4.actual_date  AS q4_actual_date,
        qa4.progress_score AS q4_score
     FROM goal_sheets gs
     JOIN users emp ON emp.id = gs.employee_id
     LEFT JOIN departments d ON d.id = emp.department_id
     LEFT JOIN users mgr ON mgr.id = emp.manager_id
     JOIN goals g ON g.goal_sheet_id = gs.id
     JOIN thrust_areas t ON t.id = g.thrust_area_id
     LEFT JOIN quarterly_achievements qa1 ON qa1.goal_id = g.id AND qa1.quarter = "Q1"
     LEFT JOIN quarterly_achievements qa2 ON qa2.goal_id = g.id AND qa2.quarter = "Q2"
     LEFT JOIN quarterly_achievements qa3 ON qa3.goal_id = g.id AND qa3.quarter = "Q3"
     LEFT JOIN quarterly_achievements qa4 ON qa4.goal_id = g.id AND qa4.quarter = "Q4"'
    . $where .
    ' ORDER BY emp.full_name ASC, gs.id ASC, g.sort_order ASC, g.id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Precompute overall scores per sheet
$sheetOverall = [];
foreach ($rows as $r) {
    $sid = (int)$r['sheet_id'];
    if (!isset($sheetOverall[$sid])) {
    $q1 = compute_overall_for_sheet($pdo, $sid, 'Q1');
    $q2 = compute_overall_for_sheet($pdo, $sid, 'Q2');
    $q3 = compute_overall_for_sheet($pdo, $sid, 'Q3');
    $q4 = compute_overall_for_sheet($pdo, $sid, 'Q4');
    $annual = round(($q1 + $q2 + $q3 + $q4) / 4.0, 2);
        $sheetOverall[$sid] = [
      'Q1' => $q1,
      'Q2' => $q2,
      'Q3' => $q3,
      'Q4' => $q4,
      'Annual' => $annual,
        ];
    }
}

if ($export) {
  $exportDate = (new DateTimeImmutable('today'))->format('Y-m-d');
  $headers = [
        'Employee Code', 'Employee Name', 'Department', 'Manager',
        'Thrust', 'Goal', 'UoM', 'Target', 'Weightage',
        'Q1 Actual', 'Q1 Score',
        'Q2 Actual', 'Q2 Score',
        'Q3 Actual', 'Q3 Score',
        'Q4 Actual', 'Q4 Score',
        'Weighted Overall',
    ];
  if ($format === 'excel') {
      header("Content-Type: application/vnd.ms-excel; charset=utf-8");
      header('Content-Disposition: attachment; filename="GoalPilot_Achievement_Report_' . $exportDate . '.xls"');
      echo '<table border="1"><tr><th>' . implode('</th><th>', $headers) . '</th></tr>';
      foreach ($rows as $r) {
          $sid = (int)$r['sheet_id'];
          $overall = $sheetOverall[$sid][$quarter] ?? $sheetOverall[$sid]['Annual'];
          $target = format_uom_display((string)$r['uom_type'], $r['target_value'], $r['target_date']);
          echo '<tr><td>' . implode('</td><td>', [
              h((string)$r['employee_code']),
              h((string)$r['employee_name']),
              h((string)($r['department_name'] ?? '')),
              h((string)($r['manager_name'] ?? '')),
              h((string)$r['thrust_name']),
              h((string)$r['goal_title']),
              h((string)(UOM_TYPES[(string)$r['uom_type']] ?? (string)$r['uom_type'])),
              h($target),
              number_format((float)$r['weightage'], 2),
              h(format_actual((string)$r['uom_type'], $r['q1_actual_value'], $r['q1_actual_date'])),
              ($r['q1_score'] === null ? '' : number_format((float)$r['q1_score'], 2)),
              h(format_actual((string)$r['uom_type'], $r['q2_actual_value'], $r['q2_actual_date'])),
              ($r['q2_score'] === null ? '' : number_format((float)$r['q2_score'], 2)),
              h(format_actual((string)$r['uom_type'], $r['q3_actual_value'], $r['q3_actual_date'])),
              ($r['q3_score'] === null ? '' : number_format((float)$r['q3_score'], 2)),
              h(format_actual((string)$r['uom_type'], $r['q4_actual_value'], $r['q4_actual_date'])),
              ($r['q4_score'] === null ? '' : number_format((float)$r['q4_score'], 2)),
              number_format((float)$overall, 2),
          ]) . '</td></tr>';
      }
      echo '</table>';
      exit;
  }
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="GoalPilot_Achievement_Report_' . $exportDate . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);

    foreach ($rows as $r) {
        $sid = (int)$r['sheet_id'];
        $overall = $sheetOverall[$sid][$quarter] ?? $sheetOverall[$sid]['Annual'];
        $target = format_uom_display((string)$r['uom_type'], $r['target_value'], $r['target_date']);
        fputcsv($out, [
            (string)$r['employee_code'],
            (string)$r['employee_name'],
            (string)($r['department_name'] ?? ''),
            (string)($r['manager_name'] ?? ''),
            (string)$r['thrust_name'],
            (string)$r['goal_title'],
            (string)(UOM_TYPES[(string)$r['uom_type']] ?? (string)$r['uom_type']),
            $target,
            number_format((float)$r['weightage'], 2),
            format_actual((string)$r['uom_type'], $r['q1_actual_value'], $r['q1_actual_date']),
            ($r['q1_score'] === null ? '' : number_format((float)$r['q1_score'], 2)),
            format_actual((string)$r['uom_type'], $r['q2_actual_value'], $r['q2_actual_date']),
            ($r['q2_score'] === null ? '' : number_format((float)$r['q2_score'], 2)),
            format_actual((string)$r['uom_type'], $r['q3_actual_value'], $r['q3_actual_date']),
            ($r['q3_score'] === null ? '' : number_format((float)$r['q3_score'], 2)),
            format_actual((string)$r['uom_type'], $r['q4_actual_value'], $r['q4_actual_date']),
            ($r['q4_score'] === null ? '' : number_format((float)$r['q4_score'], 2)),
            number_format((float)$overall, 2),
        ]);
    }
    fclose($out);
    exit;
}

page_start('Reports', 'reports');

?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
  <div class="font-semibold text-slate-900">Achievement Report</div>
  <div class="text-sm text-slate-500 mt-1">Filter by cycle, department, quarter, employee, and status. Export to CSV from the same filters.</div>

  <form method="get" class="mt-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div>
      <label class="block text-sm font-medium text-slate-700" for="cycle_id">Cycle</label>
      <select id="cycle_id" name="cycle_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
        <?php foreach ($cycles as $c): ?>
          <option value="<?= h((string)$c['id']) ?>" <?= ((int)$c['id'] === $cycleId) ? 'selected' : '' ?>><?= h((string)$c['cycle_name']) ?><?= ((int)$c['is_active'] === 1) ? ' (Active)' : '' ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <?php if ($u['role'] === 'admin'): ?>
      <div>
        <label class="block text-sm font-medium text-slate-700" for="department_id">Department</label>
        <select id="department_id" name="department_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
          <option value="0">All</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?= h((string)$d['id']) ?>" <?= ((int)$d['id'] === $deptId) ? 'selected' : '' ?>><?= h((string)$d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <div>
      <label class="block text-sm font-medium text-slate-700" for="quarter">Weighted Overall</label>
      <select id="quarter" name="quarter" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
        <option value="Annual" <?= $quarter === 'Annual' ? 'selected' : '' ?>>Annual (Avg of Q1–Q4)</option>
        <?php foreach (QUARTERS as $qtr): ?>
          <option value="<?= h($qtr) ?>" <?= $quarter === $qtr ? 'selected' : '' ?>><?= h($qtr) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div>
      <label class="block text-sm font-medium text-slate-700" for="status">Status</label>
      <select id="status" name="status" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
        <option value="" <?= $statusFilter === '' ? 'selected' : '' ?>>All</option>
        <option value="submitted" <?= $statusFilter === 'submitted' ? 'selected' : '' ?>>Submitted</option>
        <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Approved (Locked)</option>
      </select>
    </div>

    <div class="sm:col-span-2 lg:col-span-2">
      <label class="block text-sm font-medium text-slate-700" for="q">Employee Search</label>
      <input id="q" name="q" value="<?= h($q) ?>" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" placeholder="Name / code / email">
    </div>

    <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap items-end gap-2 mt-2">
      <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">Apply</button>
      <?php
        $qs = $_GET;
        $qs['export'] = '1';
        $qs['format'] = 'csv';
        $csvUrl = 'reports.php?' . http_build_query($qs);
        $qs['format'] = 'excel';
        $excelUrl = 'reports.php?' . http_build_query($qs);
      ?>
      <a class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm font-medium hover:bg-slate-50" href="<?= h(url($csvUrl)) ?>">Export CSV</a>
      <a class="px-4 py-2 rounded-lg bg-green-600 text-white text-sm font-medium hover:bg-green-700" href="<?= h(url($excelUrl)) ?>">Export Excel</a>
    </div>
  </form>

  <div class="mt-4 text-xs text-slate-400">Note: Weighted Overall is calculated at the sheet level and repeated per goal row.</div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
    <div class="font-semibold text-slate-900">Results</div>
    <div class="text-sm text-slate-500"><?= h((string)count($rows)) ?> goal row(s)</div>
  </div>

  <!-- Dummy top scrollbar -->
  <div class="overflow-x-auto" id="topScrollContainer">
    <div style="height: 1px;" id="topScrollInner"></div>
  </div>

  <div class="overflow-x-auto pb-3" id="tableScrollContainer">
    <table class="min-w-[1400px] w-full text-sm" id="reportsTable">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Emp Code</th>
          <th class="text-left px-4 py-3">Employee</th>
          <th class="text-left px-4 py-3">Department</th>
          <th class="text-left px-4 py-3">Manager</th>
          <th class="text-left px-4 py-3">Thrust</th>
          <th class="text-left px-4 py-3">Goal</th>
          <th class="text-left px-4 py-3">UoM</th>
          <th class="text-left px-4 py-3">Target</th>
          <th class="text-left px-4 py-3">Weight</th>
          <th class="text-left px-4 py-3">Q1 Actual</th>
          <th class="text-left px-4 py-3">Q1 Score</th>
          <th class="text-left px-4 py-3">Q2 Actual</th>
          <th class="text-left px-4 py-3">Q2 Score</th>
          <th class="text-left px-4 py-3">Q3 Actual</th>
          <th class="text-left px-4 py-3">Q3 Score</th>
          <th class="text-left px-4 py-3">Q4 Actual</th>
          <th class="text-left px-4 py-3">Q4 Score</th>
          <th class="text-left px-4 py-3">Weighted Overall (<?= h($quarter) ?>)</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="18" class="px-4 py-10 text-center text-slate-500">No results found.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <?php
              $sid = (int)$r['sheet_id'];
              $overall = $sheetOverall[$sid][$quarter] ?? $sheetOverall[$sid]['Annual'];
              $target = format_uom_display((string)$r['uom_type'], $r['target_value'], $r['target_date']);
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$r['employee_code']) ?></td>
              <td class="px-4 py-3 text-slate-900"><?= h((string)$r['employee_name']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['department_name'] ?? '—')) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['manager_name'] ?? '—')) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$r['thrust_name']) ?></td>
              <td class="px-4 py-3 text-slate-900"><?= h((string)$r['goal_title']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h(UOM_TYPES[(string)$r['uom_type']] ?? (string)$r['uom_type']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h($target) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h(number_format((float)$r['weightage'], 2)) ?>%</td>
              <td class="px-4 py-3 text-slate-700"><?= h(format_actual((string)$r['uom_type'], $r['q1_actual_value'], $r['q1_actual_date'])) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h($r['q1_score'] === null ? '—' : number_format((float)$r['q1_score'], 2)) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h(format_actual((string)$r['uom_type'], $r['q2_actual_value'], $r['q2_actual_date'])) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h($r['q2_score'] === null ? '—' : number_format((float)$r['q2_score'], 2)) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h(format_actual((string)$r['uom_type'], $r['q3_actual_value'], $r['q3_actual_date'])) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h($r['q3_score'] === null ? '—' : number_format((float)$r['q3_score'], 2)) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h(format_actual((string)$r['uom_type'], $r['q4_actual_value'], $r['q4_actual_date'])) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h($r['q4_score'] === null ? '—' : number_format((float)$r['q4_score'], 2)) ?></td>
              <td class="px-4 py-3 font-medium text-slate-900"><?= h(number_format((float)$overall, 2)) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
  document.addEventListener("DOMContentLoaded", () => {
    const topContainer = document.getElementById("topScrollContainer");
    const topInner = document.getElementById("topScrollInner");
    const tableContainer = document.getElementById("tableScrollContainer");
    const table = document.getElementById("reportsTable");

    if (topContainer && topInner && tableContainer && table) {
      // Sync widths so the top scrollbar matches the bottom one
      const syncWidths = () => {
        topInner.style.width = table.scrollWidth + "px";
      };
      
      syncWidths();
      window.addEventListener("resize", syncWidths);
      // Re-sync after a brief delay in case fonts/layout take a moment
      setTimeout(syncWidths, 100);

      let isSyncingLeftScroll = false;
      let isSyncingRightScroll = false;

      topContainer.addEventListener("scroll", function() {
        if (!isSyncingLeftScroll) {
          isSyncingRightScroll = true;
          tableContainer.scrollLeft = this.scrollLeft;
        }
        isSyncingLeftScroll = false;
      });

      tableContainer.addEventListener("scroll", function() {
        if (!isSyncingRightScroll) {
          isSyncingLeftScroll = true;
          topContainer.scrollLeft = this.scrollLeft;
        }
        isSyncingRightScroll = false;
      });
    }
  });
</script>

<?php
page_end();
