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

$window = get_current_window($cycle);
$currentQuarter = in_array($window, QUARTERS, true) ? $window : null;

$sheetId = isset($_GET['sheet_id']) ? (int)$_GET['sheet_id'] : 0;
$quarter = (string)($_GET['quarter'] ?? ($currentQuarter ?: 'Q1'));
if (!in_array($quarter, QUARTERS, true)) {
    $quarter = $currentQuarter ?: 'Q1';
}

function score_row_class(float $score): string
{
    if ($score >= 75) return 'bg-green-50';
    if ($score >= 50) return 'bg-amber-50';
    return 'bg-red-50';
}

if ($sheetId > 0) {
    $sheetStmt = $pdo->prepare(
        "SELECT gs.*, emp.full_name, emp.employee_code, emp.manager_id, d.name AS department_name
         FROM goal_sheets gs
         JOIN users emp ON emp.id = gs.employee_id
         LEFT JOIN departments d ON d.id = emp.department_id
         WHERE gs.id = ? AND gs.cycle_id = ?
         LIMIT 1"
    );
    $sheetStmt->execute([$sheetId, $cycleId]);
    $sheet = $sheetStmt->fetch();
    if (!$sheet || (int)$sheet['manager_id'] !== (int)$u['id']) {
        set_flash('error', 'Sheet not found or access denied.');
        redirect('mgr_checkin.php');
    }
    if ((string)$sheet['status'] !== 'locked') {
      set_flash('warning', 'Check-ins are available only after goals are locked (approved).');
      redirect('mgr_checkin.php');
    }

    $rowsStmt = $pdo->prepare(
        'SELECT g.*, t.name AS thrust_name,
                qa.actual_value, qa.actual_date, qa.status AS ach_status, qa.progress_score
         FROM goals g
         JOIN thrust_areas t ON t.id = g.thrust_area_id
         LEFT JOIN quarterly_achievements qa
           ON qa.goal_id = g.id AND qa.quarter = ?
         WHERE g.goal_sheet_id = ?
         ORDER BY g.sort_order ASC, g.id ASC'
    );
    $rowsStmt->execute([$quarter, $sheetId]);
    $rows = $rowsStmt->fetchAll();

    $overall = calculate_overall_progress($pdo, (int)$sheetId, $quarter);

    $commentStmt = $pdo->prepare('SELECT * FROM checkin_comments WHERE goal_sheet_id = ? AND quarter = ? LIMIT 1');
    $commentStmt->execute([$sheetId, $quarter]);
    $existingComment = $commentStmt->fetch();

    $prevStmt = $pdo->prepare('SELECT quarter, comment, updated_at FROM checkin_comments WHERE goal_sheet_id = ? ORDER BY updated_at DESC');
    $prevStmt->execute([$sheetId]);
    $prevComments = $prevStmt->fetchAll();

    $canEditComment = is_window_open($quarter, $cycle);

    page_start('Employee Check-in', 'mgr_checkin');

    ?>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
      <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
          <div class="text-sm text-slate-500">Employee</div>
          <div class="text-xl font-bold text-slate-900"><?= h((string)$sheet['full_name']) ?> <span class="text-sm text-slate-500 font-medium">(<?= h((string)$sheet['employee_code']) ?>)</span></div>
          <div class="text-sm text-slate-600 mt-1">Department: <?= h((string)($sheet['department_name'] ?? '—')) ?> · Quarter: <?= h($quarter) ?></div>
        </div>
        <div class="text-right">
          <div class="text-sm text-slate-500">Overall Score</div>
          <div class="text-2xl font-bold text-slate-900" id="overallScoreText"><?= h(number_format((float)$overall, 2)) ?>%</div>
          <div class="w-64 mt-2">
            <div class="bg-gray-200 rounded-full h-2">
              <div id="overallBar" class="bg-indigo-500 h-2 rounded-full" style="width: <?= h((string)min(100.0, max(0.0, (float)$overall))) ?>%"></div>
            </div>
          </div>
        </div>
      </div>

      <div class="mt-4">
        <a class="text-sm font-medium text-indigo-600 hover:text-indigo-700" href="<?= h(url('mgr_checkin.php')) ?>">Back to Team Table</a>
      </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden mb-6">
      <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-50 text-xs uppercase text-gray-500">
            <tr>
              <th class="text-left px-4 py-3">Thrust Area</th>
              <th class="text-left px-4 py-3">Goal</th>
              <th class="text-left px-4 py-3">Target</th>
              <th class="text-left px-4 py-3">Actual</th>
              <th class="text-left px-4 py-3">Status</th>
              <th class="text-left px-4 py-3">Score</th>
              <th class="text-left px-4 py-3">Weightage</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No goals in this sheet.</td></tr>
            <?php else: ?>
              <?php foreach ($rows as $r): ?>
                <?php
                  $uom = (string)$r['uom_type'];
                  $target = format_uom_display($uom, $r['target_value'], $r['target_date']);
                  $actual = ($uom === 'timeline') ? ($r['actual_date'] ?? null) : ($r['actual_value'] ?? null);
                  $score = ($r['progress_score'] !== null) ? (float)$r['progress_score'] : compute_progress_score($r, [
                      'actual_value' => $r['actual_value'] ?? null,
                      'actual_date' => $r['actual_date'] ?? null,
                      'status' => $r['ach_status'] ?? 'not_started',
                  ]);
                ?>
                <tr class="even:bg-gray-50 hover:bg-gray-50 <?= h(score_row_class($score)) ?>">
                  <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$r['thrust_name']) ?></td>
                  <td class="px-4 py-3">
                    <div class="font-medium text-slate-900"><?= h((string)$r['title']) ?></div>
                  </td>
                  <td class="px-4 py-3 text-slate-700"><?= h($target) ?></td>
                  <td class="px-4 py-3 text-slate-700"><?= h($actual === null || $actual === '' ? '—' : (string)$actual) ?></td>
                  <td class="px-4 py-3 text-slate-700"><?= h(ACHIEVEMENT_STATUSES[(string)($r['ach_status'] ?? 'not_started')] ?? '—') ?></td>
                  <td class="px-4 py-3 font-medium text-slate-900"><?= h(number_format($score, 2)) ?></td>
                  <td class="px-4 py-3 text-slate-700"><?= h(number_format((float)$r['weightage'], 2)) ?>%</td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
      <div class="font-semibold text-slate-900">Manager's Check-in Notes for <?= h($quarter) ?></div>
      <?php if (!$canEditComment): ?>
        <div class="text-sm text-slate-500 mt-1">Comment editing is closed for this quarter.</div>
      <?php endif; ?>

      <div class="mt-4">
        <textarea id="mgrComment" rows="5" class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" <?= $canEditComment ? '' : 'disabled' ?>><?= h((string)($existingComment['comment'] ?? '')) ?></textarea>
      </div>

      <div class="mt-4 flex items-center justify-between gap-3">
        <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700 <?= $canEditComment ? '' : 'opacity-50 cursor-not-allowed' ?>" <?= $canEditComment ? '' : 'disabled' ?> onclick="saveComment()">Save Comment</button>
        <details class="text-sm text-slate-700">
          <summary class="cursor-pointer text-slate-600">Previous comments</summary>
          <div class="mt-2 space-y-2">
            <?php foreach ($prevComments as $pc): ?>
              <div class="p-3 rounded-lg bg-slate-50 border border-slate-200">
                <div class="text-xs text-slate-500"><?= h((string)$pc['quarter']) ?> · <?= h((string)$pc['updated_at']) ?></div>
                <div class="text-sm text-slate-800 mt-1"><?= h((string)$pc['comment']) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        </details>
      </div>
    </div>

    <div id="toast" class="fixed bottom-5 right-5 hidden"></div>
    <script>
      const csrf = <?= json_encode(csrf_token()) ?>;
      function toast(message, type='success'){
        const el = document.getElementById('toast');
        el.className = 'fixed bottom-5 right-5 px-4 py-3 rounded-lg shadow-sm text-sm ' + (type==='error' ? 'bg-red-600 text-white' : 'bg-emerald-600 text-white');
        el.textContent = message;
        el.classList.remove('hidden');
        setTimeout(()=>el.classList.add('hidden'), 3000);
      }
      async function saveComment(){
        const comment = document.getElementById('mgrComment').value.trim();
        if(!comment){ toast('Comment is required.', 'error'); return; }
        const fd = new FormData();
        fd.append('csrf_token', csrf);
        fd.append('sheet_id', <?= json_encode((string)$sheetId) ?>);
        fd.append('quarter', <?= json_encode($quarter) ?>);
        fd.append('comment', comment);
        const res = await fetch('<?= h(url('ajax.php')) ?>?action=save_checkin_comment', { method: 'POST', body: fd });
        const data = await res.json().catch(() => null);
        if(!data || !data.ok){ toast((data && data.error) ? data.error : 'Save failed.', 'error'); return; }
        toast(data.message || 'Saved');
      }
    </script>

    <?php
    page_end();
    exit;
}

page_start('Team Check-ins', 'mgr_checkin');

if (!$currentQuarter) {
    ?>
    <div class="bg-amber-50 border-l-4 border-amber-500 text-amber-800 p-4 rounded">
      <div class="font-semibold">No active check-in window</div>
      <div class="text-sm mt-1">Team check-in views are available during a quarter window (Q1–Q4).</div>
    </div>
    <?php
    page_end();
    exit;
}

// Team table
$teamStmt = $pdo->prepare(
    "SELECT emp.id AS employee_id, emp.full_name, emp.employee_code,
            gs.id AS sheet_id, gs.status AS sheet_status,
            (SELECT COUNT(*) FROM goals g WHERE g.goal_sheet_id = gs.id) AS goals_count,
            (SELECT COUNT(*)
               FROM goals g
               JOIN quarterly_achievements qa ON qa.goal_id = g.id AND qa.quarter = ?
              WHERE g.goal_sheet_id = gs.id
                AND (qa.actual_value IS NOT NULL OR qa.actual_date IS NOT NULL)
            ) AS updated_goals,
            (SELECT COUNT(*) FROM checkin_comments cc WHERE cc.goal_sheet_id = gs.id AND cc.quarter = ?) AS has_comment
     FROM users emp
     LEFT JOIN goal_sheets gs ON gs.employee_id = emp.id AND gs.cycle_id = ?
     WHERE emp.manager_id = ? AND emp.role = 'employee' AND emp.is_active = 1
     ORDER BY emp.full_name ASC"
);
$teamStmt->execute([$currentQuarter, $currentQuarter, $cycleId, (int)$u['id']]);
$team = $teamStmt->fetchAll();

?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 mb-6">
  <div class="text-sm text-slate-600">Current quarter: <span class="font-medium"><?= h($currentQuarter) ?></span></div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Employee</th>
          <th class="text-left px-4 py-3">Goals</th>
          <th class="text-left px-4 py-3"><?= h($currentQuarter) ?> Updated</th>
          <th class="text-left px-4 py-3">Overall Score</th>
          <th class="text-left px-4 py-3">Check-in Done</th>
          <th class="text-left px-4 py-3">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$team): ?>
          <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No direct reports found.</td></tr>
        <?php else: ?>
          <?php foreach ($team as $r): ?>
            <?php
              $sheetId = $r['sheet_id'] ?? null;
              $sheetStatus = (string)($r['sheet_status'] ?? '');
              $overall = 0.0;
              if ($sheetId && $sheetStatus === 'locked') {
                  $overall = calculate_overall_progress($pdo, (int)$sheetId, $currentQuarter);
              }
              $done = ((int)($r['has_comment'] ?? 0) > 0);
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3">
                <div class="font-medium text-slate-900"><?= h((string)$r['full_name']) ?></div>
                <div class="text-xs text-slate-400"><?= h((string)$r['employee_code']) ?></div>
              </td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['goals_count'] ?? 0)) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['updated_goals'] ?? 0)) ?></td>
              <td class="px-4 py-3 font-medium text-slate-900"><?= h(number_format($overall, 2)) ?>%</td>
              <td class="px-4 py-3">
                <?php if ($done): ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Done</span>
                <?php else: ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-700">Pending</span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3">
                <?php if ($sheetId && $sheetStatus === 'locked'): ?>
                  <a class="text-sm font-medium text-indigo-600 hover:text-indigo-700" href="<?= h(url('mgr_checkin.php?sheet_id=' . urlencode((string)$sheetId) . '&quarter=' . urlencode($currentQuarter))) ?>">View & Comment</a>
                <?php elseif ($sheetId): ?>
                  <span class="text-slate-400">Not locked</span>
                <?php else: ?>
                  <span class="text-slate-400">No sheet</span>
                <?php endif; ?>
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
