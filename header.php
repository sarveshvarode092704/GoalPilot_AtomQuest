<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

function role_badge(string $role): array
{
    return match ($role) {
        'admin' => ['Admin', 'bg-purple-100 text-purple-700'],
        'manager' => ['Manager', 'bg-blue-100 text-blue-700'],
        default => ['Employee', 'bg-gray-100 text-gray-700'],
    };
}

function nav_items(string $role, ?array $cycle): array
{
    $items = [];
    $pdo = get_db();
    $window = $cycle ? get_current_window($cycle) : null;

    if ($role === 'employee') {
        $items = [
            ['key' => 'emp_goals', 'label' => 'My Goal Sheet', 'href' => 'emp_goals.php', 'enabled' => true],
            ['key' => 'emp_checkin', 'label' => 'Quarterly Check-In', 'href' => 'emp_checkin.php', 'enabled' => in_array($window, QUARTERS, true)],
            ['key' => 'emp_dashboard', 'label' => 'My Progress', 'href' => 'emp_dashboard.php', 'enabled' => true],
        ];
    } elseif ($role === 'manager') {
        $items = [
            ['key' => 'mgr_dashboard', 'label' => 'My Dashboard', 'href' => 'mgr_dashboard.php', 'enabled' => true],
            ['key' => 'mgr_review', 'label' => 'Team Goals', 'href' => 'mgr_review.php', 'enabled' => true],
            ['key' => 'mgr_checkin', 'label' => 'Team Check-ins', 'href' => 'mgr_checkin.php', 'enabled' => true],
            ['key' => 'shared_goals', 'label' => 'Shared Goals', 'href' => 'admin_shared.php', 'enabled' => true],
            ['key' => 'reports', 'label' => 'Reports', 'href' => 'reports.php', 'enabled' => true],
            ['key' => 'completion', 'label' => 'Completion', 'href' => 'completion.php', 'enabled' => true],
        ];
    } else {
        $items = [
            ['key' => 'admin_dashboard', 'label' => 'Dashboard', 'href' => 'admin_dashboard.php', 'enabled' => true],
            ['key' => 'admin_users', 'label' => 'Manage Users', 'href' => 'admin_users.php', 'enabled' => true],
            ['key' => 'admin_departments', 'label' => 'Manage Departments', 'href' => 'admin_users.php?tab=departments', 'enabled' => true],
            ['key' => 'admin_thrust', 'label' => 'Thrust Areas', 'href' => 'admin_thrust.php', 'enabled' => true],
            ['key' => 'admin_cycles', 'label' => 'Goal Cycles', 'href' => 'admin_cycles.php', 'enabled' => true],
            ['key' => 'shared_goals', 'label' => 'Shared Goals', 'href' => 'admin_shared.php', 'enabled' => true],
            ['key' => 'admin_unlock', 'label' => 'Unlock Goals', 'href' => 'admin_unlock.php', 'enabled' => true],
            ['key' => 'reports', 'label' => 'Reports', 'href' => 'reports.php', 'enabled' => true],
            ['key' => 'completion', 'label' => 'Completion', 'href' => 'completion.php', 'enabled' => true],
            ['key' => 'audit', 'label' => 'Audit Logs', 'href' => 'audit.php', 'enabled' => true],
            ['key' => 'analytics', 'label' => 'Analytics', 'href' => 'analytics.php', 'enabled' => true],
            ['key' => 'escalation', 'label' => 'Escalation Rules', 'href' => 'escalation.php', 'enabled' => true],
        ];
    }

    return $items;
}

function page_start(string $title, string $activeKey = ''): void
{
    $u = current_user();
    $pdo = get_db();
    $cycle = get_active_cycle($pdo);
    $cycleName = $cycle['cycle_name'] ?? 'No Active Cycle';

    [$roleLabel, $roleClass] = role_badge((string)($u['role'] ?? 'employee'));
    $flash = get_flash();

    echo '<!doctype html>';
    echo '<html lang="en">';
    echo '<head>';
    echo '<meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' — ' . h(APP_NAME) . '</title>';
    echo '<script src="https://cdn.tailwindcss.com"></script>';
    echo '</head>';
    echo '<body class="bg-slate-50">';

    echo '<div class="min-h-screen flex">';

    // Mobile overlay
    echo '<div id="sidebarOverlay" class="fixed inset-0 bg-black/50 z-40 hidden" aria-hidden="true"></div>';

    // Sidebar
    echo '<aside id="sidebar" class="fixed z-50 inset-y-0 left-0 w-64 bg-indigo-900 text-white transform -translate-x-full md:translate-x-0 md:static md:inset-auto transition-transform duration-200">';
    echo '  <div class="h-16 flex items-center px-4 border-b border-indigo-800">';
    echo '    <div class="font-semibold text-lg">' . h(APP_NAME) . '</div>';
    echo '  </div>';
    echo '  <nav class="px-2 py-4 space-y-1">';

    foreach (nav_items((string)($u['role'] ?? 'employee'), $cycle) as $item) {
        $isActive = ($item['key'] === $activeKey);
        $enabled = (bool)$item['enabled'];
        $base = 'flex items-center gap-2 px-3 py-2 rounded-lg text-sm';
        $active = $isActive ? 'bg-indigo-950 text-white' : 'text-indigo-100 hover:bg-indigo-800 hover:text-white';
        $disabled = 'opacity-50 cursor-not-allowed';

        if ($enabled) {
            echo '<a class="' . $base . ' ' . $active . '" href="' . h(url($item['href'])) . '">' . h($item['label']) . '</a>';
        } else {
            echo '<span class="' . $base . ' ' . $disabled . '">' . h($item['label']) . '</span>';
        }
    }

    echo '  </nav>';
    echo '</aside>';

    // Main column
    echo '<div class="flex-1 md:ml-0">';

    // Top bar
    echo '<header class="sticky top-0 z-30 bg-white border-b border-slate-200">';
    echo '  <div class="h-16 flex items-center justify-between px-4">';
    echo '    <div class="flex items-center gap-3">';
    echo '      <button type="button" class="md:hidden inline-flex items-center justify-center w-10 h-10 rounded-lg hover:bg-slate-100" aria-label="Open menu" onclick="toggleSidebar(true)">';
    echo '        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6 text-slate-700"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>';
    echo '      </button>';
    echo '      <div>';
    echo '        <div class="text-sm text-slate-500">Active Cycle</div>';
    echo '        <div class="font-semibold text-slate-900">' . h($cycleName) . '</div>';
    echo '      </div>';
    echo '    </div>';
    echo '    <div class="flex items-center gap-3">';
    echo '      <div class="text-right">';
    echo '        <div class="text-sm font-medium text-slate-900">' . h((string)($u['full_name'] ?? '')) . '</div>';
    echo '        <div class="inline-flex items-center px-2 py-0.5 rounded-full text-xs ' . h($roleClass) . '">' . h($roleLabel) . '</div>';
    echo '      </div>';
    echo '      <a href="' . h(url('logout.php')) . '" class="inline-flex items-center px-3 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">Logout</a>';
    echo '    </div>';
    echo '  </div>';
    echo '</header>';

    echo '<main class="p-4 lg:p-8">';

    if ($flash) {
        $type = (string)($flash['type'] ?? '');
        $msg = (string)($flash['message'] ?? '');
        $class = 'bg-slate-50 border-l-4 border-slate-400 text-slate-800';
        if ($type === 'success') {
            $class = 'bg-green-50 border-l-4 border-green-500 text-green-800';
        } elseif ($type === 'error') {
            $class = 'bg-red-50 border-l-4 border-red-500 text-red-800';
        } elseif ($type === 'warning') {
            $class = 'bg-amber-50 border-l-4 border-amber-500 text-amber-800';
        }

        echo '<div id="flashMsg" class="mb-4 p-4 rounded ' . h($class) . '">' . h($msg) . '</div>';
        echo '<script>setTimeout(()=>{const el=document.getElementById("flashMsg"); if(el){el.remove();}},4000);</script>';
    }

    echo '<div class="mb-6">';
    echo '  <h1 class="text-2xl font-bold text-slate-900">' . h($title) . '</h1>';
    echo '</div>';

    echo '<script>
      function toggleSidebar(open){
        const sb=document.getElementById("sidebar");
        const ov=document.getElementById("sidebarOverlay");
        if(!sb||!ov) return;
        if(open){ sb.classList.remove("-translate-x-full"); ov.classList.remove("hidden"); }
        else { sb.classList.add("-translate-x-full"); ov.classList.add("hidden"); }
      }
      document.addEventListener("click", (e)=>{
        const ov=document.getElementById("sidebarOverlay");
        if(ov && !ov.classList.contains("hidden") && e.target===ov){ toggleSidebar(false); }
      });
    </script>';
}

function page_end(): void
{
    echo '</main>';
    echo '</div>'; // main column
    echo '</div>'; // flex wrapper
    echo '</body></html>';
}
