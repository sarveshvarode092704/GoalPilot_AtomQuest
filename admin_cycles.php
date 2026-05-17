<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role('admin');
require_once __DIR__ . '/header.php';

$pdo = get_db();
$u = current_user();

function parse_int_or_null(mixed $raw): ?int
{
    if ($raw === null) return null;
    $s = trim((string)$raw);
    if ($s === '') return null;
    if (!preg_match('/^\d+$/', $s)) return null;
    return (int)$s;
}

function parse_date(string $s): string
{
    $s = trim($s);
    $dt = DateTime::createFromFormat('Y-m-d', $s);
    if (!$dt || $dt->format('Y-m-d') !== $s) {
        throw new RuntimeException('Invalid date: ' . $s);
    }
    return $s;
}

function ensure_range(string $open, string $close, string $label): void
{
    if ($open > $close) {
        throw new RuntimeException($label . ' open date must be on/before close date.');
    }
}

if (is_post()) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid CSRF token.');
        redirect('admin_cycles.php');
    }

    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'add_cycle') {
            $cycleName = trim((string)($_POST['cycle_name'] ?? ''));
            $year = parse_int_or_null($_POST['year'] ?? null);
            if ($cycleName === '' || mb_strlen($cycleName) > 100) {
                throw new RuntimeException('Cycle name is required (max 100 chars).');
            }
            if (!$year || $year < 2000 || $year > 2100) {
                throw new RuntimeException('Valid year is required.');
            }

            $goalOpen = parse_date((string)($_POST['goal_setting_open'] ?? ''));
            $goalClose = parse_date((string)($_POST['goal_setting_close'] ?? ''));
            $q1Open = parse_date((string)($_POST['q1_open'] ?? ''));
            $q1Close = parse_date((string)($_POST['q1_close'] ?? ''));
            $q2Open = parse_date((string)($_POST['q2_open'] ?? ''));
            $q2Close = parse_date((string)($_POST['q2_close'] ?? ''));
            $q3Open = parse_date((string)($_POST['q3_open'] ?? ''));
            $q3Close = parse_date((string)($_POST['q3_close'] ?? ''));
            $q4Open = parse_date((string)($_POST['q4_open'] ?? ''));
            $q4Close = parse_date((string)($_POST['q4_close'] ?? ''));

            ensure_range($goalOpen, $goalClose, 'Goal setting');
            ensure_range($q1Open, $q1Close, 'Q1');
            ensure_range($q2Open, $q2Close, 'Q2');
            ensure_range($q3Open, $q3Close, 'Q3');
            ensure_range($q4Open, $q4Close, 'Q4');

            $ins = $pdo->prepare(
                'INSERT INTO goal_cycles (cycle_name, year, goal_setting_open, goal_setting_close, q1_open, q1_close, q2_open, q2_close, q3_open, q3_close, q4_open, q4_close, is_active, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0,?)'
            );
            $ins->execute([
                $cycleName, $year,
                $goalOpen, $goalClose,
                $q1Open, $q1Close,
                $q2Open, $q2Close,
                $q3Open, $q3Close,
                $q4Open, $q4Close,
                (int)$u['id'],
            ]);
            set_flash('success', 'Cycle created.');
            redirect('admin_cycles.php');
        }

        if ($action === 'set_active') {
            $cycleId = parse_int_or_null($_POST['cycle_id'] ?? null);
            if (!$cycleId) {
                throw new RuntimeException('Invalid cycle.');
            }
            $pdo->beginTransaction();
            $pdo->exec('UPDATE goal_cycles SET is_active = 0');
            $upd = $pdo->prepare('UPDATE goal_cycles SET is_active = 1 WHERE id = ?');
            $upd->execute([$cycleId]);
            $pdo->commit();
            set_flash('success', 'Active cycle updated.');
            redirect('admin_cycles.php');
        }

        throw new RuntimeException('Unknown action.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', $e instanceof PDOException ? 'Database error.' : $e->getMessage());
        redirect('admin_cycles.php');
    }
}

$cycles = $pdo->query('SELECT * FROM goal_cycles ORDER BY id DESC')->fetchAll();
$activeCycle = get_active_cycle($pdo);
$activeWindow = $activeCycle ? (get_current_window($activeCycle) ?? '—') : '—';

page_start('Goal Cycles', 'admin_cycles');

?>

<div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 mb-4">
  <div class="text-sm text-slate-600">Current window: <span class="font-medium"><?= h($activeWindow) ?></span></div>
  <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" onclick="openCycleModal()">Create Cycle</button>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Cycle</th>
          <th class="text-left px-4 py-3">Year</th>
          <th class="text-left px-4 py-3">Goal Setting</th>
          <th class="text-left px-4 py-3">Q1</th>
          <th class="text-left px-4 py-3">Q2</th>
          <th class="text-left px-4 py-3">Q3</th>
          <th class="text-left px-4 py-3">Q4</th>
          <th class="text-left px-4 py-3">Status</th>
          <th class="text-left px-4 py-3">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$cycles): ?>
          <tr><td colspan="9" class="px-4 py-10 text-center text-slate-500">No cycles found.</td></tr>
        <?php else: ?>
          <?php foreach ($cycles as $c): ?>
            <?php $isActive = ((int)$c['is_active'] === 1); ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50">
              <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$c['cycle_name']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$c['year']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$c['goal_setting_open']) ?> → <?= h((string)$c['goal_setting_close']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$c['q1_open']) ?> → <?= h((string)$c['q1_close']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$c['q2_open']) ?> → <?= h((string)$c['q2_close']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$c['q3_open']) ?> → <?= h((string)$c['q3_close']) ?></td>
              <td class="px-4 py-3 text-slate-700"><?= h((string)$c['q4_open']) ?> → <?= h((string)$c['q4_close']) ?></td>
              <td class="px-4 py-3">
                <?php if ($isActive): ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Active</span>
                <?php else: ?>
                  <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700">Inactive</span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3">
                <?php if (!$isActive): ?>
                  <form method="post">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="set_active">
                    <input type="hidden" name="cycle_id" value="<?= h((string)$c['id']) ?>">
                    <button type="submit" class="text-sm font-medium text-indigo-600 hover:text-indigo-700">Set Active</button>
                  </form>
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

<div id="cycleModal" class="fixed inset-0 bg-black/50 z-50 hidden">
  <div class="bg-white rounded-2xl shadow-xl max-w-3xl mx-auto mt-10 p-6 relative">
    <button type="button" class="absolute top-4 right-4 text-slate-400 hover:text-slate-700" onclick="closeCycleModal()" aria-label="Close">✕</button>
    <div class="text-lg font-semibold text-slate-900">Create Goal Cycle</div>

    <form method="post" class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4">
      <?= csrf_input() ?>
      <input type="hidden" name="action" value="add_cycle">

      <div>
        <label class="block text-sm font-medium text-slate-700" for="cycle_name">Cycle Name</label>
        <input id="cycle_name" name="cycle_name" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" placeholder="FY 2026-27" required>
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700" for="year">Year</label>
        <input id="year" name="year" type="number" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" placeholder="2026" required>
      </div>

      <div>
        <label class="block text-sm font-medium text-slate-700" for="goal_setting_open">Goal Setting Open</label>
        <input id="goal_setting_open" name="goal_setting_open" type="date" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700" for="goal_setting_close">Goal Setting Close</label>
        <input id="goal_setting_close" name="goal_setting_close" type="date" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
      </div>

      <?php foreach ([
        'q1' => 'Q1',
        'q2' => 'Q2',
        'q3' => 'Q3',
        'q4' => 'Q4',
      ] as $key => $label): ?>
        <div>
          <label class="block text-sm font-medium text-slate-700" for="<?= h($key) ?>_open"><?= h($label) ?> Open</label>
          <input id="<?= h($key) ?>_open" name="<?= h($key) ?>_open" type="date" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700" for="<?= h($key) ?>_close"><?= h($label) ?> Close</label>
          <input id="<?= h($key) ?>_close" name="<?= h($key) ?>_close" type="date" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
        </div>
      <?php endforeach; ?>

      <div class="md:col-span-2 flex justify-end gap-2">
        <button type="button" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50" onclick="closeCycleModal()">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-medium hover:bg-indigo-700">Create</button>
      </div>
    </form>
  </div>
</div>

<script>
  function openCycleModal(){ document.getElementById('cycleModal').classList.remove('hidden'); }
  function closeCycleModal(){ document.getElementById('cycleModal').classList.add('hidden'); }
</script>

<?php
page_end();
