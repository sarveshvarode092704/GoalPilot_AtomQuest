<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$pdo = get_db();

$token = trim((string)($_GET['token'] ?? ''));
$error = '';
$success = false;
$tokenRow = null;

if ($token === '') {
    $error = 'This link is invalid or has expired. Please contact your Admin.';
} else {
    try {
        $stmt = $pdo->prepare(
            "SELECT prt.*, u.full_name, u.email\n" .
            "FROM password_reset_tokens prt\n" .
            "JOIN users u ON u.id = prt.user_id\n" .
            "WHERE prt.token = :token\n" .
            "  AND prt.used = 0\n" .
            "  AND prt.expires_at > NOW()\n" .
            "LIMIT 1"
        );
        $stmt->execute([':token' => $token]);
        $tokenRow = $stmt->fetch();

        if (!$tokenRow) {
            $error = 'This link is invalid or has expired. Please contact your Admin.';
        }
    } catch (PDOException $e) {
        error_log('[GoalPilot] reset_password query failed: ' . $e->getMessage());
        $error = 'Password reset is not configured on this server. Please contact your Admin.';
        $tokenRow = null;
    }
}

if (is_post() && $tokenRow) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid session token. Please refresh and try again.';
    } else {
        $newPassword = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm'] ?? '');

        if (mb_strlen($newPassword) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($newPassword !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            try {
                $pdo->beginTransaction();

                $hash = password_hash($newPassword, PASSWORD_BCRYPT);
                $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?')
                    ->execute([$hash, (int)$tokenRow['user_id']]);

                $pdo->prepare('UPDATE password_reset_tokens SET used = 1 WHERE id = ?')
                    ->execute([(int)$tokenRow['id']]);

                audit_log(
                    $pdo,
                    'user',
                    (int)$tokenRow['user_id'],
                    'password_set_via_token',
                    (int)$tokenRow['user_id'],
                    null,
                    ['token_id' => (int)$tokenRow['id']],
                    'Password set via emailed token'
                );

                $pdo->commit();
                $success = true;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[GoalPilot] reset_password update failed: ' . $e->getMessage());
                $error = 'Something went wrong. Please try again or contact your Admin.';
            }
        }
    }
}

?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h(APP_NAME) ?> — Set Password</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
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
      background-image: radial-gradient(ellipse 60% 50% at 50% 0%, rgba(245,166,35,0.06) 0%, transparent 60%);
      min-height: 100vh;
      display: flex; align-items: center; justify-content: center;
      padding: 1rem;
    }
    .card {
      width: 100%; max-width: 460px;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 24px;
      padding: 2.25rem 2rem;
      box-shadow: 0 8px 32px rgba(0,0,0,0.6);
    }
    .brand { text-align: center; margin-bottom: 1.5rem; }
    .brand h1 { font-size: 1.75rem; font-weight: 700; color: var(--amber); letter-spacing: -0.03em; }
    .brand p { font-size: 0.875rem; color: var(--text-3); margin-top: 0.25rem; }
    .msg { padding: 0.75rem 1rem; border-radius: 12px; font-size: 0.9rem; margin-bottom: 1rem; border-left: 3px solid; }
    .msg-error { background: rgba(224,82,82,0.1); border-color: var(--danger); color: var(--danger); }
    .msg-success { background: rgba(76,175,121,0.1); border-color: var(--success); color: var(--success); }
    label { display: block; font-size: 0.75rem; font-weight: 600; color: var(--amber); letter-spacing: 0.08em; text-transform: uppercase; margin-bottom: 0.375rem; }
    input[type="password"] {
      width: 100%; background: var(--surface-2); border: 1.5px solid var(--border);
      border-radius: 12px; padding: 0.75rem 1rem; font-size: 1rem;
      color: var(--text-1);
      outline: none; transition: border-color 0.15s, box-shadow 0.15s;
    }
    input:focus { border-color: var(--amber); box-shadow: 0 0 0 3px var(--amber-muted); }
    .field + .field { margin-top: 1rem; }
    .btn {
      width: 100%; margin-top: 1.25rem; padding: 0.75rem;
      background: var(--amber); color: var(--void);
      font-size: 0.875rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase;
      border: none; border-radius: 9999px; cursor: pointer;
      box-shadow: 0 0 12px rgba(245,166,35,0.25);
      transition: all 0.2s ease;
    }
    .btn:hover { background: var(--amber-light); box-shadow: 0 0 24px rgba(245,166,35,0.35); transform: translateY(-1px); }
    .btn:active { background: var(--amber-dark); transform: translateY(0); box-shadow: none; }
    .meta { margin-top: 1rem; text-align: center; font-size: 0.8rem; color: var(--text-3); }
    a { color: var(--amber-light); text-decoration: none; }
    a:hover { text-decoration: underline; }
  </style>
</head>
<body>
  <div class="card">
    <div class="brand">
      <h1>GoalPilot</h1>
      <p>Set your account password</p>
    </div>

    <?php if ($success): ?>
      <div class="msg msg-success">
        Password set successfully. <a href="<?= h(url('login.php')) ?>">Log in</a>.
      </div>
    <?php elseif ($error !== ''): ?>
      <div class="msg msg-error"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if (!$success && $tokenRow): ?>
      <div class="meta" style="margin-bottom:1rem;">
        Hi <strong style="color:var(--text-1)"><?= h((string)$tokenRow['full_name']) ?></strong> — set a password for
        <span style="color:var(--text-2)"><?= h((string)$tokenRow['email']) ?></span>
      </div>

      <form method="post" action="<?= h(url('reset_password.php?token=' . $token)) ?>">
        <?= csrf_input() ?>

        <div class="field">
          <label for="password">New Password</label>
          <input id="password" name="password" type="password" minlength="8" required>
        </div>

        <div class="field">
          <label for="confirm">Confirm Password</label>
          <input id="confirm" name="confirm" type="password" minlength="8" required>
        </div>

        <button class="btn" type="submit">Set Password</button>
      </form>

      <div class="meta">This link expires automatically.</div>
    <?php endif; ?>
  </div>
</body>
</html>
