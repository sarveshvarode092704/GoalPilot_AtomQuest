<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role('manager');
require_once __DIR__ . '/header.php';

$pdo = get_db();
$cycle = get_active_cycle($pdo);
if (!$cycle) {
    set_flash('error', 'No active cycle configured.');
    redirect('login.php');
}

$u = current_user();
$cycleId = (int)$cycle['id'];

$directStmt = $pdo->prepare("SELECT COUNT(*) AS c FROM users WHERE manager_id = ? AND role = 'employee' AND is_active = 1");
$directStmt->execute([(int)$u['id']]);
$directReports = (int)($directStmt->fetch()['c'] ?? 0);

$pendingStmt = $pdo->prepare(
    "SELECT COUNT(*) AS c
     FROM goal_sheets gs
     JOIN users emp ON emp.id = gs.employee_id
     WHERE emp.manager_id = ? AND gs.cycle_id = ? AND gs.status = 'submitted'"
);
$pendingStmt->execute([(int)$u['id'], $cycleId]);
$pendingApprovals = (int)($pendingStmt->fetch()['c'] ?? 0);

$approvedStmt = $pdo->prepare(
    "SELECT COUNT(*) AS c
     FROM goal_sheets gs
     JOIN users emp ON emp.id = gs.employee_id
     WHERE emp.manager_id = ? AND gs.cycle_id = ? AND gs.status = 'locked'"
);
$approvedStmt->execute([(int)$u['id'], $cycleId]);
$approvedCount = (int)($approvedStmt->fetch()['c'] ?? 0);

$window = get_current_window($cycle);
$currentQuarter = in_array($window, QUARTERS, true) ? $window : null;

$checkinsPending = 0;
if ($currentQuarter) {
    $checkStmt = $pdo->prepare(
        "SELECT COUNT(*) AS c
         FROM goal_sheets gs
         JOIN users emp ON emp.id = gs.employee_id
         LEFT JOIN checkin_comments cc
           ON cc.goal_sheet_id = gs.id AND cc.quarter = ?
         WHERE emp.manager_id = ? AND gs.cycle_id = ? AND gs.status = 'locked' AND cc.id IS NULL"
    );
    $checkStmt->execute([$currentQuarter, (int)$u['id'], $cycleId]);
    $checkinsPending = (int)($checkStmt->fetch()['c'] ?? 0);
}

$completionPct = ($directReports > 0) ? round(($approvedCount / $directReports) * 100.0, 2) : 0.0;

$quickStmt = $pdo->prepare(
    "SELECT gs.id, emp.full_name, d.name AS department_name, gs.submitted_at, gs.total_weightage
     FROM goal_sheets gs
     JOIN users emp ON emp.id = gs.employee_id
     LEFT JOIN departments d ON d.id = emp.department_id
     WHERE emp.manager_id = ? AND gs.cycle_id = ? AND gs.status = 'submitted'
     ORDER BY gs.submitted_at DESC
     LIMIT 5"
);
$quickStmt->execute([(int)$u['id'], $cycleId]);
$quick = $quickStmt->fetchAll();

page_start('Manager Dashboard', 'mgr_dashboard');

?>

<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Direct Reports</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h((string)$directReports) ?></div>
  </div>

  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Pending Approvals</div>
    <div class="mt-2 text-3xl font-bold text-slate-900">
      <?= h((string)$pendingApprovals) ?>
      <?php if ($pendingApprovals > 0): ?>
        <span class="ml-2 px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-700">Action needed</span>
      <?php endif; ?>
    </div>
    <div class="mt-3">
      <a class="text-sm font-medium text-indigo-600 hover:text-indigo-700" href="<?= h(url('mgr_review.php')) ?>">Open Team Goals</a>
    </div>
  </div>

  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Approved This Cycle</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h((string)$approvedCount) ?></div>
  </div>

  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Check-ins Pending <?= $currentQuarter ? h('(' . $currentQuarter . ')') : '' ?></div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h((string)$checkinsPending) ?></div>
    <div class="mt-3">
      <a class="text-sm font-medium text-indigo-600 hover:text-indigo-700" href="<?= h(url('mgr_checkin.php')) ?>">Open Team Check-ins</a>
    </div>
  </div>
</div>

<div class="mt-6 bg-white rounded-xl shadow-sm p-6 border border-slate-200">
  <div class="flex items-center justify-between">
    <div>
      <div class="text-sm text-slate-500">Team Completion</div>
      <div class="text-2xl font-bold text-slate-900"><?= h(number_format($completionPct, 2)) ?>%</div>
    </div>
    <div class="w-72">
      <div class="bg-gray-200 rounded-full h-2">
        <div class="bg-indigo-500 h-2 rounded-full" style="width: <?= h((string)min(100.0, max(0.0, $completionPct))) ?>%"></div>
      </div>
      <div class="text-xs text-slate-400 mt-2"><?= h((string)$approvedCount) ?> of <?= h((string)$directReports) ?> locked</div>
    </div>
  </div>
</div>

<div class="mt-6 bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
    <div class="font-semibold text-slate-900">Pending Approval — Quick Links</div>
    <a class="text-sm font-medium text-indigo-600 hover:text-indigo-700" href="<?= h(url('mgr_review.php')) ?>">View all</a>
  </div>
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Employee</th>
          <th class="text-left px-4 py-3">Department</th>
          <th class="text-left px-4 py-3">Submitted</th>
          <th class="text-left px-4 py-3">Weightage</th>
          <th class="text-left px-4 py-3">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$quick): ?>
          <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No pending approvals.</td></tr>
        <?php else: ?>
          <?php foreach ($quick as $r): ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$r['full_name']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['department_name'] ?? '—')) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['submitted_at'] ?? '—')) ?></td>
              <td class="px-4 py-3 text-slate-900 font-medium"><?= h(number_format((float)$r['total_weightage'], 2)) ?>%</td>
              <td class="px-4 py-3">
                <a class="text-sm font-medium text-indigo-600 hover:text-indigo-700" href="<?= h(url('mgr_review.php?sheet_id=' . urlencode((string)$r['id']))) ?>">Review</a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php
page_end();
