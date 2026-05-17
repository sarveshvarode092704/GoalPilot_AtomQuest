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
$isAdmin = $u['role'] === 'admin';
$isManager = $u['role'] === 'manager';

// ------------------------------------------------------------
// 1) QoQ Trend (Avg Progress Score)
// ------------------------------------------------------------

$quartersSql = "(SELECT 'Q1' AS quarter UNION ALL SELECT 'Q2' UNION ALL SELECT 'Q3' UNION ALL SELECT 'Q4')";

if ($isAdmin) {
    $trendSql =
        "SELECT q.quarter,
                COALESCE(d.name, 'Unassigned') AS series_label,
                AVG(COALESCE(qa.progress_score, 0)) AS avg_score
         FROM goal_sheets gs
         JOIN users emp ON emp.id = gs.employee_id AND emp.is_active = 1 AND emp.role IN ('employee','manager')
         LEFT JOIN departments d ON d.id = emp.department_id
         JOIN goals g ON g.goal_sheet_id = gs.id
         JOIN $quartersSql q
         LEFT JOIN quarterly_achievements qa ON qa.goal_id = g.id AND qa.quarter = q.quarter
         WHERE gs.cycle_id = ? AND gs.status = 'locked'
         GROUP BY q.quarter, d.id, d.name
         ORDER BY FIELD(q.quarter,'Q1','Q2','Q3','Q4'), series_label ASC";
    $trendStmt = $pdo->prepare($trendSql);
    $trendStmt->execute([$cycleId]);
} else {
    $trendSql =
        "SELECT q.quarter,
                emp.full_name AS series_label,
                AVG(COALESCE(qa.progress_score, 0)) AS avg_score
         FROM goal_sheets gs
         JOIN users emp ON emp.id = gs.employee_id AND emp.is_active = 1 AND emp.role = 'employee'
         JOIN goals g ON g.goal_sheet_id = gs.id
         JOIN $quartersSql q
         LEFT JOIN quarterly_achievements qa ON qa.goal_id = g.id AND qa.quarter = q.quarter
         WHERE gs.cycle_id = ? AND gs.status = 'locked' AND emp.manager_id = ?
         GROUP BY q.quarter, emp.id, emp.full_name
         ORDER BY FIELD(q.quarter,'Q1','Q2','Q3','Q4'), emp.full_name ASC";
    $trendStmt = $pdo->prepare($trendSql);
    $trendStmt->execute([$cycleId, (int)$u['id']]);
}

$trendRows = $trendStmt->fetchAll();
$trendSeries = [];
foreach ($trendRows as $r) {
    $label = (string)$r['series_label'];
    $qtr = (string)$r['quarter'];
    $trendSeries[$label][$qtr] = round((float)$r['avg_score'], 2);
}

$trendDatasets = [];
foreach ($trendSeries as $label => $byQuarter) {
    $data = [];
    foreach (QUARTERS as $qtr) {
        $data[] = (float)($byQuarter[$qtr] ?? 0.0);
    }
    $trendDatasets[] = [
        'label' => $label,
        'data' => $data,
        'tension' => 0.35,
        'borderWidth' => 2,
        'fill' => false,
    ];
}

// ------------------------------------------------------------
// 2) Completion Heatmap (Manager Comments)
// ------------------------------------------------------------

$today = (new DateTimeImmutable('today'))->format('Y-m-d');
if ($isAdmin) {
    $hmSql =
        "SELECT
            emp.id AS employee_id,
            emp.employee_code,
            emp.full_name AS employee_name,
            emp.role,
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
         WHERE emp.is_active=1 AND emp.role IN ('employee','manager')
         ORDER BY emp.full_name ASC";
    $hmStmt = $pdo->prepare($hmSql);
    $hmStmt->execute([$cycleId]);
} else {
    $hmSql =
        "SELECT
            emp.id AS employee_id,
            emp.employee_code,
            emp.full_name AS employee_name,
            emp.role,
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
         WHERE emp.is_active=1 AND emp.role='employee' AND emp.manager_id = ?
         ORDER BY emp.full_name ASC";
    $hmStmt = $pdo->prepare($hmSql);
    $hmStmt->execute([$cycleId, (int)$u['id']]);
}

$heatmapRows = $hmStmt->fetchAll();

function quarter_open(array $cycle, string $quarter): string
{
    return match ($quarter) {
        'Q1' => (string)$cycle['q1_open'],
        'Q2' => (string)$cycle['q2_open'],
        'Q3' => (string)$cycle['q3_open'],
        'Q4' => (string)$cycle['q4_open'],
        default => '9999-12-31',
    };
}

function heat_cell(string $today, array $cycle, string $quarter, string $sheetStatus, bool $hasComment): array
{
    $open = quarter_open($cycle, $quarter);
    if ($today < $open) {
        return ['Not Open', 'bg-gray-100 text-gray-700'];
    }
    if ($sheetStatus !== 'locked') {
        return ['—', 'bg-gray-50 text-gray-500'];
    }
    if ($hasComment) {
        return ['Done', 'bg-green-100 text-green-700'];
    }
    return ['Pending', 'bg-red-100 text-red-700'];
}

// ------------------------------------------------------------
// 3) Goal Distribution (Thrust Area + UoM)
// ------------------------------------------------------------

if ($isAdmin) {
    $thrustSql =
        "SELECT t.name AS label, COUNT(*) AS c
         FROM goals g
         JOIN goal_sheets gs ON gs.id = g.goal_sheet_id
         JOIN users emp ON emp.id = gs.employee_id AND emp.is_active=1 AND emp.role IN ('employee','manager')
         JOIN thrust_areas t ON t.id = g.thrust_area_id
         WHERE gs.cycle_id = ?
         GROUP BY t.id, t.name
         ORDER BY c DESC, t.name ASC";
    $thrustStmt = $pdo->prepare($thrustSql);
    $thrustStmt->execute([$cycleId]);

    $uomSql =
        "SELECT g.uom_type AS label, COUNT(*) AS c
         FROM goals g
         JOIN goal_sheets gs ON gs.id = g.goal_sheet_id
         JOIN users emp ON emp.id = gs.employee_id AND emp.is_active=1 AND emp.role IN ('employee','manager')
         WHERE gs.cycle_id = ?
         GROUP BY g.uom_type
         ORDER BY c DESC, g.uom_type ASC";
    $uomStmt = $pdo->prepare($uomSql);
    $uomStmt->execute([$cycleId]);
} else {
    $thrustSql =
        "SELECT t.name AS label, COUNT(*) AS c
         FROM goals g
         JOIN goal_sheets gs ON gs.id = g.goal_sheet_id
         JOIN users emp ON emp.id = gs.employee_id AND emp.is_active=1 AND emp.role='employee'
         JOIN thrust_areas t ON t.id = g.thrust_area_id
         WHERE gs.cycle_id = ? AND emp.manager_id = ?
         GROUP BY t.id, t.name
         ORDER BY c DESC, t.name ASC";
    $thrustStmt = $pdo->prepare($thrustSql);
    $thrustStmt->execute([$cycleId, (int)$u['id']]);

    $uomSql =
        "SELECT g.uom_type AS label, COUNT(*) AS c
         FROM goals g
         JOIN goal_sheets gs ON gs.id = g.goal_sheet_id
         JOIN users emp ON emp.id = gs.employee_id AND emp.is_active=1 AND emp.role='employee'
         WHERE gs.cycle_id = ? AND emp.manager_id = ?
         GROUP BY g.uom_type
         ORDER BY c DESC, g.uom_type ASC";
    $uomStmt = $pdo->prepare($uomSql);
    $uomStmt->execute([$cycleId, (int)$u['id']]);
}

$thrustRows = $thrustStmt->fetchAll();
$uomRows = $uomStmt->fetchAll();

$thrustLabels = [];
$thrustCounts = [];
foreach ($thrustRows as $r) {
    $thrustLabels[] = (string)$r['label'];
    $thrustCounts[] = (int)$r['c'];
}

$uomLabels = [];
$uomCounts = [];
foreach ($uomRows as $r) {
    $key = (string)$r['label'];
    $uomLabels[] = UOM_TYPES[$key] ?? $key;
    $uomCounts[] = (int)$r['c'];
}

// ------------------------------------------------------------
// 4) Manager Effectiveness Table (Admin)
// ------------------------------------------------------------

$mgrStats = [];
if ($isAdmin) {
    $mgrSql =
        "SELECT
            m.id AS manager_id,
            m.full_name AS manager_name,
            COALESCE(ts.team_size, 0) AS team_size,
            COALESCE(ap.approved_sheets, 0) AS approved_sheets,
            COALESCE(ap.avg_days, 0) AS avg_approval_days,
            COALESCE(q1.done, 0) AS q1_done,
            COALESCE(q1.total, 0) AS q1_total,
            COALESCE(q2.done, 0) AS q2_done,
            COALESCE(q2.total, 0) AS q2_total,
            COALESCE(ROUND(100 * q1.done / NULLIF(q1.total, 0), 2), 0) AS q1_pct,
            COALESCE(ROUND(100 * q2.done / NULLIF(q2.total, 0), 2), 0) AS q2_pct,
            COALESCE(ROUND((COALESCE(100 * q1.done / NULLIF(q1.total, 0), 0) + COALESCE(100 * q2.done / NULLIF(q2.total, 0), 0)) / 2, 2), 0) AS avg_pct
         FROM users m
         LEFT JOIN (
            SELECT manager_id, COUNT(*) AS team_size
            FROM users
            WHERE role='employee' AND is_active=1 AND manager_id IS NOT NULL
            GROUP BY manager_id
         ) ts ON ts.manager_id = m.id
         LEFT JOIN (
            SELECT approved_by AS manager_id,
                   COUNT(*) AS approved_sheets,
                   AVG(TIMESTAMPDIFF(DAY, submitted_at, approved_at)) AS avg_days
            FROM goal_sheets
            WHERE cycle_id = ? AND status='locked'
              AND approved_by IS NOT NULL AND submitted_at IS NOT NULL AND approved_at IS NOT NULL
            GROUP BY approved_by
         ) ap ON ap.manager_id = m.id
         LEFT JOIN (
            SELECT emp.manager_id AS manager_id,
                   SUM(CASE WHEN c.id IS NOT NULL THEN 1 ELSE 0 END) AS done,
                   COUNT(*) AS total
            FROM goal_sheets gs
            JOIN users emp ON emp.id = gs.employee_id AND emp.role='employee' AND emp.is_active=1
            LEFT JOIN checkin_comments c ON c.goal_sheet_id = gs.id AND c.quarter='Q1'
            WHERE gs.cycle_id = ? AND gs.status='locked'
            GROUP BY emp.manager_id
         ) q1 ON q1.manager_id = m.id
         LEFT JOIN (
            SELECT emp.manager_id AS manager_id,
                   SUM(CASE WHEN c.id IS NOT NULL THEN 1 ELSE 0 END) AS done,
                   COUNT(*) AS total
            FROM goal_sheets gs
            JOIN users emp ON emp.id = gs.employee_id AND emp.role='employee' AND emp.is_active=1
            LEFT JOIN checkin_comments c ON c.goal_sheet_id = gs.id AND c.quarter='Q2'
            WHERE gs.cycle_id = ? AND gs.status='locked'
            GROUP BY emp.manager_id
         ) q2 ON q2.manager_id = m.id
         WHERE m.role='manager' AND m.is_active=1
         ORDER BY avg_pct ASC, m.full_name ASC";
    $mgrStmt = $pdo->prepare($mgrSql);
    $mgrStmt->execute([$cycleId, $cycleId, $cycleId]);
    $mgrStats = $mgrStmt->fetchAll();
}

page_start('Analytics (Bonus)', 'analytics');

?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
  <div class="font-semibold text-slate-900">Analytics Dashboard</div>
  <div class="text-sm text-slate-500 mt-1">
    Cycle: <span class="font-medium"><?= h((string)$cycle['cycle_name']) ?></span>
    <?php if ($isAdmin): ?>
      · View: <span class="font-medium">All departments</span>
    <?php else: ?>
      · View: <span class="font-medium">My team</span>
    <?php endif; ?>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-2">
    <div class="font-semibold text-slate-900">QoQ Trend</div>
    <div class="text-sm text-slate-500 mt-1">Average progress score by quarter</div>
    <canvas id="trendChart" class="mt-4"></canvas>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-2">
    <div class="font-semibold text-slate-900">Completion Heatmap</div>
    <div class="text-sm text-slate-500 mt-1">Green = done, Red = not done, Grey = window not open (manager comments)</div>

    <div class="overflow-x-auto mt-4">
      <table class="min-w-[900px] w-full text-sm">
        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
          <tr>
            <th class="text-left px-4 py-3">Employee</th>
            <th class="text-left px-4 py-3">Role</th>
            <th class="text-left px-4 py-3">Department</th>
            <th class="text-left px-4 py-3">Goal Sheet</th>
            <?php foreach (QUARTERS as $qtr): ?>
              <th class="text-left px-4 py-3"><?= h($qtr) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (!$heatmapRows): ?>
            <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No users found.</td></tr>
          <?php else: ?>
            <?php foreach ($heatmapRows as $r): ?>
              <?php
                $sheetStatus = (string)($r['sheet_status'] ?? '');
                $role = (string)($r['role'] ?? '');
              ?>
              <tr class="even:bg-gray-50 hover:bg-gray-50">
                <td class="px-4 py-3 font-medium text-slate-900">
                  <?= h((string)$r['employee_name']) ?>
                  <span class="text-xs text-slate-400 font-normal">(<?= h((string)$r['employee_code']) ?>)</span>
                </td>
                <td class="px-4 py-3 text-slate-700"><?= h(ucfirst($role)) ?></td>
                <td class="px-4 py-3 text-slate-700"><?= h((string)($r['department_name'] ?? '—')) ?></td>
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
                  <?php
                    $hasComment = (int)($r[strtolower($qtr) . '_comment_id'] ?? 0) > 0;
                    [$lbl, $cls] = heat_cell($today, $cycle, $qtr, $sheetStatus, $hasComment);
                  ?>
                  <td class="px-4 py-3">
                    <span class="px-2 py-0.5 rounded-full text-xs <?= h($cls) ?>"><?= h($lbl) ?></span>
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <div class="font-semibold text-slate-900">Goal Distribution</div>
    <div class="text-sm text-slate-500 mt-1">By thrust area</div>
    <canvas id="thrustPie" class="mt-4"></canvas>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <div class="font-semibold text-slate-900">Goal Distribution</div>
    <div class="text-sm text-slate-500 mt-1">By UoM type</div>
    <canvas id="uomPie" class="mt-4"></canvas>
  </div>

  <?php if ($isAdmin): ?>
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-2">
      <div class="font-semibold text-slate-900">Manager Effectiveness</div>
      <div class="text-sm text-slate-500 mt-1">Sorted by average check-in completion (worst first)</div>

      <div class="overflow-x-auto mt-4">
        <table class="min-w-[1100px] w-full text-sm">
          <thead class="bg-gray-50 text-xs uppercase text-gray-500">
            <tr>
              <th class="text-left px-4 py-3">Manager</th>
              <th class="text-left px-4 py-3">Team Size</th>
              <th class="text-left px-4 py-3">Goals Approved</th>
              <th class="text-left px-4 py-3">Avg Approval Days</th>
              <th class="text-left px-4 py-3">Q1 Check-in %</th>
              <th class="text-left px-4 py-3">Q2 Check-in %</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$mgrStats): ?>
              <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No managers found.</td></tr>
            <?php else: ?>
              <?php foreach ($mgrStats as $m): ?>
                <tr class="even:bg-gray-50 hover:bg-gray-50">
                  <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$m['manager_name']) ?></td>
                  <td class="px-4 py-3 text-slate-700"><?= h((string)$m['team_size']) ?></td>
                  <td class="px-4 py-3 text-slate-700"><?= h((string)$m['approved_sheets']) ?></td>
                  <td class="px-4 py-3 text-slate-700"><?= h(number_format((float)$m['avg_approval_days'], 2)) ?></td>
                  <td class="px-4 py-3 text-slate-700"><?= h(number_format((float)$m['q1_pct'], 2)) ?>%</td>
                  <td class="px-4 py-3 text-slate-700"><?= h(number_format((float)$m['q2_pct'], 2)) ?>%</td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
  const trendLabels = <?= json_encode(QUARTERS, JSON_UNESCAPED_SLASHES) ?>;
  const trendDatasets = <?= json_encode($trendDatasets, JSON_UNESCAPED_SLASHES) ?>;
  new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: { labels: trendLabels, datasets: trendDatasets },
    options: {
      responsive: true,
      scales: { y: { beginAtZero: true, max: 100 } },
      plugins: { legend: { position: 'bottom' } }
    }
  });

  new Chart(document.getElementById('thrustPie'), {
    type: 'pie',
    data: {
      labels: <?= json_encode($thrustLabels, JSON_UNESCAPED_SLASHES) ?>,
      datasets: [{ data: <?= json_encode($thrustCounts, JSON_UNESCAPED_SLASHES) ?> }]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
  });

  new Chart(document.getElementById('uomPie'), {
    type: 'pie',
    data: {
      labels: <?= json_encode($uomLabels, JSON_UNESCAPED_SLASHES) ?>,
      datasets: [{ data: <?= json_encode($uomCounts, JSON_UNESCAPED_SLASHES) ?> }]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
  });
</script>

<?php
page_end();
