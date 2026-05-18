<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

// ============================================================
// Session bootstrap (secure defaults)
// ============================================================

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

start_secure_session();

// Start microsecond timer for request profiling
$GLOBALS['gp_request_start'] = microtime(true);

// Register shutdown function to calculate duration & simulated cost, and log to request_logs
register_shutdown_function(function() {
    try {
        $start = $GLOBALS['gp_request_start'] ?? null;
        if (!$start) return;
        $duration = (int)round((microtime(true) - $start) * 1000); // in ms
        
        $url = $_SERVER['REQUEST_URI'] ?? '/';
        $urlPath = parse_url($url, PHP_URL_PATH);
        $urlQuery = parse_url($url, PHP_URL_QUERY);
        $filename = basename($urlPath ?? '');
        if ($filename === '') {
            $filename = 'index.php';
        }
        $displayUrl = $filename . ($urlQuery ? '?' . $urlQuery : '');
        
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $userId = null;
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['user_id'])) {
            $userId = (int)$_SESSION['user_id'];
        }
        $ip = request_ip();
        
        // Simulated API cost per request pricing tiers:
        // Standard page load: $0.000150
        // AJAX standard calls: $0.000350
        // Database-heavy reports or audits: $0.000850
        // Transactional cycle changes / sheet submissions: $0.001200
        $cost = 0.00015000;
        if (str_contains($displayUrl, 'ajax.php')) {
            $action = $_GET['action'] ?? '';
            if (in_array($action, ['submit_sheet', 'approve_sheet', 'return_sheet'])) {
                $cost = 0.00120000;
            } else {
                $cost = 0.00035000;
            }
        } elseif (str_contains($displayUrl, 'reports.php') || str_contains($displayUrl, 'analytics.php') || str_contains($displayUrl, 'completion.php') || str_contains($displayUrl, 'audit.php')) {
            $cost = 0.00085000;
        }
        
        $pdo = get_db();
        $stmt = $pdo->prepare(
            'INSERT INTO request_logs (url, method, user_id, ip_address, response_time_ms, cost_usd)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $displayUrl,
            $method,
            $userId,
            $ip,
            $duration,
            $cost
        ]);
    } catch (Throwable $e) {
        // Silently catch to prevent throwing fatal errors in shutdown phase
    }
});

// ============================================================
// Generic helpers
// ============================================================

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    if ($path === '' || $path === '/') {
        return BASE_URL . '/';
    }

    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

function redirect(string $path, int $code = 302): void
{
    header('Location: ' . url($path), true, $code);
    exit;
}

function is_post(): bool
{
    return (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
}

function csrf_token(): string
{
    return (string)($_SESSION['csrf_token'] ?? '');
}

function csrf_input(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    return is_string($sessionToken) && $sessionToken !== '' && hash_equals($sessionToken, $token);
}

function request_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

function json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

// ============================================================
// Flash messages
// ============================================================

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

// ============================================================
// Auth helpers
// ============================================================

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }

    return [
        'id' => (int)($_SESSION['user_id'] ?? 0),
        'full_name' => (string)($_SESSION['full_name'] ?? ''),
        'email' => (string)($_SESSION['email'] ?? ''),
        'role' => (string)($_SESSION['role'] ?? ''),
        'department_id' => ($_SESSION['department_id'] ?? null),
        'manager_id' => ($_SESSION['manager_id'] ?? null),
    ];
}

function is_role(string $role): bool
{
    $u = current_user();
    return $u && $u['role'] === $role;
}

/** @param string|array $roles */
function require_role(string|array $roles): void
{
    if (!is_logged_in()) {
        set_flash('error', 'Please log in to continue.');
        redirect('login.php');
    }

    $rolesList = is_array($roles) ? $roles : [$roles];
    $u = current_user();
    if (!$u || !in_array($u['role'], $rolesList, true)) {
        set_flash('error', 'Access denied.');
        redirect('login.php');
    }
}

function logout_current_user(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'] ?? '/',
            $params['domain'] ?? '',
            (bool)($params['secure'] ?? false),
            (bool)($params['httponly'] ?? true)
        );
    }

    session_destroy();
}

// ============================================================
// Core data helpers
// ============================================================

function get_active_cycle(PDO $pdo): ?array
{
    $stmt = $pdo->query('SELECT * FROM goal_cycles WHERE is_active = 1 ORDER BY id DESC LIMIT 1');
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_current_window(array $cycle): ?string
{
    $today = date('Y-m-d');

    $windows = [
        'goal_setting' => [$cycle['goal_setting_open'] ?? null, $cycle['goal_setting_close'] ?? null],
        'Q1' => [$cycle['q1_open'] ?? null, $cycle['q1_close'] ?? null],
        'Q2' => [$cycle['q2_open'] ?? null, $cycle['q2_close'] ?? null],
        'Q3' => [$cycle['q3_open'] ?? null, $cycle['q3_close'] ?? null],
        'Q4' => [$cycle['q4_open'] ?? null, $cycle['q4_close'] ?? null],
    ];

    foreach ($windows as $name => [$open, $close]) {
        if (!$open || !$close) {
            continue;
        }
        if ($today >= $open && $today <= $close) {
            return $name;
        }
    }

    return null;
}

function is_window_open(string $quarter, array $cycle): bool
{
    $today = date('Y-m-d');
    $openKey = strtolower($quarter) . '_open';
    $closeKey = strtolower($quarter) . '_close';
    $open = $cycle[$openKey] ?? null;
    $close = $cycle[$closeKey] ?? null;
    return is_string($open) && is_string($close) && $today >= $open && $today <= $close;
}

function compute_progress_score(array $goal, array $achievement): float
{
    $uom = (string)($goal['uom_type'] ?? '');

    $targetValue = $goal['target_value'] ?? null;
    $targetDate = $goal['target_date'] ?? null;

    $actualValue = $achievement['actual_value'] ?? null;
    $actualDate = $achievement['actual_date'] ?? null;
    $status = (string)($achievement['status'] ?? 'not_started');

    $score = 0.0;

    if ($uom === 'min') {
        if ($targetValue === null || $actualValue === null) {
            return 0.0;
        }
        $t = (float)$targetValue;
        $a = (float)$actualValue;
        if ($t <= 0) {
            return 0.0;
        }
        $score = ($a / $t) * 100.0;
    } elseif ($uom === 'max') {
        if ($targetValue === null || $actualValue === null) {
            return 0.0;
        }
        $t = (float)$targetValue;
        $a = (float)$actualValue;
        if ($a <= 0) {
            return 0.0;
        }
        $score = ($t / $a) * 100.0;
    } elseif ($uom === 'timeline') {
        if ($status !== 'completed' || !$actualDate || !$targetDate) {
            return 0.0;
        }

        try {
            $actual = new DateTime((string)$actualDate);
            $target = new DateTime((string)$targetDate);
        } catch (Exception) {
            return 0.0;
        }

        if ($actual <= $target) {
            return 100.0;
        }

        $daysLate = (int)$target->diff($actual)->format('%a');

        // Use goal created_at as the baseline for "total days"; fall back to 30 days.
        $createdAtRaw = (string)($goal['created_at'] ?? '');
        $baselineDays = 30;
        try {
            if ($createdAtRaw !== '') {
                $created = new DateTime($createdAtRaw);
                $baselineDays = max(1, (int)$created->diff($target)->format('%a'));
            }
        } catch (Exception) {
            $baselineDays = 30;
        }

        $penalty = ($daysLate / max(1, $baselineDays)) * 100.0;
        $score = max(0.0, 100.0 - $penalty);
    } elseif ($uom === 'zero') {
        if ($actualValue === null) {
            return 0.0;
        }
        $score = ((float)$actualValue === 0.0) ? 100.0 : 0.0;
    }

    $score = min(100.0, max(0.0, $score));
    return round($score, 2);
}

function format_uom_display(string $uomType, mixed $targetValue, mixed $targetDate): string
{
    if ($uomType === 'timeline') {
        if (!$targetDate) {
            return '— (Timeline)';
        }
        try {
            $d = new DateTime((string)$targetDate);
            return $d->format('d M Y') . ' (Timeline)';
        } catch (Exception) {
            return (string)$targetDate . ' (Timeline)';
        }
    }

    if ($uomType === 'zero') {
        return '0 Incidents (Zero)';
    }

    if ($targetValue === null || $targetValue === '') {
        return '— (' . strtoupper($uomType) . ')';
    }

    $num = (float)$targetValue;
    $formatted = rtrim(rtrim(number_format($num, 2, '.', ','), '0'), '.');
    return $formatted . ' (' . strtoupper($uomType) . ')';
}

function calculate_overall_progress(PDO $pdo, int $goalSheetId, string $quarter): float
{
    $stmt = $pdo->prepare(
        'SELECT g.*, qa.actual_value, qa.actual_date, qa.status AS ach_status, qa.progress_score AS stored_score
         FROM goals g
         LEFT JOIN quarterly_achievements qa
           ON qa.goal_id = g.id AND qa.quarter = ?
         WHERE g.goal_sheet_id = ?
         ORDER BY g.sort_order ASC, g.id ASC'
    );
    $stmt->execute([$quarter, $goalSheetId]);
    $rows = $stmt->fetchAll();
    if (!$rows) {
        return 0.0;
    }

    $sum = 0.0;
    foreach ($rows as $row) {
        $weight = (float)($row['weightage'] ?? 0.0);
        $achievement = [
            'actual_value' => $row['actual_value'] ?? null,
            'actual_date' => $row['actual_date'] ?? null,
            'status' => $row['ach_status'] ?? 'not_started',
        ];
        $score = compute_progress_score($row, $achievement);
        $sum += $score * ($weight / 100.0);
    }

    return round($sum, 2);
}

function get_or_create_goal_sheet(PDO $pdo, int $employeeId, int $cycleId): array
{
    $stmt = $pdo->prepare('SELECT * FROM goal_sheets WHERE employee_id = ? AND cycle_id = ? LIMIT 1');
    $stmt->execute([$employeeId, $cycleId]);
    $sheet = $stmt->fetch();
    if ($sheet) {
        return $sheet;
    }

    $ins = $pdo->prepare('INSERT INTO goal_sheets (employee_id, cycle_id, status, total_weightage) VALUES (?,?,\'draft\',0)');
    $ins->execute([$employeeId, $cycleId]);
    $id = (int)$pdo->lastInsertId();

    $stmt = $pdo->prepare('SELECT * FROM goal_sheets WHERE id = ?');
    $stmt->execute([$id]);
    return (array)$stmt->fetch();
}

function recalc_sheet_weightage(PDO $pdo, int $goalSheetId): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(weightage), 0) AS total FROM goals WHERE goal_sheet_id = ?');
    $stmt->execute([$goalSheetId]);
    $total = (float)($stmt->fetch()['total'] ?? 0.0);

    $upd = $pdo->prepare('UPDATE goal_sheets SET total_weightage = ? WHERE id = ?');
    $upd->execute([$total, $goalSheetId]);
    return round($total, 2);
}

function audit_log(PDO $pdo, string $entityType, int $entityId, string $action, int $changedBy, mixed $old = null, mixed $new = null, string $notes = ''): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (entity_type, entity_id, action, changed_by, old_value, new_value, ip_address, notes)
         VALUES (?,?,?,?,?,?,?,?)'
    );
    $stmt->execute([
        $entityType,
        $entityId,
        $action,
        $changedBy,
        $old !== null ? json_encode($old) : null,
        $new !== null ? json_encode($new) : null,
        request_ip(),
        $notes,
    ]);
}
