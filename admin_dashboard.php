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

$empCount = (int)($pdo->query("SELECT COUNT(*) AS c FROM users WHERE role='employee' AND is_active=1")->fetch()['c'] ?? 0);
$mgrCount = (int)($pdo->query("SELECT COUNT(*) AS c FROM users WHERE role='manager' AND is_active=1")->fetch()['c'] ?? 0);

$submittedStmt = $pdo->prepare(
    "SELECT COUNT(*) AS c
     FROM goal_sheets gs
     JOIN users u ON u.id = gs.employee_id
     WHERE gs.cycle_id = ? AND u.role='employee' AND u.is_active=1
       AND gs.status IN ('submitted','returned','approved','locked')"
);
$submittedStmt->execute([$cycleId]);
$submittedCount = (int)($submittedStmt->fetch()['c'] ?? 0);

$approvedStmt = $pdo->prepare(
    "SELECT COUNT(*) AS c
     FROM goal_sheets gs
     JOIN users u ON u.id = gs.employee_id
     WHERE gs.cycle_id = ? AND u.role='employee' AND u.is_active=1
       AND gs.status IN ('approved','locked')"
);
$approvedStmt->execute([$cycleId]);
$approvedCount = (int)($approvedStmt->fetch()['c'] ?? 0);

$submittedPct = $empCount > 0 ? round(($submittedCount / $empCount) * 100.0, 2) : 0.0;
$approvedPct = $empCount > 0 ? round(($approvedCount / $empCount) * 100.0, 2) : 0.0;

$deptStmt = $pdo->prepare(
    "SELECT d.id, d.name,
            COALESCE(COUNT(u.id), 0) AS employees,
            COALESCE(SUM(CASE WHEN gs.status IN ('submitted','returned','approved','locked') THEN 1 ELSE 0 END), 0) AS submitted,
            COALESCE(SUM(CASE WHEN gs.status IN ('approved','locked') THEN 1 ELSE 0 END), 0) AS approved
     FROM departments d
     LEFT JOIN users u
       ON u.department_id = d.id AND u.role='employee' AND u.is_active=1
     LEFT JOIN goal_sheets gs
       ON gs.employee_id = u.id AND gs.cycle_id = ?
     GROUP BY d.id, d.name
     ORDER BY d.name ASC"
);
$deptStmt->execute([$cycleId]);
$deptRows = $deptStmt->fetchAll();

// --- Server API Cost calculations ---
$reqStats = $pdo->query("
    SELECT COUNT(*) AS total_req,
           COALESCE(SUM(cost_usd), 0) AS total_cost,
           COALESCE(AVG(response_time_ms), 0) AS avg_time
    FROM request_logs
")->fetch();

$totalRequests = (int)($reqStats['total_req'] ?? 0);
$totalCost = (float)($reqStats['total_cost'] ?? 0.0);
$avgTime = (float)($reqStats['avg_time'] ?? 0.0);
$avgCostPerRequest = $totalRequests > 0 ? ($totalCost / $totalRequests) : 0.0;

$recentLogsStmt = $pdo->query("
    SELECT rl.*, u.full_name 
    FROM request_logs rl
    LEFT JOIN users u ON u.id = rl.user_id
    ORDER BY rl.created_at DESC
    LIMIT 10
");
$recentLogs = $recentLogsStmt->fetchAll();

page_start('Admin Dashboard', 'admin_dashboard');

?>

<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Total Employees</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h((string)$empCount) ?></div>
  </div>
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Total Managers</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h((string)$mgrCount) ?></div>
  </div>
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Active Cycle</div>
    <div class="mt-2 text-xl font-bold text-slate-900"><?= h((string)$cycle['cycle_name']) ?></div>
    <div class="text-xs text-slate-400 mt-1">Window: <?= h(get_current_window($cycle) ?? '—') ?></div>
  </div>
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Goal Sheets Submitted</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h(number_format($submittedPct, 2)) ?>%</div>
    <div class="text-xs text-slate-400 mt-1"><?= h((string)$submittedCount) ?> of <?= h((string)$empCount) ?></div>
  </div>
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Goal Sheets Approved</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h(number_format($approvedPct, 2)) ?>%</div>
    <div class="text-xs text-slate-400 mt-1"><?= h((string)$approvedCount) ?> of <?= h((string)$empCount) ?></div>
  </div>
</div>

<!-- Server API Request Cost Profiler KPI Row -->
<h3 class="text-lg font-bold text-slate-900 mt-8 mb-4">System Performance & Server Cost Logs</h3>
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Total System Requests</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h(number_format($totalRequests)) ?></div>
    <div class="text-xs text-slate-400 mt-1">Logged page & API events</div>
  </div>
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Total Simulated Server Cost</div>
    <div class="mt-2 text-3xl font-bold text-slate-900">$<?= h(number_format($totalCost, 6)) ?></div>
    <div class="text-xs text-slate-400 mt-1">Based on dynamic routing tiers</div>
  </div>
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Avg. Cost Per Request</div>
    <div class="mt-2 text-3xl font-bold text-slate-900">$<?= h(number_format($avgCostPerRequest, 6)) ?></div>
    <div class="text-xs text-slate-400 mt-1">Simulated resource unit cost</div>
  </div>
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Avg. Response Duration</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h(number_format($avgTime, 1)) ?> <span class="text-sm text-slate-500 font-medium">ms</span></div>
    <div class="text-xs text-slate-400 mt-1">Real-time server script time</div>
  </div>
</div>

<div class="mt-8 flex flex-wrap gap-2">
  <a class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" href="<?= h(url('admin_unlock.php')) ?>">Unlock Goal Sheet</a>
  <a class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm font-medium hover:bg-slate-50" href="<?= h(url('admin_shared.php')) ?>">Push Shared Goal</a>
  <a class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm font-medium hover:bg-slate-50" href="<?= h(url('admin_cycles.php')) ?>">Manage Cycles</a>
</div>

<div class="mt-8 bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
    <div class="font-semibold text-slate-900">Department-wise Completion</div>
    <div class="text-sm text-slate-500">Submitted / Approved (this cycle)</div>
  </div>
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Department</th>
          <th class="text-left px-4 py-3">Employees</th>
          <th class="text-left px-4 py-3">Submitted</th>
          <th class="text-left px-4 py-3">Approved</th>
          <th class="text-left px-4 py-3">Approval %</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$deptRows): ?>
          <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No departments found.</td></tr>
        <?php else: ?>
          <?php foreach ($deptRows as $r): ?>
            <?php
              $employees = (int)$r['employees'];
              $approved = (int)$r['approved'];
              $pct = $employees > 0 ? round(($approved / $employees) * 100.0, 2) : 0.0;
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$r['name']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$employees) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$r['submitted']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$approved) ?></td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <div class="w-32 bg-gray-200 rounded-full h-2"><div class="bg-indigo-500 h-2 rounded-full" style="width: <?= h((string)min(100.0, max(0.0, $pct))) ?>%"></div></div>
                  <div class="text-slate-700 text-sm font-medium"><?= h(number_format($pct, 2)) ?>%</div>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- API/Server Request and Billing Logs Table -->
<div class="mt-8 bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
    <div class="font-semibold text-slate-900">Recent Server & API Cost Logs</div>
    <div class="text-sm text-slate-500">Real-time Request Billing Analysis</div>
  </div>
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Time</th>
          <th class="text-left px-4 py-3">Method</th>
          <th class="text-left px-4 py-3">Page / API Endpoint</th>
          <th class="text-left px-4 py-3">User</th>
          <th class="text-left px-4 py-3">IP Address</th>
          <th class="text-left px-4 py-3">Response Time</th>
          <th class="text-left px-4 py-3">Simulated Cost (USD)</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$recentLogs): ?>
          <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No request logs found. Start navigating pages to record traffic!</td></tr>
        <?php else: ?>
          <?php foreach ($recentLogs as $log): ?>
            <?php 
              $methodColor = ($log['method'] === 'POST') ? 'bg-blue-100 text-blue-700' : 'bg-green-100 text-green-700';
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 text-xs text-slate-500 font-mono"><?= h(date('H:i:s d M Y', strtotime((string)$log['created_at']))) ?></td>
              <td class="px-4 py-3">
                <span class="px-2 py-0.5 rounded-full text-xs font-semibold <?= h($methodColor) ?>"><?= h((string)$log['method']) ?></span>
              </td>
              <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$log['url']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($log['full_name'] ?? 'Guest / Public')) ?></td>
              <td class="px-4 py-3 text-slate-500 font-mono text-xs"><?= h((string)$log['ip_address']) ?></td>
              <td class="px-4 py-3 text-slate-900 font-mono font-bold"><?= h((string)$log['response_time_ms']) ?> ms</td>
              <td class="px-4 py-3 text-amber-500 font-mono font-bold">$<?= h(number_format((float)$log['cost_usd'], 6)) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php
page_end();

