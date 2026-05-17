<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role('admin');
require_once __DIR__ . '/header.php';

$pdo = get_db();

$entityType = (string)($_GET['entity_type'] ?? '');
$action = trim((string)($_GET['action'] ?? ''));
$changedBy = (int)($_GET['changed_by'] ?? 0);
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));

function is_valid_date(string $s): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $s);
    return (bool)($dt && $dt->format('Y-m-d') === $s);
}

$where = ' WHERE 1=1';
$params = [];

if ($entityType !== '' && in_array($entityType, ['goal', 'goal_sheet', 'quarterly_achievement', 'user'], true)) {
    $where .= ' AND a.entity_type = ?';
    $params[] = $entityType;
}

if ($action !== '') {
    $where .= ' AND a.action LIKE ?';
    $params[] = '%' . $action . '%';
}

if ($changedBy > 0) {
    $where .= ' AND a.changed_by = ?';
    $params[] = $changedBy;
}

if ($from !== '' && is_valid_date($from)) {
    $where .= ' AND a.created_at >= ?';
    $params[] = $from . ' 00:00:00';
}

if ($to !== '' && is_valid_date($to)) {
    $where .= ' AND a.created_at <= ?';
    $params[] = $to . ' 23:59:59';
}

$perPage = 50;
$page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($page - 1) * $perPage;

$countStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM audit_logs a' . $where);
$countStmt->execute($params);
$total = (int)($countStmt->fetch()['c'] ?? 0);
$pages = max(1, (int)ceil($total / $perPage));

$sql =
    'SELECT a.*, u.full_name AS changed_by_name, u.email AS changed_by_email
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.changed_by'
    . $where .
    ' ORDER BY a.created_at DESC
      LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$users = $pdo->query('SELECT id, full_name, email FROM users ORDER BY full_name ASC')->fetchAll();

page_start('Audit Logs', 'audit');

?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-6">
  <div class="font-semibold text-slate-900">Audit Trail</div>
  <div class="text-sm text-slate-500 mt-1">Review tracked actions across goals, sheets, achievements, and user admin changes.</div>

  <form method="get" class="mt-5 grid grid-cols-1 md:grid-cols-4 gap-4">
    <div>
      <label class="block text-sm font-medium text-slate-700" for="entity_type">Entity Type</label>
      <select id="entity_type" name="entity_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
        <option value="">All</option>
        <?php foreach (['goal' => 'Goal', 'goal_sheet' => 'Goal Sheet', 'quarterly_achievement' => 'Achievement', 'user' => 'User'] as $k => $v): ?>
          <option value="<?= h($k) ?>" <?= $entityType === $k ? 'selected' : '' ?>><?= h($v) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700" for="action">Action (contains)</label>
      <input id="action" name="action" value="<?= h($action) ?>" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" placeholder="submitted, approved, updated">
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700" for="changed_by">Changed By</label>
      <select id="changed_by" name="changed_by" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
        <option value="0">All</option>
        <?php foreach ($users as $usr): ?>
          <option value="<?= h((string)$usr['id']) ?>" <?= ((int)$usr['id'] === $changedBy) ? 'selected' : '' ?>><?= h((string)$usr['full_name']) ?> (<?= h((string)$usr['email']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="grid grid-cols-2 gap-2">
      <div>
        <label class="block text-sm font-medium text-slate-700" for="from">From</label>
        <input id="from" name="from" type="date" value="<?= h($from) ?>" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700" for="to">To</label>
        <input id="to" name="to" type="date" value="<?= h($to) ?>" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
      </div>
    </div>

    <div class="md:col-span-4 flex justify-end">
      <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">Apply Filters</button>
    </div>
  </form>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
  <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
    <div class="font-semibold text-slate-900">Logs</div>
    <div class="text-sm text-slate-500"><?= h((string)$total) ?> result(s)</div>
  </div>

  <div class="overflow-x-auto">
    <table class="min-w-[1200px] w-full text-sm">
      <thead class="bg-gray-50 text-xs uppercase text-gray-500">
        <tr>
          <th class="text-left px-4 py-3">Time</th>
          <th class="text-left px-4 py-3">Changed By</th>
          <th class="text-left px-4 py-3">Entity</th>
          <th class="text-left px-4 py-3">Action</th>
          <th class="text-left px-4 py-3">IP</th>
          <th class="text-left px-4 py-3">Notes</th>
          <th class="text-left px-4 py-3">Old</th>
          <th class="text-left px-4 py-3">New</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No audit logs found.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <?php
              $old = (string)($r['old_value'] ?? '');
              $new = (string)($r['new_value'] ?? '');
            ?>
            <tr class="even:bg-gray-50 hover:bg-gray-50 align-top">
              <td class="px-4 py-3 text-slate-700 whitespace-nowrap"><?= h((string)$r['created_at']) ?></td>
              <td class="px-4 py-3 text-slate-700">
                <div class="font-medium text-slate-900"><?= h((string)($r['changed_by_name'] ?? '—')) ?></div>
                <div class="text-xs text-slate-500"><?= h((string)($r['changed_by_email'] ?? '')) ?></div>
              </td>
              <td class="px-4 py-3 text-slate-700 whitespace-nowrap"><?= h((string)$r['entity_type']) ?> #<?= h((string)$r['entity_id']) ?></td>
              <td class="px-4 py-3 text-slate-900 font-medium"><?= h((string)$r['action']) ?></td>
              <td class="px-4 py-3 text-slate-700 whitespace-nowrap"><?= h((string)($r['ip_address'] ?? '')) ?: '—' ?></td>
              <td class="px-4 py-3 text-slate-700 max-w-[280px]"><?= h((string)($r['notes'] ?? '')) ?></td>
              <td class="px-4 py-3 text-slate-700 max-w-[320px]">
                <?php if ($old === '' || $old === 'null'): ?>
                  <span class="text-slate-400">—</span>
                <?php else: ?>
                  <details class="cursor-pointer">
                    <summary class="text-indigo-600 hover:text-indigo-700">View</summary>
                    <pre class="mt-2 text-xs whitespace-pre-wrap break-words bg-slate-900 text-slate-100 p-3 rounded-lg overflow-auto"><?= h($old) ?></pre>
                  </details>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3 text-slate-700 max-w-[320px]">
                <?php if ($new === '' || $new === 'null'): ?>
                  <span class="text-slate-400">—</span>
                <?php else: ?>
                  <details class="cursor-pointer">
                    <summary class="text-indigo-600 hover:text-indigo-700">View</summary>
                    <pre class="mt-2 text-xs whitespace-pre-wrap break-words bg-slate-900 text-slate-100 p-3 rounded-lg overflow-auto"><?= h($new) ?></pre>
                  </details>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="px-4 py-3 border-t border-slate-200 flex items-center justify-between text-sm">
    <div class="text-slate-500">Page <?= h((string)$page) ?> of <?= h((string)$pages) ?></div>
    <?php
      $qs = $_GET;
      $qs['p'] = '';
      $base = 'audit.php?' . http_build_query($qs);
      $base = rtrim($base, '=');
      $base = $base . '=';
    ?>
    <div class="flex gap-2">
      <a class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 <?= $page <= 1 ? 'opacity-50 pointer-events-none' : '' ?>" href="<?= h(url($base . max(1, $page - 1))) ?>">Prev</a>
      <a class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 <?= $page >= $pages ? 'opacity-50 pointer-events-none' : '' ?>" href="<?= h(url($base . min($pages, $page + 1))) ?>">Next</a>
    </div>
  </div>
</div>

<?php
page_end();
