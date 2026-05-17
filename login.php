<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if (is_logged_in()) {
    redirect('index.php');
}

if (is_post()) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid session token. Please try again.');
        redirect('login.php');
    }

    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        set_flash('error', 'Email and password are required.');
        redirect('login.php');
    }

    $pdo = get_db();
    try {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string)$user['password_hash'])) {
            set_flash('error', 'Invalid credentials');
            redirect('login.php');
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['full_name'] = (string)$user['full_name'];
        $_SESSION['email'] = (string)$user['email'];
        $_SESSION['role'] = (string)$user['role'];
        $_SESSION['department_id'] = $user['department_id'];
        $_SESSION['manager_id'] = $user['manager_id'];

        audit_log($pdo, 'user', (int)$user['id'], 'login', (int)$user['id'], null, null, 'User logged in');

        if ($user['role'] === 'admin') {
            redirect('admin_dashboard.php');
        }
        if ($user['role'] === 'manager') {
            redirect('mgr_dashboard.php');
        }
        redirect('emp_dashboard.php');
    } catch (PDOException $e) {
        error_log('[GoalPilot] Login error: ' . $e->getMessage());
        set_flash('error', 'An error occurred. Please try again.');
        redirect('login.php');
    }
}

$flash = get_flash();

?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h(APP_NAME) ?> — Login</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 flex items-center justify-center px-4">

  <div class="w-full max-w-md">
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-8">
      <div class="text-center mb-6">
        <div class="text-3xl font-extrabold text-indigo-600 tracking-tight">GoalPilot</div>
        <div class="text-sm text-slate-500 mt-1">Set. Track. Achieve.</div>
      </div>

      <?php if ($flash): ?>
        <?php
          $type = (string)($flash['type'] ?? '');
          $msg = (string)($flash['message'] ?? '');
          $class = 'bg-slate-50 border-l-4 border-slate-400 text-slate-800';
          if ($type === 'success') $class = 'bg-green-50 border-l-4 border-green-500 text-green-800';
          if ($type === 'error') $class = 'bg-red-50 border-l-4 border-red-500 text-red-800';
        ?>
        <div id="flashMsg" class="mb-4 p-4 rounded <?= h($class) ?>">
          <?= h($msg) ?>
        </div>
        <script>setTimeout(()=>{const el=document.getElementById('flashMsg'); if(el){el.remove();}},4000);</script>
      <?php endif; ?>

      <form method="post" action="<?= h(url('login.php')) ?>" class="space-y-4">
        <?= csrf_input() ?>

        <div>
          <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
          <input id="email" name="email" type="email" autocomplete="email" required
                 class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
        </div>

        <div>
          <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
          <input id="password" name="password" type="password" autocomplete="current-password" required
                 class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
        </div>

        <button type="submit" class="w-full inline-flex justify-center items-center px-4 py-2.5 rounded-lg bg-indigo-600 text-white font-medium hover:bg-indigo-700">
          Login
        </button>
      </form>

      <div class="mt-6 pt-6 border-t border-slate-200">
        <div class="text-sm font-semibold text-slate-800 mb-2">Quick Login (Demo)</div>
        <div class="grid grid-cols-3 gap-2">
          <button type="button" onclick="autofill('admin@goalpilot.com', 'Admin@123')" class="px-3 py-2 text-xs font-medium rounded-lg bg-purple-100 text-purple-700 hover:bg-purple-200 transition-colors">Admin</button>
          <button type="button" onclick="autofill('manager@goalpilot.com', 'Manager@123')" class="px-3 py-2 text-xs font-medium rounded-lg bg-blue-100 text-blue-700 hover:bg-blue-200 transition-colors">Manager</button>
          <button type="button" onclick="autofill('employee@goalpilot.com', 'Employee@123')" class="px-3 py-2 text-xs font-medium rounded-lg bg-emerald-100 text-emerald-700 hover:bg-emerald-200 transition-colors">Employee</button>
        </div>
        <script>
          function autofill(email, password) {
            document.getElementById('email').value = email;
            document.getElementById('password').value = password;
          }
        </script>
      </div>
    </div>

    <div class="text-center text-xs text-slate-400 mt-4">
      <?= h(APP_NAME) ?> — AtomQuest Hackathon
    </div>
  </div>

</body>
</html>
