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

$window = get_current_window($cycle);
if ($window === 'goal_setting') {
    redirect('emp_goals.php');
}

$u = current_user();
$sheet = get_or_create_goal_sheet($pdo, (int)$u['id'], (int)$cycle['id']);

$currentQuarter = in_array($window, QUARTERS, true) ? $window : null;
$selectedQuarter = (string)($_GET['quarter'] ?? ($currentQuarter ?: 'Q1'));
if (!in_array($selectedQuarter, QUARTERS, true)) {
    $selectedQuarter = $currentQuarter ?: 'Q1';
}

$sheetLocked = ((string)$sheet['status'] === 'locked');
$isEditableQuarter = $sheetLocked && $currentQuarter && $selectedQuarter === $currentQuarter && is_window_open($selectedQuarter, $cycle);

// Next window banner helper
function next_window_date(array $cycle): ?string
{
    $today = date('Y-m-d');
    $candidates = [];
    foreach (['goal_setting_open','q1_open','q2_open','q3_open','q4_open'] as $k) {
        if (!empty($cycle[$k]) && is_string($cycle[$k]) && $cycle[$k] > $today) {
            $candidates[] = $cycle[$k];
        }
    }
    sort($candidates);
    return $candidates[0] ?? null;
}

$stmt = $pdo->prepare(
    'SELECT g.*, t.name AS thrust_name,
            qa.actual_value, qa.actual_date, qa.status AS ach_status, qa.progress_score, qa.employee_notes
     FROM goals g
     JOIN thrust_areas t ON t.id = g.thrust_area_id
     LEFT JOIN quarterly_achievements qa
       ON qa.goal_id = g.id AND qa.quarter = ?
     WHERE g.goal_sheet_id = ?
     ORDER BY g.sort_order ASC, g.id ASC'
);
$stmt->execute([$selectedQuarter, (int)$sheet['id']]);
$rows = $stmt->fetchAll();

$overall = $sheetLocked ? calculate_overall_progress($pdo, (int)$sheet['id'], $selectedQuarter) : 0.0;

$updatedCount = 0;
foreach ($rows as $r) {
    $uom = (string)$r['uom_type'];
    $hasActual = false;
    if ($uom === 'timeline') {
        $hasActual = !empty($r['actual_date']);
    } else {
        $hasActual = ($r['actual_value'] !== null && $r['actual_value'] !== '');
    }
    if ($hasActual) {
        $updatedCount++;
    }
}

page_start($selectedQuarter . ' Check-in', 'emp_checkin');

?>

<?php if (!$currentQuarter): ?>
  <div class="bg-amber-50 border-l-4 border-amber-500 text-amber-800 p-4 rounded mb-4">
    <div class="font-semibold">No active check-in window</div>
    <div class="text-sm mt-1">
      <?php $next = next_window_date($cycle); ?>
      <?php if ($next): ?>
        Next window opens on <span class="font-medium"><?= h($next) ?></span>.
      <?php else: ?>
        No upcoming windows are configured for the active cycle.
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php if (!$sheetLocked): ?>
  <div class="bg-amber-50 border-l-4 border-amber-500 text-amber-800 p-4 rounded mb-4">
    <div class="font-semibold">Goals not locked yet</div>
    <div class="text-sm mt-1">You can enter achievements only after your goal sheet is approved and locked.</div>
    <div class="mt-3">
      <a class="text-sm font-medium text-indigo-600 hover:text-indigo-700" href="<?= h(url('emp_goals.php')) ?>">Go to My Goal Sheet</a>
    </div>
  </div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
    <div>
      <div class="text-sm text-slate-500">Overall <?= h($selectedQuarter) ?> Score</div>
      <div class="text-2xl font-bold text-slate-900" id="overallScoreText"><?= h(number_format((float)$overall, 2)) ?>%</div>
      <div class="text-xs text-slate-400 mt-1" id="pendingText">
        <?= h((string)$updatedCount) ?> of <?= h((string)count($rows)) ?> goals updated
      </div>
    </div>
    <div class="w-full md:w-80">
      <div class="bg-gray-200 rounded-full h-2">
        <div id="overallBar" class="bg-indigo-500 h-2 rounded-full" style="width: <?= h((string)min(100.0, max(0.0, (float)$overall))) ?>%"></div>
      </div>
    </div>
  </div>

  <div class="mt-4 flex items-center gap-2">
    <?php foreach (QUARTERS as $q): ?>
      <?php
        $isCurrent = ($currentQuarter === $q);
        $isSelected = ($selectedQuarter === $q);
        $btn = 'px-3 py-1.5 rounded-lg text-sm font-medium border';
        if ($isSelected) {
            $btn .= ' bg-indigo-600 text-white border-indigo-600';
        } elseif ($isCurrent) {
            $btn .= ' bg-white text-indigo-700 border-indigo-200 hover:bg-indigo-50';
        } else {
            $btn .= ' bg-white text-slate-600 border-slate-200 hover:bg-slate-50';
        }
      ?>
      <a class="<?= h($btn) ?>" href="<?= h(url('emp_checkin.php?quarter=' . urlencode($q))) ?>"><?= h($q) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Thrust Area</th>
          <th class="text-left px-4 py-3">Goal</th>
          <th class="text-left px-4 py-3">UoM</th>
          <th class="text-left px-4 py-3">Target</th>
          <th class="text-left px-4 py-3"><?= h($selectedQuarter) ?> Actual</th>
          <th class="text-left px-4 py-3">Status</th>
          <th class="text-left px-4 py-3">Progress Score</th>
          <th class="text-left px-4 py-3">Notes</th>
          <th class="text-left px-4 py-3">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr>
            <td colspan="9" class="px-4 py-10 text-center text-slate-500">No goals found for your sheet.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <?php
              $uom = (string)$r['uom_type'];
              $target = format_uom_display($uom, $r['target_value'], $r['target_date']);
              $isShared = ((int)$r['is_shared'] === 1);
              $isPrimary = ((int)($r['primary_owner_id'] ?? 0) === (int)$u['id']);
              $canEditRow = $isEditableQuarter && (!$isShared || $isPrimary);
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50" data-goal='<?= h(json_encode($r, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>'>
              <td class="px-4 py-3">
                <div class="font-medium text-slate-900"><?= h((string)$r['thrust_name']) ?></div>
              </td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <div class="font-medium text-slate-900"><?= h((string)$r['title']) ?></div>
                  <?php if ($isShared): ?>
                    <span class="px-2 py-0.5 rounded-full text-xs bg-indigo-100 text-indigo-700">Shared</span>
                  <?php endif; ?>
                </div>
              </td>
              <td class="px-4 py-3 text-slate-700"><?= h(UOM_TYPES[$uom] ?? $uom) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h($target) ?></td>
              <td class="px-4 py-3">
                <?php if ($canEditRow): ?>
                  <?php if ($uom === 'timeline'): ?>
                    <input type="date" class="w-40 rounded-lg border border-slate-300 px-2 py-1 focus:ring-2 focus:ring-indigo-500 focus:outline-none" value="<?= h((string)($r['actual_date'] ?? '')) ?>" data-field="actual_date" oninput="recalcRow(this)">
                  <?php else: ?>
                    <input type="number" step="0.0001" class="w-32 rounded-lg border border-slate-300 px-2 py-1 focus:ring-2 focus:ring-indigo-500 focus:outline-none" value="<?= h((string)($r['actual_value'] ?? '')) ?>" data-field="actual_value" oninput="recalcRow(this)">
                  <?php endif; ?>
                <?php else: ?>
                  <span class="text-slate-700">
                    <?php if ($uom === 'timeline'): ?>
                      <?= h((string)($r['actual_date'] ?? '—')) ?>
                    <?php else: ?>
                      <?= h(($r['actual_value'] === null || $r['actual_value'] === '') ? '—' : (string)$r['actual_value']) ?>
                    <?php endif; ?>
                  </span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3">
                <?php if ($canEditRow): ?>
                  <select class="rounded-lg border border-slate-300 px-2 py-1 focus:ring-2 focus:ring-indigo-500 focus:outline-none" data-field="status" onchange="recalcRow(this)">
                    <?php foreach (ACHIEVEMENT_STATUSES as $k => $lbl): ?>
                      <option value="<?= h($k) ?>" <?= ((string)($r['ach_status'] ?? 'not_started') === $k) ? 'selected' : '' ?>><?= h($lbl) ?></option>
                    <?php endforeach; ?>
                  </select>
                <?php else: ?>
                  <?= h(ACHIEVEMENT_STATUSES[(string)($r['ach_status'] ?? 'not_started')] ?? '—') ?>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3 font-medium text-slate-900" data-score>
                <?= h(number_format((float)($r['progress_score'] ?? 0.0), 2)) ?>
              </td>
              <td class="px-4 py-3">
                <?php if ($canEditRow): ?>
                  <textarea rows="2" class="w-56 rounded-lg border border-slate-300 px-2 py-1 focus:ring-2 focus:ring-indigo-500 focus:outline-none" data-field="employee_notes"><?= h((string)($r['employee_notes'] ?? '')) ?></textarea>
                <?php else: ?>
                  <span class="text-slate-700"><?= h((string)($r['employee_notes'] ?? '—')) ?></span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3">
                <?php if ($canEditRow): ?>
                  <button class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" onclick="saveRow(this)">Save</button>
                <?php elseif ($isShared && !$isPrimary): ?>
                  <span class="text-xs text-slate-400">Synced from primary owner</span>
                <?php else: ?>
                  <span class="text-slate-400">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div id="toast" class="fixed bottom-5 right-5 hidden"></div>

<script>
  const quarter = <?= json_encode($selectedQuarter) ?>;
  const csrf = <?= json_encode(csrf_token()) ?>;

  function toast(message, type='success'){
    const el = document.getElementById('toast');
    el.className = 'fixed bottom-5 right-5 px-4 py-3 rounded-lg shadow-sm text-sm ' + (type==='error' ? 'bg-red-600 text-white' : 'bg-emerald-600 text-white');
    el.textContent = message;
    el.classList.remove('hidden');
    setTimeout(()=>el.classList.add('hidden'), 3000);
  }

  function computeScore(goal, actual){
    const uom = goal.uom_type;
    const targetValue = goal.target_value !== null ? Number(goal.target_value) : null;
    const targetDate = goal.target_date ? new Date(goal.target_date) : null;
    const status = actual.status || 'not_started';

    let score = 0;
    if(uom === 'min'){
      const a = Number(actual.actual_value);
      if(!targetValue || !isFinite(a) || targetValue<=0) return 0;
      score = (a/targetValue)*100;
    } else if(uom === 'max'){
      const a = Number(actual.actual_value);
      if(!targetValue || !isFinite(a) || a<=0) return 0;
      score = (targetValue/a)*100;
    } else if(uom === 'timeline'){
      if(status !== 'completed') return 0;
      const ad = actual.actual_date ? new Date(actual.actual_date) : null;
      if(!ad || !targetDate) return 0;
      if(ad <= targetDate) return 100;
      // Simple penalty: days late against 30-day baseline
      const ms = (ad - targetDate);
      const daysLate = Math.max(0, Math.floor(ms / (1000*60*60*24)));
      const baseline = 30;
      score = Math.max(0, 100 - (daysLate/baseline)*100);
    } else if(uom === 'zero'){
      const a = Number(actual.actual_value);
      if(!isFinite(a)) return 0;
      score = (a === 0) ? 100 : 0;
    }
    score = Math.max(0, Math.min(100, score));
    return Math.round(score*100)/100;
  }

  function recalcRow(el){
    const tr = el.closest('tr');
    const goal = JSON.parse(tr.getAttribute('data-goal'));
    const actual = {
      actual_value: tr.querySelector('[data-field="actual_value"]')?.value ?? goal.actual_value,
      actual_date: tr.querySelector('[data-field="actual_date"]')?.value ?? goal.actual_date,
      status: tr.querySelector('[data-field="status"]')?.value ?? (goal.ach_status || 'not_started'),
    };
    const score = computeScore(goal, actual);
    tr.querySelector('[data-score]').textContent = score.toFixed(2);
  }

  async function saveRow(btn){
    const tr = btn.closest('tr');
    const goal = JSON.parse(tr.getAttribute('data-goal'));
    const fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('goal_id', String(goal.id));
    fd.append('quarter', quarter);
    fd.append('status', tr.querySelector('[data-field="status"]')?.value || 'not_started');
    fd.append('employee_notes', tr.querySelector('[data-field="employee_notes"]')?.value || '');

    if(goal.uom_type === 'timeline'){
      fd.append('actual_date', tr.querySelector('[data-field="actual_date"]')?.value || '');
    } else {
      fd.append('actual_value', tr.querySelector('[data-field="actual_value"]')?.value || '');
    }

    const res = await fetch('<?= h(url('ajax.php')) ?>?action=save_achievement', { method: 'POST', body: fd });
    const data = await res.json().catch(() => null);
    if(!data || !data.ok){
      toast((data && data.error) ? data.error : 'Save failed.', 'error');
      return;
    }

    tr.querySelector('[data-score]').textContent = Number(data.progress_score).toFixed(2);
    document.getElementById('overallScoreText').textContent = Number(data.overall_score).toFixed(2) + '%';
    document.getElementById('overallBar').style.width = Math.max(0, Math.min(100, Number(data.overall_score))) + '%';
    toast(data.message || 'Saved');
  }
</script>

<?php
page_end();
