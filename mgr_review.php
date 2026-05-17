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
$sheetId = isset($_GET['sheet_id']) ? (int)$_GET['sheet_id'] : 0;

function badge_class(string $status): string
{
    return match ($status) {
        'draft' => 'bg-gray-100 text-gray-600',
        'submitted' => 'bg-blue-100 text-blue-600',
        'returned' => 'bg-red-100 text-red-600',
        'approved', 'locked' => 'bg-green-100 text-green-700',
        default => 'bg-gray-100 text-gray-600',
    };
}

if ($sheetId > 0) {
    $sheetStmt = $pdo->prepare(
        "SELECT gs.*, emp.full_name, emp.employee_code, d.name AS department_name, emp.manager_id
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
        redirect('mgr_review.php');
    }

    $goalsStmt = $pdo->prepare(
        'SELECT g.*, t.name AS thrust_name
         FROM goals g
         JOIN thrust_areas t ON t.id = g.thrust_area_id
         WHERE g.goal_sheet_id = ?
         ORDER BY g.sort_order ASC, g.id ASC'
    );
    $goalsStmt->execute([$sheetId]);
    $goals = $goalsStmt->fetchAll();

    page_start('Review Goal Sheet', 'mgr_review');

    $status = (string)$sheet['status'];
    $editable = ($status === 'submitted');

    ?>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
      <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
          <div class="text-sm text-slate-500">Employee</div>
          <div class="text-xl font-bold text-slate-900"><?= h((string)$sheet['full_name']) ?> <span class="text-sm text-slate-500 font-medium">(<?= h((string)$sheet['employee_code']) ?>)</span></div>
          <div class="text-sm text-slate-600 mt-1">Department: <?= h((string)($sheet['department_name'] ?? '—')) ?> · Submitted: <?= h((string)($sheet['submitted_at'] ?? '—')) ?></div>
        </div>
        <div class="flex items-center gap-2">
          <span class="px-2 py-0.5 rounded-full text-xs <?= h(badge_class($status)) ?>"><?= h(ucfirst($status)) ?></span>
          <?php if ($editable): ?>
            <button class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700" onclick="approveSheet(<?= h((string)$sheetId) ?>)">Approve</button>
            <button class="px-4 py-2 rounded-lg border border-red-200 text-red-700 text-sm font-medium hover:bg-red-50" onclick="openReturnModal()">Return for Rework</button>
          <?php else: ?>
            <a class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm font-medium hover:bg-slate-50" href="<?= h(url('mgr_review.php')) ?>">Back</a>
          <?php endif; ?>
        </div>
      </div>

      <div class="mt-4 text-sm text-slate-600">
        Goals: <span class="font-medium"><?= h((string)count($goals)) ?></span>
        <span class="mx-2 text-slate-300">|</span>
        Total Weightage: <span class="font-medium" id="totalWeightageText"><?= h(number_format((float)$sheet['total_weightage'], 2)) ?></span>%
      </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-50 text-xs uppercase text-gray-500">
            <tr>
              <th class="text-left px-4 py-3">Thrust</th>
              <th class="text-left px-4 py-3">Goal</th>
              <th class="text-left px-4 py-3">UoM</th>
              <th class="text-left px-4 py-3">Target</th>
              <th class="text-left px-4 py-3">Weightage</th>
              <th class="text-left px-4 py-3">Save</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$goals): ?>
              <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No goals in this sheet.</td></tr>
            <?php else: ?>
              <?php foreach ($goals as $g): ?>
                <?php
                  $uom = (string)$g['uom_type'];
                  $isShared = ((int)$g['is_shared'] === 1);
                  $targetDisplay = format_uom_display($uom, $g['target_value'], $g['target_date']);
                ?>
                <tr class="even:bg-gray-50 hover:bg-gray-50" data-goal='<?= h(json_encode($g, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>'>
                  <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$g['thrust_name']) ?></td>
                  <td class="px-4 py-3">
                    <div class="flex items-center gap-2">
                      <div class="font-medium text-slate-900"><?= h((string)$g['title']) ?></div>
                      <?php if ($isShared): ?>
                        <span class="px-2 py-0.5 rounded-full text-xs bg-indigo-100 text-indigo-700">Shared</span>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td class="px-4 py-3 text-slate-700"><?= h(UOM_TYPES[$uom] ?? $uom) ?></td>
                  <td class="px-4 py-3">
                    <?php if ($editable && !$isShared): ?>
                      <?php if ($uom === 'timeline'): ?>
                        <input type="date" class="w-44 rounded-lg border border-slate-300 px-2 py-1 focus:ring-2 focus:ring-indigo-500 focus:outline-none" data-field="target_date" value="<?= h((string)($g['target_date'] ?? '')) ?>">
                      <?php elseif ($uom === 'min' || $uom === 'max'): ?>
                        <input type="number" step="0.0001" class="w-36 rounded-lg border border-slate-300 px-2 py-1 focus:ring-2 focus:ring-indigo-500 focus:outline-none" data-field="target_value" value="<?= h((string)($g['target_value'] ?? '')) ?>">
                      <?php else: ?>
                        <span class="text-slate-500">0 (implicit)</span>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="text-slate-700"><?= h($targetDisplay) ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3">
                    <?php if ($editable): ?>
                      <input type="number" step="0.01" min="10" max="100" class="w-28 rounded-lg border border-slate-300 px-2 py-1 focus:ring-2 focus:ring-indigo-500 focus:outline-none" data-field="weightage" value="<?= h(number_format((float)$g['weightage'], 2, '.', '')) ?>">
                    <?php else: ?>
                      <span class="font-medium text-slate-900"><?= h(number_format((float)$g['weightage'], 2)) ?>%</span>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3">
                    <?php if ($editable): ?>
                      <button class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" onclick="saveGoal(this)">Save</button>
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

    <!-- Return Modal -->
    <div id="returnModal" class="fixed inset-0 bg-black/50 z-50 hidden">
      <div class="bg-white rounded-2xl shadow-xl max-w-lg mx-auto mt-20 p-6 relative">
        <button type="button" class="absolute top-4 right-4 text-slate-400 hover:text-slate-700" aria-label="Close" onclick="closeReturnModal()">✕</button>
        <div class="text-lg font-semibold text-slate-900">Return for Rework</div>
        <div class="text-sm text-slate-500 mt-1">Please provide a reason for returning this goal sheet.</div>

        <div class="mt-4">
          <label class="block text-sm font-medium text-slate-700" for="return_reason">Reason</label>
          <textarea id="return_reason" rows="4" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none"></textarea>
        </div>

        <div class="mt-4 flex justify-end gap-2">
          <button class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50" onclick="closeReturnModal()">Cancel</button>
          <button class="px-4 py-2 rounded-lg bg-red-600 text-white font-medium hover:bg-red-700" onclick="returnSheet(<?= h((string)$sheetId) ?>)">Return</button>
        </div>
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

      function openReturnModal(){ document.getElementById('returnModal').classList.remove('hidden'); }
      function closeReturnModal(){ document.getElementById('returnModal').classList.add('hidden'); }

      async function saveGoal(btn){
        const tr = btn.closest('tr');
        const goal = JSON.parse(tr.getAttribute('data-goal'));
        const fd = new FormData();
        fd.append('csrf_token', csrf);
        fd.append('goal_id', String(goal.id));

        const w = tr.querySelector('[data-field="weightage"]')?.value;
        fd.append('weightage', w || '');

        if(Number(goal.is_shared) !== 1){
          const tv = tr.querySelector('[data-field="target_value"]')?.value;
          const td = tr.querySelector('[data-field="target_date"]')?.value;
          if(tv !== undefined) fd.append('target_value', tv);
          if(td !== undefined) fd.append('target_date', td);
        }

        const res = await fetch('<?= h(url('ajax.php')) ?>?action=manager_edit_goal', { method: 'POST', body: fd });
        const data = await res.json().catch(() => null);
        if(!data || !data.ok){
          toast((data && data.error) ? data.error : 'Save failed.', 'error');
          return;
        }
        if(data.total_weightage !== undefined){
          document.getElementById('totalWeightageText').textContent = Number(data.total_weightage).toFixed(2);
        }
        toast(data.message || 'Saved');
      }

      async function returnSheet(sheetId){
        const reason = document.getElementById('return_reason').value.trim();
        if(!reason){ toast('Return reason is required.', 'error'); return; }
        const fd = new FormData();
        fd.append('csrf_token', csrf);
        fd.append('sheet_id', String(sheetId));
        fd.append('reason', reason);
        const res = await fetch('<?= h(url('ajax.php')) ?>?action=return_sheet', { method: 'POST', body: fd });
        const data = await res.json().catch(() => null);
        if(!data || !data.ok){ toast((data && data.error) ? data.error : 'Return failed.', 'error'); return; }
        window.location.href = '<?= h(url('mgr_review.php')) ?>';
      }

      async function approveSheet(sheetId){
        if(!confirm('Approve and lock this goal sheet?')) return;
        const fd = new FormData();
        fd.append('csrf_token', csrf);
        fd.append('sheet_id', String(sheetId));
        const res = await fetch('<?= h(url('ajax.php')) ?>?action=approve_sheet', { method: 'POST', body: fd });
        const data = await res.json().catch(() => null);
        if(!data || !data.ok){ toast((data && data.error) ? data.error : 'Approve failed.', 'error'); return; }
        window.location.href = '<?= h(url('mgr_review.php')) ?>';
      }
    </script>

    <?php
    page_end();
    exit;
}

// Queue view
$tab = (string)($_GET['tab'] ?? 'all');
$allowedTabs = ['all', 'pending', 'approved', 'returned'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'all';
}

$where = "";
if ($tab === 'pending') {
    $where = " AND gs.status = 'submitted'";
} elseif ($tab === 'approved') {
    $where = " AND gs.status = 'locked'";
} elseif ($tab === 'returned') {
    $where = " AND gs.status = 'returned'";
}

$queueStmt = $pdo->prepare(
    "SELECT gs.*, emp.full_name, emp.employee_code, d.name AS department_name,
            (SELECT COUNT(*) FROM goals g WHERE g.goal_sheet_id = gs.id) AS goals_count
     FROM goal_sheets gs
     JOIN users emp ON emp.id = gs.employee_id
     LEFT JOIN departments d ON d.id = emp.department_id
     WHERE emp.manager_id = ? AND gs.cycle_id = ? $where
     ORDER BY COALESCE(gs.submitted_at, gs.updated_at) DESC"
);
$queueStmt->execute([(int)$u['id'], $cycleId]);
$queue = $queueStmt->fetchAll();

page_start('Team Goals (Approval Queue)', 'mgr_review');

?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 mb-6">
  <div class="flex items-center gap-2">
    <?php
      $tabs = [
        'all' => 'All',
        'pending' => 'Pending Approval',
        'approved' => 'Approved',
        'returned' => 'Returned',
      ];
    ?>
    <?php foreach ($tabs as $k => $label): ?>
      <?php
        $isSelected = ($tab === $k);
        $cls = 'px-3 py-1.5 rounded-lg text-sm font-medium border ';
        $cls .= $isSelected ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50';
      ?>
      <a class="<?= h($cls) ?>" href="<?= h(url('mgr_review.php?tab=' . urlencode($k))) ?>"><?= h($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Employee</th>
          <th class="text-left px-4 py-3">Department</th>
          <th class="text-left px-4 py-3">Goals</th>
          <th class="text-left px-4 py-3">Weightage</th>
          <th class="text-left px-4 py-3">Submitted</th>
          <th class="text-left px-4 py-3">Status</th>
          <th class="text-left px-4 py-3">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$queue): ?>
          <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No goal sheets found.</td></tr>
        <?php else: ?>
          <?php foreach ($queue as $r): ?>
            <?php $status = (string)$r['status']; ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3">
                <div class="font-medium text-slate-900"><?= h((string)$r['full_name']) ?></div>
                <div class="text-xs text-slate-400"><?= h((string)$r['employee_code']) ?></div>
              </td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['department_name'] ?? '—')) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$r['goals_count']) ?></td>
              <td class="px-4 py-3 font-medium text-slate-900"><?= h(number_format((float)$r['total_weightage'], 2)) ?>%</td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['submitted_at'] ?? '—')) ?></td>
              <td class="px-4 py-3">
                <span class="px-2 py-0.5 rounded-full text-xs <?= h(badge_class($status)) ?>"><?= h(ucfirst($status)) ?></span>
              </td>
              <td class="px-4 py-3">
                <a class="text-sm font-medium text-indigo-600 hover:text-indigo-700" href="<?= h(url('mgr_review.php?sheet_id=' . urlencode((string)$r['id']))) ?>">
                  <?= $status === 'submitted' ? 'Review' : 'View' ?>
                </a>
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
