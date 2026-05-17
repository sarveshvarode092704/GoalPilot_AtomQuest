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

$u = current_user();
$cycleId = (int)$cycle['id'];

function parse_int_or_null(mixed $raw): ?int
{
    if ($raw === null) return null;
    $s = trim((string)$raw);
    if ($s === '') return null;
    if (!preg_match('/^\d+$/', $s)) return null;
    return (int)$s;
}

$q = trim((string)($_GET['q'] ?? ''));
$employeeId = parse_int_or_null($_GET['employee_id'] ?? null);

if (is_post()) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid CSRF token.');
        redirect('admin_unlock.php');
    }

    try {
        $action = (string)($_POST['action'] ?? '');
        if ($action !== 'unlock_sheet') {
            throw new RuntimeException('Unknown action.');
        }
        $sheetId = parse_int_or_null($_POST['sheet_id'] ?? null);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if (!$sheetId) {
            throw new RuntimeException('Invalid sheet id.');
        }
        if ($reason === '') {
            $reason = 'Unlocked by admin for edits.';
        }

        $stmt = $pdo->prepare('SELECT * FROM goal_sheets WHERE id = ? AND cycle_id = ? LIMIT 1');
        $stmt->execute([$sheetId, $cycleId]);
        $sheet = $stmt->fetch();
        if (!$sheet) {
            throw new RuntimeException('Goal sheet not found.');
        }
        if ((string)$sheet['status'] !== 'locked') {
            throw new RuntimeException('Only locked sheets can be unlocked.');
        }

        $upd = $pdo->prepare("UPDATE goal_sheets SET status='returned', return_reason=?, returned_at=NOW() WHERE id=?");
        $upd->execute([$reason, $sheetId]);

        audit_log($pdo, 'goal_sheet', (int)$sheetId, 'unlocked', (int)$u['id'], ['status' => 'locked'], ['status' => 'returned'], $reason);

        set_flash('success', 'Sheet unlocked (returned to employee).');
        redirect('admin_unlock.php');
    } catch (Throwable $e) {
        set_flash('error', $e instanceof PDOException ? 'Database error.' : $e->getMessage());
        redirect('admin_unlock.php');
    }
}

$results = [];
if ($q !== '') {
    $stmt = $pdo->prepare(
        "SELECT id, employee_code, full_name, email
         FROM users
         WHERE role='employee' AND is_active=1 AND (employee_code LIKE ? OR full_name LIKE ? OR email LIKE ?)
         ORDER BY full_name ASC
         LIMIT 20"
    );
    $like = '%' . $q . '%';
    $stmt->execute([$like, $like, $like]);
    $results = $stmt->fetchAll();
}

$selectedEmployee = null;
$sheet = null;
$goals = [];
if ($employeeId) {
    $empStmt = $pdo->prepare("SELECT id, employee_code, full_name, email FROM users WHERE id=? AND role='employee' LIMIT 1");
    $empStmt->execute([$employeeId]);
    $selectedEmployee = $empStmt->fetch();

    if ($selectedEmployee) {
        $sheetStmt = $pdo->prepare('SELECT * FROM goal_sheets WHERE employee_id = ? AND cycle_id = ? LIMIT 1');
        $sheetStmt->execute([$employeeId, $cycleId]);
        $sheet = $sheetStmt->fetch();

        if ($sheet) {
            $gStmt = $pdo->prepare('SELECT g.*, t.name AS thrust_name FROM goals g JOIN thrust_areas t ON t.id=g.thrust_area_id WHERE g.goal_sheet_id=? ORDER BY g.sort_order ASC, g.id ASC');
            $gStmt->execute([(int)$sheet['id']]);
            $goals = $gStmt->fetchAll();
        }
    }
}

page_start('Unlock Goal Sheet', 'admin_unlock');

?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
  <div class="font-semibold text-slate-900">Search Employee</div>
  <form method="get" class="mt-3 flex flex-col md:flex-row gap-3 md:items-end">
    <div class="flex-1">
      <label class="block text-sm font-medium text-slate-700" for="q">Employee (code/name/email)</label>
      <input id="q" name="q" value="<?= h($q) ?>" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" placeholder="E001 / Jane / jane@">
    </div>
    <div>
      <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">Search</button>
    </div>
  </form>

  <?php if ($results): ?>
    <div class="mt-4">
      <div class="text-sm text-slate-500 mb-2">Results</div>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
        <?php foreach ($results as $r): ?>
          <a class="p-3 rounded-lg border border-slate-200 bg-slate-50 hover:bg-white" href="<?= h(url('admin_unlock.php?employee_id=' . urlencode((string)$r['id']))) ?>">
            <div class="font-medium text-slate-900"><?= h((string)$r['full_name']) ?> <span class="text-xs text-slate-500">(<?= h((string)$r['employee_code']) ?>)</span></div>
            <div class="text-sm text-slate-600"><?= h((string)$r['email']) ?></div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php if ($selectedEmployee): ?>
  <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
    <div class="font-semibold text-slate-900"><?= h((string)$selectedEmployee['full_name']) ?> <span class="text-sm text-slate-500 font-medium">(<?= h((string)$selectedEmployee['employee_code']) ?>)</span></div>
    <div class="text-sm text-slate-600 mt-1"><?= h((string)$selectedEmployee['email']) ?></div>

    <?php if (!$sheet): ?>
      <div class="mt-4 text-sm text-slate-500">No goal sheet exists for this employee in the active cycle.</div>
    <?php else: ?>
      <div class="mt-4 flex items-center justify-between">
        <div class="text-sm text-slate-700">Sheet Status: <span class="font-medium"><?= h((string)$sheet['status']) ?></span> · Weightage: <span class="font-medium"><?= h(number_format((float)$sheet['total_weightage'], 2)) ?>%</span></div>
        <?php if ((string)$sheet['status'] === 'locked'): ?>
          <form method="post" class="flex items-center gap-2">
            <?= csrf_input() ?>
            <input type="hidden" name="action" value="unlock_sheet">
            <input type="hidden" name="sheet_id" value="<?= h((string)$sheet['id']) ?>">
            <input name="reason" class="w-64 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none" placeholder="Reason (optional)">
            <button type="submit" class="px-4 py-2 rounded-lg bg-red-600 text-white text-sm font-medium hover:bg-red-700" onclick="return confirm('Unlock this locked sheet for edits?')">Unlock</button>
          </form>
        <?php else: ?>
          <div class="text-sm text-slate-500">Unlock is available only for locked sheets.</div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($sheet && $goals): ?>
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
      <div class="px-6 py-4 border-b border-slate-200">
        <div class="font-semibold text-slate-900">Goals</div>
      </div>
      <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-50 text-xs uppercase text-gray-500">
            <tr>
              <th class="text-left px-4 py-3">Thrust</th>
              <th class="text-left px-4 py-3">Goal</th>
              <th class="text-left px-4 py-3">UoM</th>
              <th class="text-left px-4 py-3">Target</th>
              <th class="text-left px-4 py-3">Weightage</th>
              <th class="text-left px-4 py-3">Shared</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($goals as $g): ?>
              <?php $target = format_uom_display((string)$g['uom_type'], $g['target_value'], $g['target_date']); ?>
              <tr class="even:bg-gray-50 hover:bg-gray-50">
                <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$g['thrust_name']) ?></td>
                <td class="px-4 py-3 text-slate-900"><?= h((string)$g['title']) ?></td>
                <td class="px-4 py-3 text-slate-700"><?= h(UOM_TYPES[(string)$g['uom_type']] ?? (string)$g['uom_type']) ?></td>
                <td class="px-4 py-3 text-slate-700"><?= h($target) ?></td>
                <td class="px-4 py-3 text-slate-700"><?= h(number_format((float)$g['weightage'], 2)) ?>%</td>
                <td class="px-4 py-3">
                  <?php if ((int)$g['is_shared'] === 1): ?>
                    <span class="px-2 py-0.5 rounded-full text-xs bg-indigo-100 text-indigo-700">Yes</span>
                  <?php else: ?>
                    <span class="text-slate-400">No</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

<?php endif; ?>

<?php
page_end();
