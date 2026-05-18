<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_role('admin');
require_once __DIR__ . '/header.php';

$pdo = get_db();
$u = current_user();

$tab = (string)($_GET['tab'] ?? 'users');
if (!in_array($tab, ['users', 'departments'], true)) {
    $tab = 'users';
}

function parse_int_or_null(mixed $raw): ?int
{
    if ($raw === null) return null;
    $s = trim((string)$raw);
    if ($s === '') return null;
    if (!preg_match('/^\d+$/', $s)) return null;
    return (int)$s;
}

function is_valid_date(string $s): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $s);
    return (bool)($dt && $dt->format('Y-m-d') === $s);
}

// ------------------------------------------------------------
// POST handlers
// ------------------------------------------------------------

if (is_post()) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid CSRF token.');
        redirect('admin_users.php' . ($tab === 'departments' ? '?tab=departments' : ''));
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'add_user') {
            $employeeCode = trim((string)($_POST['employee_code'] ?? ''));
            $fullName = trim((string)($_POST['full_name'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $role = (string)($_POST['role'] ?? 'employee');
            $departmentId = parse_int_or_null($_POST['department_id'] ?? null);
            $managerId = parse_int_or_null($_POST['manager_id'] ?? null);
            $password = (string)($_POST['password'] ?? '');
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($employeeCode === '' || mb_strlen($employeeCode) > 50) {
                throw new RuntimeException('Employee code is required (max 50 chars).');
            }
            if ($fullName === '' || mb_strlen($fullName) > 150) {
                throw new RuntimeException('Full name is required (max 150 chars).');
            }
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Valid email is required.');
            }
            if (!in_array($role, ['employee', 'manager', 'admin'], true)) {
                throw new RuntimeException('Invalid role.');
            }
            if (trim($password) === '') {
                throw new RuntimeException('Password is required.');
            }

            if ($departmentId !== null) {
                $d = $pdo->prepare('SELECT id FROM departments WHERE id = ?');
                $d->execute([$departmentId]);
                if (!$d->fetch()) {
                    throw new RuntimeException('Invalid department selected.');
                }
            }
            if ($role !== 'employee') {
                $managerId = null;
            } elseif ($managerId !== null) {
                $m = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role='manager' AND is_active=1");
                $m->execute([$managerId]);
                if (!$m->fetch()) {
                    throw new RuntimeException('Invalid manager selected.');
                }
            }

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $ins = $pdo->prepare(
                'INSERT INTO users (employee_code, full_name, email, password_hash, role, department_id, manager_id, is_active)
                 VALUES (?,?,?,?,?,?,?,?)'
            );
            $ins->execute([$employeeCode, $fullName, $email, $hash, $role, $departmentId, $managerId, $isActive]);
            $newId = (int)$pdo->lastInsertId();

            audit_log($pdo, 'user', $newId, 'user_created', (int)$u['id'], null, [
                'employee_code' => $employeeCode,
                'full_name' => $fullName,
                'email' => $email,
                'role' => $role,
                'department_id' => $departmentId,
                'manager_id' => $managerId,
                'is_active' => $isActive,
            ], 'User created');

            // -------------------------------------------------------
            // Email Integration — Welcome email + Set Password link
            // (Best-effort: user is created even if email fails)
            // -------------------------------------------------------
            $emailSent = false;
            try {
              require_once __DIR__ . '/mailer.php';

              $resetToken = bin2hex(random_bytes(32));
              $expiresAt = (new DateTimeImmutable('+48 hours'))->format('Y-m-d H:i:s');

              // Store token (requires migrations/add_password_reset_tokens.sql)
              $pdo->prepare(
                'INSERT INTO password_reset_tokens (user_id, token, expires_at) VALUES (?,?,?)'
              )->execute([$newId, $resetToken, $expiresAt]);

              $deptName = 'No Department';
              if ($departmentId !== null) {
                $deptStmt = $pdo->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
                $deptStmt->execute([$departmentId]);
                $deptName = (string)($deptStmt->fetch()['name'] ?? $deptName);
              }

              $roleName = ucfirst($role);
              $setPasswordUrl = url('reset_password.php') . '?token=' . urlencode($resetToken);

              $eName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
              $eEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
              $eRole = htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8');
              $eDept = htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8');
              $eUrl = htmlspecialchars($setPasswordUrl, ENT_QUOTES, 'UTF-8');

              $emailBody = emailTemplate("Welcome to GoalPilot, {$eName}!", "
                <p style='color:#374151; font-size:15px; line-height:1.7;'>
                  Your GoalPilot account has been created by the HR/Admin team.
                  Please activate your account by setting your password.
                </p>

                <table style='background:#f8fafc; border-radius:6px; padding:16px; margin:20px 0; width:100%; border:1px solid #e2e8f0;'>
                  <tr><td style='color:#64748b; font-size:13px; padding:4px 0;'>Login Email</td>
                    <td style='font-weight:600; font-size:13px; color:#1e3a5f; text-align:right;'>{$eEmail}</td></tr>
                  <tr><td style='color:#64748b; font-size:13px; padding:4px 0;'>Role</td>
                    <td style='font-weight:600; font-size:13px; color:#1e3a5f; text-align:right;'>{$eRole}</td></tr>
                  <tr><td style='color:#64748b; font-size:13px; padding:4px 0;'>Department</td>
                    <td style='font-weight:600; font-size:13px; color:#1e3a5f; text-align:right;'>{$eDept}</td></tr>
                </table>

                <p style='color:#374151; font-size:14px; line-height:1.6;'>
                  This link will expire in <strong>48 hours</strong>.
                </p>

                <div style='text-align:center; margin:28px 0;'>
                  <a href='{$eUrl}'
                     style='background:#1e3a5f; color:#ffffff; text-decoration:none;
                        padding:12px 32px; border-radius:6px; font-size:15px; font-weight:600;
                        display:inline-block;'>
                    Set My Password &amp; Log In
                  </a>
                </div>

                <p style='color:#94a3b8; font-size:12px;'>
                  If the button above does not work, copy and paste this link into your browser:<br>
                  <a href='{$eUrl}' style='color:#3b82f6; word-break:break-all;'>{$eUrl}</a>
                </p>
              ");

              $emailSent = sendEmail($email, $fullName, 'Welcome to GoalPilot — Set Your Password', $emailBody);
            } catch (Throwable $e) {
              error_log('[GoalPilot] Welcome email failed: ' . $e->getMessage());
              $emailSent = false;
            }

            if ($emailSent) {
              set_flash('success', 'User created and welcome email sent to ' . $email . '.');
            } else {
              set_flash('warning', 'User created, but welcome email could not be sent.');
            }
            redirect('admin_users.php');
        }

        if ($action === 'edit_user') {
            $userId = parse_int_or_null($_POST['user_id'] ?? null);
            if (!$userId) {
                throw new RuntimeException('Invalid user.');
            }

            $existingStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
            $existingStmt->execute([$userId]);
            $existing = $existingStmt->fetch();
            if (!$existing) {
                throw new RuntimeException('User not found.');
            }

            $employeeCode = trim((string)($_POST['employee_code'] ?? ''));
            $fullName = trim((string)($_POST['full_name'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $role = (string)($_POST['role'] ?? 'employee');
            $departmentId = parse_int_or_null($_POST['department_id'] ?? null);
            $managerId = parse_int_or_null($_POST['manager_id'] ?? null);
            $password = (string)($_POST['password'] ?? '');
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($employeeCode === '' || mb_strlen($employeeCode) > 50) {
                throw new RuntimeException('Employee code is required (max 50 chars).');
            }
            if ($fullName === '' || mb_strlen($fullName) > 150) {
                throw new RuntimeException('Full name is required (max 150 chars).');
            }
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Valid email is required.');
            }
            if (!in_array($role, ['employee', 'manager', 'admin'], true)) {
                throw new RuntimeException('Invalid role.');
            }
            if ($departmentId !== null) {
                $d = $pdo->prepare('SELECT id FROM departments WHERE id = ?');
                $d->execute([$departmentId]);
                if (!$d->fetch()) {
                    throw new RuntimeException('Invalid department selected.');
                }
            }
            if ($role !== 'employee') {
                $managerId = null;
            } elseif ($managerId !== null) {
                $m = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role='manager' AND is_active=1");
                $m->execute([$managerId]);
                if (!$m->fetch()) {
                    throw new RuntimeException('Invalid manager selected.');
                }
            }

            $fields = [
                'employee_code' => $employeeCode,
                'full_name' => $fullName,
                'email' => $email,
                'role' => $role,
                'department_id' => $departmentId,
                'manager_id' => $managerId,
                'is_active' => $isActive,
            ];

            $sql = 'UPDATE users SET employee_code=?, full_name=?, email=?, role=?, department_id=?, manager_id=?, is_active=?';
            $params = [$employeeCode, $fullName, $email, $role, $departmentId, $managerId, $isActive];
            if (trim($password) !== '') {
                $sql .= ', password_hash=?';
                $params[] = password_hash($password, PASSWORD_BCRYPT);
            }
            $sql .= ' WHERE id=?';
            $params[] = $userId;

            $upd = $pdo->prepare($sql);
            $upd->execute($params);

            audit_log($pdo, 'user', $userId, 'user_updated', (int)$u['id'], [
                'employee_code' => $existing['employee_code'],
                'full_name' => $existing['full_name'],
                'email' => $existing['email'],
                'role' => $existing['role'],
                'department_id' => $existing['department_id'],
                'manager_id' => $existing['manager_id'],
                'is_active' => $existing['is_active'],
            ], $fields, 'User updated');

            set_flash('success', 'User updated.');
            redirect('admin_users.php');
        }

        if ($action === 'toggle_user_active') {
            $userId = parse_int_or_null($_POST['user_id'] ?? null);
            $newState = parse_int_or_null($_POST['new_state'] ?? null);
            if (!$userId || ($newState !== 0 && $newState !== 1)) {
                throw new RuntimeException('Invalid request.');
            }
            $stmt = $pdo->prepare('SELECT id, is_active FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new RuntimeException('User not found.');
            }
            $upd = $pdo->prepare('UPDATE users SET is_active=? WHERE id=?');
            $upd->execute([$newState, $userId]);

            audit_log($pdo, 'user', $userId, 'user_status_changed', (int)$u['id'], ['is_active' => (int)$row['is_active']], ['is_active' => $newState], 'User active state toggled');

            set_flash('success', 'User status updated.');
            redirect('admin_users.php');
        }

        // Departments tab actions
        if ($action === 'add_department') {
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 150) {
                throw new RuntimeException('Department name is required (max 150 chars).');
            }
            $ins = $pdo->prepare('INSERT INTO departments (name) VALUES (?)');
            $ins->execute([$name]);
            set_flash('success', 'Department added.');
            redirect('admin_users.php?tab=departments');
        }

        if ($action === 'edit_department') {
            $deptId = parse_int_or_null($_POST['department_id'] ?? null);
            $name = trim((string)($_POST['name'] ?? ''));
            if (!$deptId) {
                throw new RuntimeException('Invalid department.');
            }
            if ($name === '' || mb_strlen($name) > 150) {
                throw new RuntimeException('Department name is required (max 150 chars).');
            }
            $upd = $pdo->prepare('UPDATE departments SET name=? WHERE id=?');
            $upd->execute([$name, $deptId]);
            set_flash('success', 'Department updated.');
            redirect('admin_users.php?tab=departments');
        }

        if ($action === 'delete_department') {
            $deptId = parse_int_or_null($_POST['department_id'] ?? null);
            if (!$deptId) {
                throw new RuntimeException('Invalid department.');
            }
            $chk = $pdo->prepare('SELECT COUNT(*) AS c FROM users WHERE department_id = ?');
            $chk->execute([$deptId]);
            $c = (int)($chk->fetch()['c'] ?? 0);
            if ($c > 0) {
                throw new RuntimeException('Cannot delete a department with assigned users.');
            }
            $del = $pdo->prepare('DELETE FROM departments WHERE id=?');
            $del->execute([$deptId]);
            set_flash('success', 'Department deleted.');
            redirect('admin_users.php?tab=departments');
        }

        throw new RuntimeException('Unknown action.');
    } catch (Throwable $e) {
        $msg = $e instanceof PDOException ? 'Database error. Please check duplicates/constraints.' : $e->getMessage();
        set_flash('error', $msg);
        redirect('admin_users.php' . ($tab === 'departments' ? '?tab=departments' : ''));
    }
}

$departments = $pdo->query('SELECT * FROM departments ORDER BY name ASC')->fetchAll();
$managers = $pdo->query("SELECT id, full_name FROM users WHERE role='manager' AND is_active=1 ORDER BY full_name ASC")->fetchAll();

page_start('Manage Users', $tab === 'departments' ? 'admin_departments' : 'admin_users');

?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 mb-6">
  <div class="flex items-center gap-2">
    <?php
      $tabs = [
        'users' => ['label' => 'Users', 'href' => 'admin_users.php'],
        'departments' => ['label' => 'Departments', 'href' => 'admin_users.php?tab=departments'],
      ];
    ?>
    <?php foreach ($tabs as $k => $t): ?>
      <?php
        $isSelected = ($tab === $k);
        $cls = 'px-4 py-2 rounded-lg text-sm font-semibold border-2 transition-all duration-200 ';
        if ($isSelected) {
          $cls .= 'bg-indigo-600 text-white border-indigo-600 shadow-lg shadow-indigo-500/50';
        } else {
          $cls .= 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-slate-100 hover:border-indigo-400';
        }
      ?>
      <a class="<?= h($cls) ?>" href="<?= h(url($t['href'])) ?>"><?= h($t['label']) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($tab === 'departments'): ?>

  <?php
    $deptList = $pdo->query(
        'SELECT d.*, (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id) AS user_count
         FROM departments d
         ORDER BY d.name ASC'
    )->fetchAll();
  ?>

  <div class="flex items-center justify-between mb-4">
    <div class="text-sm text-slate-500">Create and maintain departments.</div>
    <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" onclick="openDeptModal('add')">Add Department</button>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
          <tr>
            <th class="text-left px-4 py-3">Name</th>
            <th class="text-left px-4 py-3">Users</th>
            <th class="text-left px-4 py-3">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$deptList): ?>
            <tr><td colspan="3" class="px-4 py-10 text-center text-slate-500">No departments found.</td></tr>
          <?php else: ?>
            <?php foreach ($deptList as $d): ?>
              <tr class="even:bg-gray-50 hover:bg-gray-50">
                <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$d['name']) ?></td>
                <td class="px-4 py-3 text-slate-700"><?= h((string)$d['user_count']) ?></td>
                <td class="px-4 py-3 flex items-center gap-2">
                  <button class="text-sm font-medium text-indigo-600 hover:text-indigo-700" data-dept='<?= h(json_encode($d, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>' onclick="openDeptModal('edit', this)">Edit</button>
                  <form method="post" onsubmit="return confirm('Delete this department?')">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="delete_department">
                    <input type="hidden" name="department_id" value="<?= h((string)$d['id']) ?>">
                    <button class="text-sm font-medium text-red-600 hover:text-red-700" type="submit">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div id="deptModal" class="fixed inset-0 bg-black/50 z-50 hidden">
    <div class="bg-white rounded-2xl shadow-xl max-w-lg mx-auto mt-20 p-6 relative">
      <button type="button" class="absolute top-4 right-4 text-slate-400 hover:text-slate-700" onclick="closeDeptModal()" aria-label="Close">✕</button>
      <div class="text-lg font-semibold text-slate-900" id="deptModalTitle">Department</div>

      <form method="post" class="mt-4 space-y-4" id="deptForm">
        <?= csrf_input() ?>
        <input type="hidden" name="action" id="deptAction" value="add_department">
        <input type="hidden" name="department_id" id="deptId" value="">

        <div>
          <label class="block text-sm font-medium text-slate-700" for="deptName">Name</label>
          <input id="deptName" name="name" type="text" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
        </div>

        <div class="flex justify-end gap-2">
          <button type="button" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50" onclick="closeDeptModal()">Cancel</button>
          <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-medium hover:bg-indigo-700">Save</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function openDeptModal(mode, btn){
      const modal = document.getElementById('deptModal');
      const title = document.getElementById('deptModalTitle');
      const action = document.getElementById('deptAction');
      const id = document.getElementById('deptId');
      const name = document.getElementById('deptName');

      if(mode==='add'){
        title.textContent = 'Add Department';
        action.value = 'add_department';
        id.value = '';
        name.value = '';
      } else {
        const d = JSON.parse(btn.getAttribute('data-dept'));
        title.textContent = 'Edit Department';
        action.value = 'edit_department';
        id.value = d.id;
        name.value = d.name;
      }

      modal.classList.remove('hidden');
    }
    function closeDeptModal(){ document.getElementById('deptModal').classList.add('hidden'); }
  </script>

<?php else: ?>

  <?php
    $filterRole = (string)($_GET['role'] ?? '');
    $filterDept = (string)($_GET['department_id'] ?? '');
    $q = trim((string)($_GET['q'] ?? ''));

    $where = ' WHERE 1=1';
    $params = [];
    if ($filterRole !== '' && in_array($filterRole, ['employee', 'manager', 'admin'], true)) {
        $where .= ' AND u.role = ?';
        $params[] = $filterRole;
    }
    if ($filterDept !== '' && preg_match('/^\d+$/', $filterDept)) {
        $where .= ' AND u.department_id = ?';
        $params[] = (int)$filterDept;
    }
    if ($q !== '') {
        $where .= ' AND (u.full_name LIKE ? OR u.employee_code LIKE ? OR u.email LIKE ?)';
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $perPage = 25;
    $page = max(1, (int)($_GET['p'] ?? 1));
    $offset = ($page - 1) * $perPage;

    $countStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM users u' . $where);
    $countStmt->execute($params);
    $total = (int)($countStmt->fetch()['c'] ?? 0);
    $pages = max(1, (int)ceil($total / $perPage));
    if ($page > $pages) $page = $pages;

    $sql =
        'SELECT u.*, d.name AS department_name, m.full_name AS manager_name
         FROM users u
         LEFT JOIN departments d ON d.id = u.department_id
         LEFT JOIN users m ON m.id = u.manager_id
         ' . $where .
        ' ORDER BY u.created_at DESC
          LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
  ?>

  <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4 mb-4">
    <form method="get" class="flex flex-col md:flex-row md:items-end gap-3">
      <input type="hidden" name="tab" value="users">
      <div>
        <label class="block text-sm font-medium text-slate-700" for="role">Role</label>
        <select id="role" name="role" class="mt-1 w-full sm:w-48 rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
          <option value="">All</option>
          <?php foreach (['employee' => 'Employee', 'manager' => 'Manager', 'admin' => 'Admin'] as $k => $v): ?>
            <option value="<?= h($k) ?>" <?= $filterRole === $k ? 'selected' : '' ?>><?= h($v) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700" for="department_id">Department</label>
        <select id="department_id" name="department_id" class="mt-1 w-full sm:w-64 rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
          <option value="">All</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?= h((string)$d['id']) ?>" <?= ((string)$d['id'] === $filterDept) ? 'selected' : '' ?>><?= h((string)$d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700" for="q">Search</label>
        <input id="q" name="q" value="<?= h($q) ?>" class="mt-1 w-full sm:w-72 rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" placeholder="Name / code / email">
      </div>
      <div>
        <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" type="submit">Filter</button>
      </div>
    </form>

    <button class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" onclick="openUserModal('add')">Add User</button>
  </div>

  <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
          <tr>
            <th class="text-left px-4 py-3">Emp Code</th>
            <th class="text-left px-4 py-3">Name</th>
            <th class="text-left px-4 py-3">Email</th>
            <th class="text-left px-4 py-3">Role</th>
            <th class="text-left px-4 py-3">Department</th>
            <th class="text-left px-4 py-3">Manager</th>
            <th class="text-left px-4 py-3">Status</th>
            <th class="text-left px-4 py-3">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$users): ?>
            <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No users found.</td></tr>
          <?php else: ?>
            <?php foreach ($users as $row): ?>
              <?php
                $active = ((int)$row['is_active'] === 1);
                $payload = [
                    'id' => (int)$row['id'],
                    'employee_code' => (string)$row['employee_code'],
                    'full_name' => (string)$row['full_name'],
                    'email' => (string)$row['email'],
                    'role' => (string)$row['role'],
                    'department_id' => $row['department_id'],
                    'manager_id' => $row['manager_id'],
                    'is_active' => (int)$row['is_active'],
                ];
              ?>
              <tr class="even:bg-gray-50 hover:bg-gray-50">
                <td class="px-4 py-3 font-medium text-slate-900"><?= h((string)$row['employee_code']) ?></td>
                <td class="px-4 py-3 text-slate-900"><?= h((string)$row['full_name']) ?></td>
                <td class="px-4 py-3 text-slate-700"><?= h((string)$row['email']) ?></td>
                <td class="px-4 py-3 text-slate-700"><?= h(ucfirst((string)$row['role'])) ?></td>
                <td class="px-4 py-3 text-slate-700"><?= h((string)($row['department_name'] ?? '—')) ?></td>
                <td class="px-4 py-3 text-slate-700"><?= h((string)($row['manager_name'] ?? '—')) ?></td>
                <td class="px-4 py-3">
                  <?php if ($active): ?>
                    <span class="px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Active</span>
                  <?php else: ?>
                    <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-700">Inactive</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3 flex items-center gap-2">
                  <button class="text-sm font-medium text-indigo-600 hover:text-indigo-700" data-user='<?= h(json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>' onclick="openUserModal('edit', this)">Edit</button>
                  <form method="post">
                    <?= csrf_input() ?>
                    <input type="hidden" name="action" value="toggle_user_active">
                    <input type="hidden" name="user_id" value="<?= h((string)$row['id']) ?>">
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

    <div class="px-4 py-3 border-t border-slate-200 flex items-center justify-between text-sm">
      <div class="text-slate-500">Showing page <?= h((string)$page) ?> of <?= h((string)$pages) ?> (<?= h((string)$total) ?> users)</div>
      <div class="flex gap-2">
        <?php
          $base = 'admin_users.php?tab=users&role=' . urlencode($filterRole) . '&department_id=' . urlencode($filterDept) . '&q=' . urlencode($q) . '&p=';
        ?>
        <a class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 <?= $page <= 1 ? 'opacity-50 pointer-events-none' : '' ?>" href="<?= h(url($base . max(1, $page - 1))) ?>">Prev</a>
        <a class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 <?= $page >= $pages ? 'opacity-50 pointer-events-none' : '' ?>" href="<?= h(url($base . min($pages, $page + 1))) ?>">Next</a>
      </div>
    </div>
  </div>

  <!-- User Modal -->
  <div id="userModal" class="fixed inset-0 bg-black/50 z-50 hidden">
    <div class="bg-white rounded-2xl shadow-xl max-w-2xl mx-auto mt-14 p-6 relative">
      <button type="button" class="absolute top-4 right-4 text-slate-400 hover:text-slate-700" onclick="closeUserModal()" aria-label="Close">✕</button>
      <div class="text-lg font-semibold text-slate-900" id="userModalTitle">User</div>

      <form method="post" class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4" id="userForm">
        <?= csrf_input() ?>
        <input type="hidden" name="action" id="userAction" value="add_user">
        <input type="hidden" name="user_id" id="userId" value="">

        <div>
          <label class="block text-sm font-medium text-slate-700" for="employee_code">Employee Code</label>
          <input id="employee_code" name="employee_code" type="text" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
        </div>

        <div>
          <label class="block text-sm font-medium text-slate-700" for="full_name">Full Name</label>
          <input id="full_name" name="full_name" type="text" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
        </div>

        <div class="md:col-span-2">
          <label class="block text-sm font-medium text-slate-700" for="email">Email</label>
          <input id="email" name="email" type="email" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" required>
        </div>

        <div>
          <label class="block text-sm font-medium text-slate-700" for="roleSelect">Role</label>
          <select id="roleSelect" name="role" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" onchange="toggleManagerField()">
            <option value="employee">Employee</option>
            <option value="manager">Manager</option>
            <option value="admin">Admin</option>
          </select>
        </div>

        <div>
          <label class="block text-sm font-medium text-slate-700" for="deptSelect">Department</label>
          <select id="deptSelect" name="department_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
            <option value="">—</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= h((string)$d['id']) ?>"><?= h((string)$d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div id="managerField">
          <label class="block text-sm font-medium text-slate-700" for="managerSelect">Manager</label>
          <select id="managerSelect" name="manager_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
            <option value="">—</option>
            <?php foreach ($managers as $m): ?>
              <option value="<?= h((string)$m['id']) ?>"><?= h((string)$m['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="md:col-span-2">
          <label class="block text-sm font-medium text-slate-700" for="password">Password</label>
          <input id="password" name="password" type="password" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none" placeholder="(Required for add; optional for edit)">
          <div class="text-xs text-slate-400 mt-1">Leave blank on edit to keep existing password.</div>
        </div>

        <div class="md:col-span-2">
          <label class="inline-flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_active" id="isActive" class="rounded border-slate-300" checked>
            Active
          </label>
        </div>

        <div class="md:col-span-2 flex justify-end gap-2">
          <button type="button" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50" onclick="closeUserModal()">Cancel</button>
          <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-medium hover:bg-indigo-700">Save</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function openUserModal(mode, btn){
      const modal = document.getElementById('userModal');
      const title = document.getElementById('userModalTitle');
      const action = document.getElementById('userAction');
      const userId = document.getElementById('userId');
      const employeeCode = document.getElementById('employee_code');
      const fullName = document.getElementById('full_name');
      const email = document.getElementById('email');
      const role = document.getElementById('roleSelect');
      const dept = document.getElementById('deptSelect');
      const manager = document.getElementById('managerSelect');
      const password = document.getElementById('password');
      const active = document.getElementById('isActive');

      if(mode==='add'){
        title.textContent = 'Add User';
        action.value = 'add_user';
        userId.value = '';
        employeeCode.value = '';
        fullName.value = '';
        email.value = '';
        role.value = 'employee';
        dept.value = '';
        manager.value = '';
        password.value = '';
        active.checked = true;
      } else {
        const u = JSON.parse(btn.getAttribute('data-user'));
        title.textContent = 'Edit User';
        action.value = 'edit_user';
        userId.value = u.id;
        employeeCode.value = u.employee_code;
        fullName.value = u.full_name;
        email.value = u.email;
        role.value = u.role;
        dept.value = (u.department_id === null || u.department_id === undefined) ? '' : String(u.department_id);
        manager.value = (u.manager_id === null || u.manager_id === undefined) ? '' : String(u.manager_id);
        password.value = '';
        active.checked = (Number(u.is_active) === 1);
      }
      toggleManagerField();
      modal.classList.remove('hidden');
    }
    function closeUserModal(){ document.getElementById('userModal').classList.add('hidden'); }
    function toggleManagerField(){
      const role = document.getElementById('roleSelect').value;
      const field = document.getElementById('managerField');
      if(role === 'employee'){ field.classList.remove('hidden'); }
      else { field.classList.add('hidden'); document.getElementById('managerSelect').value=''; }
    }
  </script>

<?php endif; ?>

<?php
page_end();
