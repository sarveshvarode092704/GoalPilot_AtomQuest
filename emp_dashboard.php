<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role('employee');

require_once __DIR__ . '/header.php';

$pdo = get_db();
$cycle = get_active_cycle($pdo);
if (!$cycle) {
    set_flash('error', 'No active cycle configured.');
    redirect('login.php');
}

$u = current_user();
$sheet = get_or_create_goal_sheet($pdo, (int)$u['id'], (int)$cycle['id']);

$countStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM goals WHERE goal_sheet_id = ?');
$countStmt->execute([(int)$sheet['id']]);
$goalCount = (int)($countStmt->fetch()['c'] ?? 0);

$window = get_current_window($cycle);
$currentQuarter = in_array($window, QUARTERS, true) ? $window : null;

$overallScore = null;
if ($currentQuarter && (string)$sheet['status'] === 'locked') {
    $overallScore = calculate_overall_progress($pdo, (int)$sheet['id'], $currentQuarter);
}

page_start('Employee Dashboard', 'emp_dashboard');

function status_badge_class(string $status): string
{
    return match ($status) {
        'draft' => 'bg-gray-100 text-gray-600',
        'submitted' => 'bg-blue-100 text-blue-600',
        'returned' => 'bg-red-100 text-red-600',
        'approved', 'locked' => 'bg-green-100 text-green-700',
        default => 'bg-gray-100 text-gray-600',
    };
}

?>

<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Goal Sheet Status</div>
    <div class="mt-2 flex items-center gap-2">
      <div class="text-2xl font-bold text-slate-900"><?= h(ucfirst((string)$sheet['status'])) ?></div>
      <span class="px-2 py-0.5 rounded-full text-xs <?= h(status_badge_class((string)$sheet['status'])) ?>">
        <?= h(ucfirst((string)$sheet['status'])) ?>
      </span>
    </div>
    <div class="mt-3">
      <a class="text-sm font-medium text-indigo-600 hover:text-indigo-700" href="<?= h(url('emp_goals.php')) ?>">Go to My Goal Sheet</a>
    </div>
  </div>

  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Goals Added</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h((string)$goalCount) ?> <span class="text-sm text-slate-500 font-medium">/ <?= h((string)MAX_GOALS_PER_SHEET) ?></span></div>
  </div>

  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Total Weightage</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h(number_format((float)$sheet['total_weightage'], 2)) ?>%</div>
    <div class="mt-2 text-xs text-slate-400">Must be <?= h((string)TOTAL_WEIGHTAGE_REQUIRED) ?>% to submit</div>
  </div>

  <div class="bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="text-sm text-slate-500">Current Window</div>
    <div class="mt-2 text-3xl font-bold text-slate-900"><?= h($window ? $window : '—') ?></div>
    <div class="mt-3">
      <a class="text-sm font-medium text-indigo-600 hover:text-indigo-700" href="<?= h(url('emp_checkin.php')) ?>">Open Check-in</a>
    </div>
  </div>
</div>

<?php if ($overallScore !== null): ?>
  <div class="mt-6 bg-white rounded-xl shadow-sm p-6 border border-slate-200">
    <div class="flex items-center justify-between">
      <div>
        <div class="text-sm text-slate-500">Overall <?= h($currentQuarter) ?> Score</div>
        <div class="text-2xl font-bold text-slate-900"><?= h(number_format((float)$overallScore, 2)) ?>%</div>
      </div>
      <div class="w-64">
        <div class="bg-gray-200 rounded-full h-2">
          <div class="bg-indigo-500 h-2 rounded-full" style="width: <?= h((string)min(100.0, max(0.0, (float)$overallScore))) ?>%"></div>
        </div>
        <div class="text-xs text-slate-400 mt-2">Weighted average across all goals</div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php
page_end();
