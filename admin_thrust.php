<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role('admin');
require_once __DIR__ . '/header.php';

$pdo = get_db();

function parse_int_or_null(mixed $raw): ?int
{
    if ($raw === null) return null;
    $s = trim((string)$raw);
    if ($s === '') return null;
    if (!preg_match('/^\d+$/', $s)) return null;
    return (int)$s;
}

if (is_post()) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid CSRF token.');
        redirect('admin_thrust.php');
    }

    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'add_thrust') {
            $name = trim((string)($_POST['name'] ?? ''));
            $desc = trim((string)($_POST['description'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            if ($name === '' || mb_strlen($name) > 150) {
                throw new RuntimeException('Name is required (max 150 chars).');
            }
            $ins = $pdo->prepare('INSERT INTO thrust_areas (name, description, is_active) VALUES (?,?,?)');
            $ins->execute([$name, ($desc === '' ? null : $desc), $isActive]);
            set_flash('success', 'Thrust area added.');
            redirect('admin_thrust.php');
        }

        if ($action === 'edit_thrust') {
            $id = parse_int_or_null($_POST['id'] ?? null);
            $name = trim((string)($_POST['name'] ?? ''));
            $desc = trim((string)($_POST['description'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            if (!$id) throw new RuntimeException('Invalid thrust area.');
            if ($name === '' || mb_strlen($name) > 150) {
                throw new RuntimeException('Name is required (max 150 chars).');
            }
            $upd = $pdo->prepare('UPDATE thrust_areas SET name=?, description=?, is_active=? WHERE id=?');
            $upd->execute([$name, ($desc === '' ? null : $desc), $isActive, $id]);
            set_flash('success', 'Thrust area updated.');
            redirect('admin_thrust.php');
        }

        if ($action === 'toggle_thrust') {
            $id = parse_int_or_null($_POST['id'] ?? null);
            $newState = parse_int_or_null($_POST['new_state'] ?? null);
            if (!$id || ($newState !== 0 && $newState !== 1)) throw new RuntimeException('Invalid request.');
            $upd = $pdo->prepare('UPDATE thrust_areas SET is_active=? WHERE id=?');
            $upd->execute([$newState, $id]);
            set_flash('success', 'Thrust area status updated.');
            redirect('admin_thrust.php');
        }

        throw new RuntimeException('Unknown action.');
    } catch (Throwable $e) {
        set_flash('error', $e instanceof PDOException ? 'Database error.' : $e->getMessage());
        redirect('admin_thrust.php');
    }
}

$rows = $pdo->query('SELECT * FROM thrust_areas ORDER BY created_at DESC')->fetchAll();

page_start('Thrust Areas', 'admin_thrust');

?>

<div class="flex items-center justify-between mb-4">
  <div class="text-sm text-slate-500">Define and activate thrust areas for goal categorization.</div>
  <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" onclick="openThrustModal('add')">Add Thrust Area</button>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Name</th>
          <th class="text-left px-4 py-3">Description</th>
          <th class="text-left px-4 py-3">Status</th>
          <th class="text-left px-4 py-3">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="4" class="px-4 py-10 text-center text-slate-500">No thrust areas found.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <?php
              $active = ((int)$r['is_active'] === 1);
              $payload = [
                'id' => (int)$r['id'],
                'name' => (string)$r['name'],
                'description' => (string)($r['description'] ?? ''),
                'is_active' => (int)$r['is_active'],
              ];
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$r['name']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)($r['description'] ?? '—')) ?></td>
              <td class="px-4 py-3">
                <?php if ($active): ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Active</span>
                <?php else: ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700">Inactive</span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3 flex items-center gap-2">
                <button class="text-sm font-medium text-indigo-600 hover:text-indigo-700" data-thrust='<?= h(json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>' onclick="openThrustModal('edit', this)">Edit</button>
                <form method="post">
                  <?= csrf_input() ?>
                  <input type="hidden" name="action" value="toggle_thrust">
                  <input type="hidden" name="id" value="<?= h((string)$r['id']) ?>">
                  <input type="hidden" name="new_state" value="<?= h((string)($active ? 0 : 1)) ?>">
                  <button type="submit" class="text-sm font-medium <?= $active ? 'text-red-600 hover:text-red-700' : 'text-emerald-700 hover:text-emerald-800' ?>">
                    <?= $active ? 'Deactivate' : 'Activate' ?>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div id="thrustModal" class="fixed inset-0 bg-black/50 z-50 hidden">
  <div class="bg-white rounded-2xl shadow-xl max-w-xl mx-auto mt-16 p-6 relative">
    <button type="button" class="absolute top-4 right-4 text-slate-400 hover:text-slate-700" onclick="closeThrustModal()" aria-label="Close">✕</button>
    <div class="text-lg font-semibold text-slate-900" id="thrustTitle">Thrust Area</div>

    <form method="post" class="mt-4 space-y-4" id="thrustForm">
      <?= csrf_input() ?>
      <input type="hidden" name="action" id="thrustAction" value="add_thrust">
      <input type="hidden" name="id" id="thrustId" value="">

      <div>
        <label class="block text-sm font-medium text-slate-700" for="thrustName">Name</label>
        <input id="thrustName" name="name" type="text" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
      </div>

      <div>
        <label class="block text-sm font-medium text-slate-700" for="thrustDesc">Description</label>
        <textarea id="thrustDesc" name="description" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none"></textarea>
      </div>

      <div>
        <label class="inline-flex items-center gap-2 text-sm text-slate-700">
          <input type="checkbox" name="is_active" id="thrustActive" class="rounded border-slate-300" checked>
          Active
        </label>
      </div>

      <div class="flex justify-end gap-2">
        <button type="button" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50" onclick="closeThrustModal()">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-medium hover:bg-indigo-700">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
  function openThrustModal(mode, btn){
    const modal = document.getElementById('thrustModal');
    const title = document.getElementById('thrustTitle');
    const action = document.getElementById('thrustAction');
    const id = document.getElementById('thrustId');
    const name = document.getElementById('thrustName');
    const desc = document.getElementById('thrustDesc');
    const active = document.getElementById('thrustActive');

    if(mode==='add'){
      title.textContent = 'Add Thrust Area';
      action.value = 'add_thrust';
      id.value = '';
      name.value = '';
      desc.value = '';
      active.checked = true;
    } else {
      const t = JSON.parse(btn.getAttribute('data-thrust'));
      title.textContent = 'Edit Thrust Area';
      action.value = 'edit_thrust';
      id.value = t.id;
      name.value = t.name;
      desc.value = t.description || '';
      active.checked = (Number(t.is_active) === 1);
    }
    modal.classList.remove('hidden');
  }
  function closeThrustModal(){ document.getElementById('thrustModal').classList.add('hidden'); }
</script>

<?php
page_end();
