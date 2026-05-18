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

$goalsStmt = $pdo->prepare(
    'SELECT g.*, t.name AS thrust_name
     FROM goals g
     JOIN thrust_areas t ON t.id = g.thrust_area_id
     WHERE g.goal_sheet_id = ?
     ORDER BY g.sort_order ASC, g.id ASC'
);
$goalsStmt->execute([(int)$sheet['id']]);
$goals = $goalsStmt->fetchAll();

$thrustStmt = $pdo->query('SELECT id, name FROM thrust_areas WHERE is_active = 1 ORDER BY name');
$thrustAreas = $thrustStmt->fetchAll();

$editable = in_array((string)$sheet['status'], ['draft', 'returned'], true);
$locked = ((string)$sheet['status'] === 'locked');

$goalCount = count($goals);
$totalWeightage = (float)$sheet['total_weightage'];
$cycleName = (string)($cycle['cycle_name'] ?? '');

page_start('My Goal Sheet — ' . $cycleName, 'emp_goals');

function sheet_status_badge(string $status): array
{
    return match ($status) {
        'draft' => ['Draft', 'bg-gray-100 text-gray-600'],
        'submitted' => ['Submitted', 'bg-blue-100 text-blue-600'],
        'returned' => ['Returned', 'bg-red-100 text-red-600'],
        'approved', 'locked' => ['Goals Locked', 'bg-green-100 text-green-700'],
        default => [ucfirst($status), 'bg-gray-100 text-gray-600'],
    };
}

[$statusLabel, $statusClass] = sheet_status_badge((string)$sheet['status']);

?>

<div class="mb-4">
  <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
    <div class="flex items-center gap-2">
      <span class="text-sm text-slate-500">Status</span>
      <span class="px-2 py-0.5 rounded-full text-xs <?= h($statusClass) ?>"><?= h($statusLabel) ?></span>
    </div>
    <div class="text-sm text-slate-600">
      <span class="font-medium" id="goalCountText"><?= h((string)$goalCount) ?></span> of <?= h((string)MAX_GOALS_PER_SHEET) ?> goals added
      <span class="mx-2 text-slate-300">|</span>
      Total Weightage: <span class="font-medium" id="totalWeightageText"><?= h(number_format($totalWeightage, 2)) ?></span>%
      <span class="text-slate-500">(needs <?= h((string)TOTAL_WEIGHTAGE_REQUIRED) ?>%)</span>
    </div>
  </div>

  <?php if ((string)$sheet['status'] === 'returned' && !empty($sheet['return_reason'])): ?>
    <div class="mt-4 bg-red-50 border-l-4 border-red-500 text-red-800 p-4 rounded">
      <div class="font-semibold">Returned for Rework</div>
      <div class="text-sm mt-1"><?= h((string)$sheet['return_reason']) ?></div>
    </div>
  <?php endif; ?>

  <?php if ($locked): ?>
    <div class="mt-4 bg-green-50 border-l-4 border-green-500 text-green-800 p-4 rounded">
      <div class="font-semibold">Goals Locked</div>
      <div class="text-sm mt-1">Your goal sheet has been approved. All fields are now read-only.</div>
    </div>
  <?php endif; ?>
</div>

<div class="flex items-center gap-3 mb-4">
  <?php if ($editable): ?>
    <button type="button" class="inline-flex items-center px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" onclick="openGoalModal('add')">
      Add Goal
    </button>
  <?php endif; ?>

  <?php
    $canSubmit = $editable && $goalCount >= 1 && $goalCount <= MAX_GOALS_PER_SHEET && abs($totalWeightage - TOTAL_WEIGHTAGE_REQUIRED) < 0.01;
  ?>
  <button type="button" class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-medium <?= $canSubmit ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'bg-slate-200 text-slate-500 cursor-not-allowed' ?>" <?= $canSubmit ? '' : 'disabled' ?> onclick="submitSheet()">
    Submit Goal Sheet
  </button>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden hidden md:block">
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">#</th>
          <th class="text-left px-4 py-3">Thrust Area</th>
          <th class="text-left px-4 py-3">Goal Title</th>
          <th class="text-left px-4 py-3">UoM</th>
          <th class="text-left px-4 py-3">Target</th>
          <th class="text-left px-4 py-3">Weightage %</th>
          <th class="text-left px-4 py-3">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$goals): ?>
          <tr>
            <td colspan="7" class="px-4 py-10 text-center">
              <div class="text-slate-900 font-semibold">No goals yet</div>
              <div class="text-slate-500 text-sm mt-1">Start by adding your first goal.</div>
              <?php if ($editable): ?>
                <div class="mt-4">
                  <button class="inline-flex items-center px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" onclick="openGoalModal('add')">Add Goal</button>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($goals as $idx => $g): ?>
            <?php
              $isShared = ((int)$g['is_shared'] === 1);
              $uomType = (string)$g['uom_type'];
              $targetDisplay = format_uom_display($uomType, $g['target_value'], $g['target_date']);
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 text-slate-500"><?= h((string)($idx + 1)) ?></td>
              <td class="px-4 py-3">
                <div class="font-medium text-slate-900"><?= h((string)$g['thrust_name']) ?></div>
              </td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <div class="font-medium text-slate-900"><?= h((string)$g['title']) ?></div>
                  <?php if ($isShared): ?>
                    <span class="px-2 py-0.5 rounded-full text-xs bg-indigo-100 text-indigo-700">Shared</span>
                  <?php endif; ?>
                </div>
                <?php if (!empty($g['description'])): ?>
                  <div class="text-xs text-slate-500 mt-1 line-clamp-2"><?= h((string)$g['description']) ?></div>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3 text-slate-700"><?= h(UOM_TYPES[$uomType] ?? $uomType) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h($targetDisplay) ?></td>
              <td class="px-4 py-3 text-slate-900 font-medium"><?= h(number_format((float)$g['weightage'], 2)) ?></td>
              <td class="px-4 py-3">
                <?php if ($editable): ?>
                  <div class="flex items-center gap-2">
                    <button class="text-sm font-medium text-indigo-600 hover:text-indigo-700" onclick='openGoalModal("edit", <?= json_encode($g, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>Edit</button>
                    <button class="text-sm font-medium text-red-600 hover:text-red-700" onclick="deleteGoal(<?= h((string)$g['id']) ?>)">Delete</button>
                  </div>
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

<!-- Beautiful touch-friendly responsive mobile cards (Only visible on small screens under 768px) -->
<div class="block md:hidden space-y-4">
  <?php if (!$goals): ?>
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-8 text-center">
      <div class="text-slate-900 font-semibold">No goals yet</div>
      <div class="text-slate-500 text-sm mt-1">Start by adding your first goal.</div>
      <?php if ($editable): ?>
        <div class="mt-4">
          <button class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-lg bg-indigo-600 text-white text-sm font-bold hover:bg-indigo-700 shadow-sm" onclick="openGoalModal('add')">Add First Goal</button>
        </div>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <?php foreach ($goals as $idx => $g): ?>
      <?php
        $isShared = ((int)$g['is_shared'] === 1);
        $uomType = (string)$g['uom_type'];
        $targetDisplay = format_uom_display($uomType, $g['target_value'], $g['target_date']);
      ?>
      <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 hover:border-amber-500/30 transition-all duration-150">
        <div class="flex items-center justify-between mb-2">
          <div class="flex items-center gap-2">
            <span class="text-xs font-mono bg-slate-900 text-slate-400 px-2 py-0.5 rounded border border-slate-800">#<?= ($idx + 1) ?></span>
            <span class="text-xs font-semibold text-amber-500 bg-amber-500/10 px-2.5 py-0.5 rounded-full border border-amber-500/20"><?= h((string)$g['thrust_name']) ?></span>
          </div>
          <?php if ($isShared): ?>
            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-500/10 text-indigo-400 border border-indigo-500/20">Shared</span>
          <?php endif; ?>
        </div>

        <div class="mb-3">
          <h4 class="font-bold text-slate-900 text-sm"><?= h((string)$g['title']) ?></h4>
          <?php if (!empty($g['description'])): ?>
            <p class="text-xs text-slate-500 mt-1"><?= h((string)$g['description']) ?></p>
          <?php endif; ?>
        </div>

        <div class="grid grid-cols-3 gap-2 bg-slate-900/40 p-2.5 rounded-lg border border-slate-800 text-xs mb-3">
          <div>
            <span class="text-slate-500 block mb-0.5 font-medium">UoM</span>
            <span class="font-bold text-slate-300"><?= h(UOM_TYPES[$uomType] ?? $uomType) ?></span>
          </div>
          <div>
            <span class="text-slate-500 block mb-0.5 font-medium">Target</span>
            <span class="font-bold text-slate-300"><?= h($targetDisplay) ?></span>
          </div>
          <div>
            <span class="text-slate-500 block mb-0.5 font-medium">Weightage</span>
            <span class="font-black text-amber-500 font-mono"><?= h(number_format((float)$g['weightage'], 2)) ?>%</span>
          </div>
        </div>

        <?php if ($editable): ?>
          <div class="flex items-center gap-2 pt-2 border-t border-slate-100">
            <button class="flex-1 text-center py-2 rounded-lg bg-indigo-500/10 text-indigo-400 hover:bg-indigo-500/20 text-xs font-bold border border-indigo-500/20 transition-all" onclick='openGoalModal("edit", <?= json_encode($g, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>Edit</button>
            <button class="flex-1 text-center py-2 rounded-lg bg-red-500/10 text-red-400 hover:bg-red-500/20 text-xs font-bold border border-red-500/20 transition-all" onclick="deleteGoal(<?= h((string)$g['id']) ?>)">Delete</button>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- Goal Modal -->
<div id="goalModal" class="fixed inset-0 bg-black/50 z-50 hidden">
  <div class="bg-white rounded-2xl shadow-xl max-w-lg mx-auto mt-20 p-6 relative">
    <button type="button" class="absolute top-4 right-4 text-slate-400 hover:text-slate-700" aria-label="Close" onclick="closeGoalModal()">✕</button>
    <div class="text-lg font-semibold text-slate-900" id="goalModalTitle">Add Goal</div>

    <form id="goalForm" class="mt-4 space-y-4">
      <?= csrf_input() ?>
      <input type="hidden" name="goal_id" id="goal_id">

      <div>
        <label for="thrust_area_id" class="block text-sm font-medium text-slate-700">Thrust Area</label>
        <select id="thrust_area_id" name="thrust_area_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
          <option value="">Select</option>
          <?php foreach ($thrustAreas as $t): ?>
            <option value="<?= h((string)$t['id']) ?>"><?= h((string)$t['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="title" class="block text-sm font-medium text-slate-700">Goal Title</label>
        <input id="title" name="title" type="text" maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
      </div>

      <div>
        <label for="description" class="block text-sm font-medium text-slate-700">Goal Description</label>
        <textarea id="description" name="description" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" placeholder="Optional"></textarea>
      </div>

      <div>
        <div class="block text-sm font-medium text-slate-700">UoM Type</div>
        <div class="mt-2 grid grid-cols-2 gap-2">
          <?php foreach (UOM_TYPES as $key => $label): ?>
            <label class="flex items-center gap-2 p-2 border border-slate-200 rounded-lg cursor-pointer hover:bg-slate-50">
              <input type="radio" name="uom_type" value="<?= h($key) ?>" onchange="onUomChange()" required>
              <span class="text-sm text-slate-700"><?= h($label) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div id="targetValueWrap" class="hidden">
        <label for="target_value" class="block text-sm font-medium text-slate-700">Target Value</label>
        <input id="target_value" name="target_value" type="number" step="0.0001" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
      </div>

      <div id="targetDateWrap" class="hidden">
        <label for="target_date" class="block text-sm font-medium text-slate-700">Target Date</label>
        <input id="target_date" name="target_date" type="date" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
      </div>

      <div>
        <label for="weightage" class="block text-sm font-medium text-slate-700">Weightage %</label>
        <input id="weightage" name="weightage" type="number" step="0.01" min="<?= h((string)MIN_GOAL_WEIGHTAGE) ?>" max="<?= h((string)MAX_GOAL_WEIGHTAGE) ?>" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required oninput="updateProjectedTotal()">
        <div class="text-xs text-slate-400 mt-1" id="projectedTotalText"></div>
      </div>

      <div class="flex justify-end gap-2 pt-2">
        <button type="button" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50" onclick="closeGoalModal()">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-medium hover:bg-indigo-700" id="goalSubmitBtn">Save</button>
      </div>
    </form>

    <div id="goalFormError" class="mt-3 text-sm text-red-600 hidden"></div>
  </div>
</div>

<script>
  const sheet = {
    totalWeightage: <?= json_encode(round($totalWeightage, 2)) ?>,
  };
  let modalMode = 'add';
  let editingGoal = null;

  function openGoalModal(mode, goal){
    modalMode = mode;
    editingGoal = goal || null;
    document.getElementById('goalFormError').classList.add('hidden');
    document.getElementById('goalModal').classList.remove('hidden');
    document.getElementById('goalModalTitle').textContent = mode === 'add' ? 'Add Goal' : 'Edit Goal';
    document.getElementById('goalSubmitBtn').textContent = mode === 'add' ? 'Add Goal' : 'Save Changes';

    // Reset
    document.getElementById('goalForm').reset();
    document.getElementById('goal_id').value = '';

    if(mode === 'edit' && goal){
      document.getElementById('goal_id').value = goal.id;
      document.getElementById('thrust_area_id').value = goal.thrust_area_id;
      document.getElementById('title').value = goal.title || '';
      document.getElementById('description').value = goal.description || '';
      const uom = goal.uom_type;
      const radio = document.querySelector(`input[name="uom_type"][value="${uom}"]`);
      if(radio) radio.checked = true;
      document.getElementById('target_value').value = goal.target_value ?? '';
      document.getElementById('target_date').value = goal.target_date ?? '';
      document.getElementById('weightage').value = goal.weightage;
    }

    onUomChange();
    applySharedLocks();
    updateProjectedTotal();
  }

  function closeGoalModal(){
    document.getElementById('goalModal').classList.add('hidden');
  }

  function onUomChange(){
    const uom = document.querySelector('input[name="uom_type"]:checked')?.value;
    const tv = document.getElementById('targetValueWrap');
    const td = document.getElementById('targetDateWrap');
    tv.classList.add('hidden');
    td.classList.add('hidden');

    if(uom === 'min' || uom === 'max') tv.classList.remove('hidden');
    if(uom === 'timeline') td.classList.remove('hidden');
  }

  function applySharedLocks(){
    const isShared = (editingGoal && Number(editingGoal.is_shared) === 1);
    const lockFields = ['thrust_area_id','title','description','target_value','target_date'];
    lockFields.forEach(id => {
      const el = document.getElementById(id);
      if(!el) return;
      el.disabled = isShared;
    });
    document.querySelectorAll('input[name="uom_type"]').forEach(r => { r.disabled = isShared; });
  }

  function updateProjectedTotal(){
    const w = Number(document.getElementById('weightage').value || 0);
    const old = editingGoal ? Number(editingGoal.weightage || 0) : 0;
    const projected = (sheet.totalWeightage - old + w);
    const el = document.getElementById('projectedTotalText');
    if(!el) return;
    if(!w){ el.textContent = ''; return; }
    el.textContent = `Projected total after save: ${projected.toFixed(2)}%`;
    el.className = 'text-xs mt-1 ' + (projected > 100.0001 ? 'text-red-600' : 'text-slate-400');
  }

  document.getElementById('goalForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const fd = new FormData(form);
    const endpoint = modalMode === 'add' ? 'ajax.php?action=add_goal' : 'ajax.php?action=edit_goal';

    const res = await fetch('<?= h(url('ajax.php')) ?>?action=' + (modalMode === 'add' ? 'add_goal' : 'edit_goal'), { method: 'POST', body: fd });
    const data = await res.json().catch(() => null);

    if(!data || !data.ok){
      const err = (data && data.error) ? data.error : 'An error occurred.';
      const box = document.getElementById('goalFormError');
      box.textContent = err;
      box.classList.remove('hidden');
      return;
    }

    // Simple, reliable: refresh to reflect new data.
    window.location.reload();
  });

  async function deleteGoal(goalId){
    if(!confirm('Delete this goal?')) return;
    const fd = new FormData();
    fd.append('csrf_token', '<?= h(csrf_token()) ?>');
    fd.append('goal_id', String(goalId));
    const res = await fetch('<?= h(url('ajax.php')) ?>?action=delete_goal', { method: 'POST', body: fd });
    const data = await res.json().catch(() => null);
    if(!data || !data.ok){
      alert((data && data.error) ? data.error : 'Delete failed.');
      return;
    }
    window.location.reload();
  }

  async function submitSheet(){
    if(!confirm('Submit your goal sheet for manager approval? You won\'t be able to edit until it is returned.')) return;
    const fd = new FormData();
    fd.append('csrf_token', '<?= h(csrf_token()) ?>');
    const res = await fetch('<?= h(url('ajax.php')) ?>?action=submit_sheet', { method: 'POST', body: fd });
    const data = await res.json().catch(() => null);
    if(!data || !data.ok){
      alert((data && data.error) ? data.error : 'Submit failed.');
      return;
    }
    window.location.reload();
  }
</script>

<?php
page_end();
