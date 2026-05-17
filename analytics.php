<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role('admin');
require_once __DIR__ . '/header.php';

$pdo = get_db();
$cycle = get_active_cycle($pdo);
if (!$cycle) {
    set_flash('error', 'No active cycle configured.');
    redirect('login.php');
}

$cycleId = (int)$cycle['id'];
$currentQuarter = get_current_window($cycle);

// Goal sheet status distribution
$statusStmt = $pdo->prepare('SELECT status, COUNT(*) AS c FROM goal_sheets WHERE cycle_id = ? GROUP BY status');
$statusStmt->execute([$cycleId]);
$statusRows = $statusStmt->fetchAll();
$statusCounts = ['draft' => 0, 'submitted' => 0, 'returned' => 0, 'locked' => 0, 'approved' => 0];
foreach ($statusRows as $r) {
    $statusCounts[(string)$r['status']] = (int)$r['c'];
}

// Department approval %
$deptStmt = $pdo->prepare(
    "SELECT d.name,
            COALESCE(COUNT(u.id),0) AS employees,
            COALESCE(SUM(CASE WHEN gs.status='locked' THEN 1 ELSE 0 END),0) AS locked
     FROM departments d
     LEFT JOIN users u ON u.department_id=d.id AND u.role='employee' AND u.is_active=1
     LEFT JOIN goal_sheets gs ON gs.employee_id=u.id AND gs.cycle_id=?
     GROUP BY d.id, d.name
     ORDER BY d.name ASC"
);
$deptStmt->execute([$cycleId]);
$deptRows = $deptStmt->fetchAll();

$deptLabels = [];
$deptRates = [];
foreach ($deptRows as $r) {
    $deptLabels[] = (string)$r['name'];
    $emp = (int)$r['employees'];
    $locked = (int)$r['locked'];
    $deptRates[] = $emp > 0 ? round(($locked / $emp) * 100.0, 2) : 0.0;
}

// Current quarter check-in completion (manager comments) among locked sheets
$checkin = ['done' => 0, 'pending' => 0, 'not_open' => 0];
if ($currentQuarter && in_array($currentQuarter, QUARTERS, true)) {
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $open = match ($currentQuarter) {
        'Q1' => (string)$cycle['q1_open'],
        'Q2' => (string)$cycle['q2_open'],
        'Q3' => (string)$cycle['q3_open'],
        'Q4' => (string)$cycle['q4_open'],
        default => '9999-12-31',
    };
  $lockedCountStmt = $pdo->prepare("SELECT COUNT(*) AS c FROM goal_sheets WHERE cycle_id = ? AND status = 'locked'");
  $lockedCountStmt->execute([$cycleId]);
  $lockedCount = (int)($lockedCountStmt->fetch()['c'] ?? 0);
    if ($today < $open) {
    $checkin['not_open'] = $lockedCount;
    } else {
        $stmt = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN c.id IS NULL THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN c.id IS NOT NULL THEN 1 ELSE 0 END) AS done
             FROM goal_sheets gs
             LEFT JOIN checkin_comments c ON c.goal_sheet_id = gs.id AND c.quarter = ?
             WHERE gs.cycle_id = ? AND gs.status = 'locked'"
        );
        $stmt->execute([$currentQuarter, $cycleId]);
        $r = $stmt->fetch() ?: ['pending' => 0, 'done' => 0];
        $checkin['pending'] = (int)$r['pending'];
        $checkin['done'] = (int)$r['done'];
    }
}

page_start('Analytics (Bonus)', 'analytics');

?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <div class="font-semibold text-slate-900">Goal Sheet Status</div>
    <div class="text-sm text-slate-500 mt-1">Active cycle distribution</div>
    <canvas id="statusChart" class="mt-4"></canvas>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
    <div class="font-semibold text-slate-900">Department Approval %</div>
    <div class="text-sm text-slate-500 mt-1">Locked sheets / employees</div>
    <canvas id="deptChart" class="mt-4"></canvas>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-2">
    <div class="font-semibold text-slate-900">Current Quarter Check-ins</div>
    <div class="text-sm text-slate-500 mt-1">Manager comments for <?= h($currentQuarter ?: '—') ?></div>
    <canvas id="checkinChart" class="mt-4"></canvas>
  </div>
</div>

<script>
  const statusData = <?= json_encode($statusCounts, JSON_UNESCAPED_SLASHES) ?>;
  new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    data: {
      labels: ['Draft','Submitted','Returned','Locked','Approved'],
      datasets: [{
        data: [statusData.draft||0, statusData.submitted||0, statusData.returned||0, statusData.locked||0, statusData.approved||0],
      }]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
  });

  new Chart(document.getElementById('deptChart'), {
    type: 'bar',
    data: {
      labels: <?= json_encode($deptLabels, JSON_UNESCAPED_SLASHES) ?>,
      datasets: [{
        label: 'Approval %',
        data: <?= json_encode($deptRates, JSON_UNESCAPED_SLASHES) ?>,
      }]
    },
    options: {
      responsive: true,
      scales: { y: { beginAtZero: true, max: 100 } },
      plugins: { legend: { display: false } }
    }
  });

  new Chart(document.getElementById('checkinChart'), {
    type: 'pie',
    data: {
      labels: ['Done','Pending','Not Open'],
      datasets: [{
        data: [<?= (int)$checkin['done'] ?>, <?= (int)$checkin['pending'] ?>, <?= (int)$checkin['not_open'] ?>],
      }]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
  });
</script>

<?php
page_end();
