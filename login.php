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
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="icon" href="logo.png" type="image/png">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
  <style>
    :root {
      --void: #080808; --surface: #111111; --surface-2: #1A1A1A;
      --border: #2A2A2A; --amber: #F5A623; --amber-light: #FFB93E;
      --amber-dark: #D4891A; --amber-muted: rgba(245,166,35,0.12);
      --text-1: #FFFFFF; --text-2: rgba(255,255,255,0.65); --text-3: rgba(255,255,255,0.35);
      --danger: #E05252; --success: #4CAF79;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; }
    body {
      font-family: 'DM Sans', sans-serif;
      background: var(--void);
      background-image:
        radial-gradient(ellipse 60% 50% at 50% 0%, rgba(245,166,35,0.06) 0%, transparent 60%);
      min-height: 100vh;
      display: flex; align-items: center; justify-content: center;
      padding: 1rem; flex-direction: column;
    }
    .login-card {
      width: 100%; max-width: 420px;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 24px;
      padding: 2.5rem 2rem;
      box-shadow: 0 8px 32px rgba(0,0,0,0.6);
      animation: fadeUp 0.4s cubic-bezier(0,0,0.2,1) both;
    }
    @keyframes fadeUp {
      from { opacity: 0; transform: translateY(16px); }
      to { opacity: 1; transform: translateY(0); }
    }
    .brand { text-align: center; margin-bottom: 2rem; }
    .brand h1 {
      font-size: 2rem; font-weight: 700; color: var(--amber);
      letter-spacing: -0.03em;
    }
    .brand p { font-size: 0.875rem; color: var(--text-3); margin-top: 0.25rem; }
    .flash {
      padding: 0.75rem 1rem; border-radius: 12px; font-size: 0.875rem;
      margin-bottom: 1.25rem; border-left: 3px solid;
    }
    .flash-error { background: rgba(224,82,82,0.1); border-color: var(--danger); color: var(--danger); }
    .flash-success { background: rgba(76,175,121,0.1); border-color: var(--success); color: var(--success); }
    label { display: block; font-size: 0.75rem; font-weight: 600; color: var(--amber); letter-spacing: 0.08em; text-transform: uppercase; margin-bottom: 0.375rem; }
    input[type="email"], input[type="password"] {
      width: 100%; background: var(--surface-2); border: 1.5px solid var(--border);
      border-radius: 12px; padding: 0.75rem 1rem; font-size: 1rem;
      color: var(--text-1); font-family: 'DM Sans', sans-serif;
      outline: none; transition: border-color 0.15s, box-shadow 0.15s;
    }
    input:focus { border-color: var(--amber); box-shadow: 0 0 0 3px var(--amber-muted); }
    input::placeholder { color: var(--text-3); }
    .field + .field { margin-top: 1rem; }
    .btn-login {
      display: flex; align-items: center; justify-content: center;
      width: 100%; margin-top: 1.5rem; padding: 0.75rem;
      background: var(--amber); color: var(--void);
      font-family: 'DM Sans', sans-serif;
      font-size: 0.875rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase;
      border: none; border-radius: 9999px; cursor: pointer;
      box-shadow: 0 0 12px rgba(245,166,35,0.25);
      transition: all 0.2s ease;
    }
    .btn-login:hover { background: var(--amber-light); box-shadow: 0 0 24px rgba(245,166,35,0.35); transform: translateY(-1px); }
    .btn-login:active { background: var(--amber-dark); transform: translateY(0); box-shadow: none; }
    .divider { height: 1px; background: var(--border); margin: 1.5rem 0; }
    .quick-title { font-size: 0.75rem; font-weight: 600; color: var(--text-3); letter-spacing: 0.06em; text-transform: uppercase; margin-bottom: 0.75rem; }
    .quick-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.5rem; }
    .quick-btn {
      padding: 0.5rem; text-align: center;
      font-family: 'DM Sans', sans-serif;
      font-size: 0.75rem; font-weight: 600; letter-spacing: 0.04em;
      border-radius: 12px; cursor: pointer; border: 1.5px solid var(--border);
      background: transparent; transition: all 0.15s ease;
    }
    .quick-admin { color: #c084fc; }
    .quick-admin:hover { background: rgba(168,85,247,0.12); border-color: #c084fc; box-shadow: 0 0 12px rgba(168,85,247,0.2); }
    .quick-manager { color: #5B9CF6; }
    .quick-manager:hover { background: rgba(91,156,246,0.12); border-color: #5B9CF6; box-shadow: 0 0 12px rgba(91,156,246,0.2); }
    .quick-employee { color: var(--success); }
    .quick-employee:hover { background: rgba(76,175,121,0.12); border-color: var(--success); box-shadow: 0 0 12px rgba(76,175,121,0.2); }
    .footer { text-align: center; font-size: 0.7rem; color: var(--text-3); margin-top: 1.25rem; }
    ::selection { background: var(--amber-muted); color: var(--amber); }
  </style>
</head>
<body>

  <div class="login-card">
    <div class="brand">
      <h1>GoalPilot</h1>
      <p>Set. Track. Achieve.</p>
    </div>

    <?php if ($flash): ?>
      <?php
        $type = (string)($flash['type'] ?? '');
        $msg = (string)($flash['message'] ?? '');
        $fClass = ($type === 'error') ? 'flash-error' : (($type === 'success') ? 'flash-success' : 'flash-error');
      ?>
      <div id="flashMsg" class="flash <?= h($fClass) ?>"><?= h($msg) ?></div>
      <script>setTimeout(()=>{const el=document.getElementById('flashMsg'); if(el){el.style.opacity='0';el.style.transition='opacity 0.3s';setTimeout(()=>el.remove(),300);}},3500);</script>
    <?php endif; ?>

    <form method="post" action="<?= h(url('login.php')) ?>">
      <?= csrf_input() ?>
      <div class="field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" autocomplete="email" required placeholder="you@company.com">
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required placeholder="••••••••">
      </div>
      <button type="submit" class="btn-login">Login</button>
    </form>

    <div class="divider"></div>

    <div class="quick-title">Quick Login (Demo)</div>
    <div class="quick-grid">
      <button type="button" onclick="autofill('admin@goalpilot.com','Admin@123')" class="quick-btn quick-admin">Admin</button>
      <button type="button" onclick="autofill('manager@goalpilot.com','Manager@123')" class="quick-btn quick-manager">Manager</button>
      <button type="button" onclick="autofill('employee@goalpilot.com','Employee@123')" class="quick-btn quick-employee">Employee</button>
    </div>
    <script>
      function autofill(e, p) {
        document.getElementById('email').value = e;
        document.getElementById('password').value = p;
      }
    </script>

    <div style="margin-top: 1.25rem; padding: 0.75rem; border-radius: 12px; font-size: 0.75rem; border: 1px dashed var(--border); color: var(--text-3); text-align: center; line-height: 1.4;">
      ⚠️ <strong style="color: var(--amber);">Disclaimer:</strong> This application is for testing/demo purposes only. All data displayed here is simulated.
    </div>

    <div class="footer">&copy; <?= date('Y') ?> GoalPilot. All rights reserved.</div>
  </div>

</body>
</html>
