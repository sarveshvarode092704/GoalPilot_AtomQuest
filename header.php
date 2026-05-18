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
    $window = $cycle ? get_current_window($cycle) : null;

    if ($role === 'employee') {
        return [
            ['section' => 'CORE'],
            ['key' => 'emp_dashboard', 'label' => 'My Progress', 'href' => 'emp_dashboard.php', 'enabled' => true],
            ['key' => 'emp_goals', 'label' => 'My Goal Sheet', 'href' => 'emp_goals.php', 'enabled' => true],
            ['section' => 'TRACKING'],
            ['key' => 'emp_checkin', 'label' => 'Quarterly Check-In', 'href' => 'emp_checkin.php', 'enabled' => in_array($window, QUARTERS, true)],
            ['section' => 'INSIGHTS'],
            ['key' => 'leaderboard', 'label' => 'Leaderboard', 'href' => 'leaderboard.php', 'enabled' => true],
            ['section' => 'HELP'],
            ['key' => 'user_guide', 'label' => 'User Guide', 'href' => 'user_guide.php', 'enabled' => true],
        ];
    }

    if ($role === 'manager') {
        return [
            ['section' => 'OVERVIEW'],
            ['key' => 'mgr_dashboard', 'label' => 'My Dashboard', 'href' => 'mgr_dashboard.php', 'enabled' => true],
            ['section' => 'TEAM'],
            ['key' => 'mgr_review', 'label' => 'Team Goals', 'href' => 'mgr_review.php', 'enabled' => true],
            ['key' => 'mgr_checkin', 'label' => 'Team Check-ins', 'href' => 'mgr_checkin.php', 'enabled' => true],
            ['key' => 'shared_goals', 'label' => 'Shared Goals', 'href' => 'admin_shared.php', 'enabled' => true],
            ['section' => 'REPORTS'],
            ['key' => 'reports', 'label' => 'Reports', 'href' => 'reports.php', 'enabled' => true],
            ['key' => 'completion', 'label' => 'Completion', 'href' => 'completion.php', 'enabled' => true],
            ['key' => 'leaderboard', 'label' => 'Leaderboard', 'href' => 'leaderboard.php', 'enabled' => true],
            ['section' => 'HELP'],
            ['key' => 'user_guide', 'label' => 'User Guide', 'href' => 'user_guide.php', 'enabled' => true],
        ];
    }

    // Admin
    return [
        ['section' => 'OVERVIEW'],
        ['key' => 'admin_dashboard', 'label' => 'Dashboard', 'href' => 'admin_dashboard.php', 'enabled' => true],
        ['section' => 'MANAGEMENT'],
        ['key' => 'admin_users', 'label' => 'Users & Depts', 'href' => 'admin_users.php', 'enabled' => true],
        ['key' => 'admin_thrust', 'label' => 'Thrust Areas', 'href' => 'admin_thrust.php', 'enabled' => true],
        ['key' => 'admin_cycles', 'label' => 'Goal Cycles', 'href' => 'admin_cycles.php', 'enabled' => true],
        ['key' => 'shared_goals', 'label' => 'Shared Goals', 'href' => 'admin_shared.php', 'enabled' => true],
        ['key' => 'admin_unlock', 'label' => 'Unlock Goals', 'href' => 'admin_unlock.php', 'enabled' => true],
        ['section' => 'REPORTS & ANALYTICS'],
        ['key' => 'reports', 'label' => 'Reports', 'href' => 'reports.php', 'enabled' => true],
        ['key' => 'completion', 'label' => 'Completion', 'href' => 'completion.php', 'enabled' => true],
        ['key' => 'leaderboard', 'label' => 'Leaderboard', 'href' => 'leaderboard.php', 'enabled' => true],
        ['key' => 'audit', 'label' => 'Audit Logs', 'href' => 'audit.php', 'enabled' => true],
        ['key' => 'analytics', 'label' => 'Analytics', 'href' => 'analytics.php', 'enabled' => true],
        ['section' => 'SYSTEM'],
        ['key' => 'escalation', 'label' => 'Escalation Rules', 'href' => 'escalation.php', 'enabled' => true],
        ['section' => 'HELP'],
        ['key' => 'user_guide', 'label' => 'User Guide', 'href' => 'user_guide.php', 'enabled' => true],
    ];
}

function page_start(string $title, string $activeKey = ''): void
{
    $u = current_user();
    $pdo = get_db();
    $cycle = get_active_cycle($pdo);
    $cycleName = $cycle ? $cycle['cycle_name'] : 'No Active Cycle';

    // Fetch notifications if user is logged in
    $unreadCount = 0;
    $recentNotifications = [];
    if (isset($u['id'])) {
        $notifCountStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0');
        $notifCountStmt->execute([(int)$u['id']]);
        $unreadCount = (int)($notifCountStmt->fetch()['c'] ?? 0);

        $notifStmt = $pdo->prepare('SELECT id, subject, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5');
        $notifStmt->execute([(int)$u['id']]);
        $recentNotifications = $notifStmt->fetchAll();
    }

    [$roleLabel, $roleClass] = role_badge((string)($u['role'] ?? 'employee'));
    $flash = get_flash();

    echo '<!doctype html>';
    echo '<html lang="en" data-theme="dark">';
    echo '<head>';
    echo '<meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' — ' . h(APP_NAME) . '</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
    echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link rel="icon" href="' . h(url('logo.png')) . '" type="image/png">';
    echo '<script src="https://cdn.tailwindcss.com"></script>';
    echo '<link rel="stylesheet" href="' . h(url('style.css?v=2.0')) . '">';
    echo '</head>';
    echo '<body class="bg-slate-50">';

    echo '<div class="min-h-screen flex">';

    // Mobile overlay
    echo '<div id="sidebarOverlay" class="fixed inset-0 bg-black/50 z-40 hidden" aria-hidden="true"></div>';

    // Sidebar (with flex column layout to stick disclaimer at the bottom)
    echo '<aside id="sidebar" class="gp-sidebar fixed z-50 inset-y-0 left-0 w-64 transform -translate-x-full md:translate-x-0 md:fixed transition-transform duration-200 flex flex-col h-screen">';

    // Logo + brand
    echo '  <div class="h-16 flex items-center gap-3 px-4 border-b shrink-0" style="border-color:var(--color-border)">';
    echo '    <img src="' . h(url('logo.png')) . '" alt="GoalPilot" style="width:32px;height:32px;border-radius:8px">';
    echo '    <div class="gp-brand text-lg">' . h(APP_NAME) . '</div>';
    echo '  </div>';

    echo '  <nav class="px-2 py-3 space-y-0.5 flex-1 overflow-y-auto">';

    foreach (nav_items((string)($u['role'] ?? 'employee'), $cycle) as $item) {
        // Section header
        if (isset($item['section'])) {
            echo '<div class="gp-nav-section">' . h($item['section']) . '</div>';
            continue;
        }

        $isActive = ($item['key'] === $activeKey);
        $enabled = (bool)$item['enabled'];
        $activeClass = $isActive ? ' gp-nav-active' : '';
        $disabledClass = !$enabled ? ' gp-nav-disabled' : '';

        if ($enabled) {
            echo '<a class="gp-nav-item' . $activeClass . '" href="' . h(url($item['href'])) . '">' . h($item['label']) . '</a>';
        } else {
            echo '<span class="gp-nav-item' . $disabledClass . '">' . h($item['label']) . '</span>';
        }
    }

    echo '  </nav>';
    
    // Persistent Testing/Demo Disclaimer Banner
    echo '  <div class="p-4 border-t border-slate-800 text-center text-xs bg-black/15 select-none shrink-0" style="border-color:var(--color-border);">';
    echo '    <span class="text-amber-500 font-bold block mb-1">⚠️ DEMO ENVIRONMENT</span>';
    echo '    <span style="color:var(--color-text-tertiary)">This data is for testing/demo purposes only.</span>';
    echo '  </div>';

    echo '</aside>';

    // Main column
    echo '<div class="flex-1 min-w-0 md:ml-64">';

    // Top bar
    echo '<header class="gp-topbar sticky top-0 z-30">';
    echo '  <div class="h-16 flex items-center justify-between px-4">';
    echo '    <div class="flex items-center gap-3">';
    echo '      <button type="button" class="md:hidden inline-flex items-center justify-center w-10 h-10 rounded-lg" style="color:var(--color-text-secondary)" aria-label="Open menu" onclick="toggleSidebar(true)">';
    echo '        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>';
    echo '      </button>';
    echo '      <div>';
    echo '        <div class="text-xs font-semibold uppercase" style="color:var(--color-amber);letter-spacing:0.08em">Active Cycle</div>';
    echo '        <div class="font-semibold" style="color:var(--color-text-primary)">' . h($cycleName) . '</div>';
    echo '      </div>';
    echo '    </div>';
    echo '    <div class="flex items-center gap-3">';

    // Notifications Dropdown
    echo '      <div class="relative" id="notificationDropdownContainer">';
    echo '        <button type="button" class="relative inline-flex items-center justify-center w-10 h-10 rounded-lg gp-theme-toggle" onclick="toggleNotificationDropdown()" aria-label="Notifications">';
    echo '          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" /></svg>';
    if ($unreadCount > 0) {
        echo '          <span class="absolute top-1.5 right-1.5 flex h-3 w-3">';
        echo '            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>';
        echo '            <span class="relative inline-flex rounded-full h-3 w-3 bg-red-500"></span>';
        echo '          </span>';
    }
    echo '        </button>';
    
    echo '        <div id="notificationDropdown" class="hidden absolute right-0 mt-2 w-80 bg-white rounded-xl shadow-lg border border-slate-200 z-50 overflow-hidden" style="background:var(--color-surface); border-color:var(--color-border);">';
    echo '          <div class="px-4 py-3 border-b flex justify-between items-center" style="border-color:var(--color-border);">';
    echo '            <div class="font-semibold text-sm" style="color:var(--color-text-primary)">Notifications</div>';
    if ($unreadCount > 0) {
        echo '            <button onclick="markAllNotificationsRead()" class="text-xs font-medium hover:underline" style="color:var(--color-amber)">Mark all as read</button>';
    }
    echo '          </div>';
    echo '          <div class="max-h-64 overflow-y-auto">';
    if (!$recentNotifications) {
        echo '            <div class="px-4 py-6 text-center text-sm" style="color:var(--color-text-secondary)">No notifications yet.</div>';
    } else {
        foreach ($recentNotifications as $n) {
            $isUnread = ((int)$n['is_read'] === 0);
            $bgStyle = $isUnread ? 'background:rgba(245,166,35,0.05);' : '';
            echo '            <div class="px-4 py-3 border-b hover:bg-slate-50/5 cursor-pointer flex justify-between gap-2" style="border-color:var(--color-border); ' . $bgStyle . '" onclick="markNotificationReadAndGo(' . (int)$n['id'] . ')">';
            echo '              <div>';
            echo '                <div class="text-sm line-clamp-2" style="color:var(--color-text-primary)">' . h($n['subject']) . '</div>';
            echo '                <div class="text-xs mt-1" style="color:var(--color-text-secondary)">' . h(date('M d, g:i A', strtotime($n['created_at']))) . '</div>';
            echo '              </div>';
            if ($isUnread) {
                echo '              <div class="w-2 h-2 rounded-full mt-1 shrink-0" style="background:var(--color-amber)"></div>';
            }
            echo '            </div>';
        }
    }
    echo '          </div>';
    echo '          <a href="' . h(url('notifications.php')) . '" class="block px-4 py-2 text-center text-sm font-medium hover:bg-slate-50/5" style="color:var(--color-amber); border-top:1px solid var(--color-border);">See all notifications</a>';
    echo '        </div>';
    echo '      </div>';

    // Theme toggle button
    echo '      <button type="button" id="themeToggle" onclick="toggleTheme()" class="gp-theme-toggle" aria-label="Toggle theme" title="Toggle Light/Dark">';
    echo '        <span id="themeIconDark" class="gp-theme-icon">🌙</span>';
    echo '        <span id="themeIconLight" class="gp-theme-icon" style="display:none">☀️</span>';
    echo '      </button>';

    echo '      <div class="text-right">';
    echo '        <div class="text-sm font-medium" style="color:var(--color-text-primary)">' . h((string)($u['full_name'] ?? '')) . '</div>';
    echo '        <div class="inline-flex items-center px-2 py-0.5 rounded-full text-xs ' . h($roleClass) . '">' . h($roleLabel) . '</div>';
    echo '      </div>';
    echo '      <a href="' . h(url('logout.php')) . '" class="inline-flex items-center px-3 py-2 rounded-lg text-sm font-medium" style="border:1.5px solid var(--color-border);color:var(--color-text-secondary)">Logout</a>';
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
        const sb = document.getElementById("sidebar");
        const ov = document.getElementById("sidebarOverlay");
        if(open){
          sb.classList.remove("-translate-x-full");
          ov.classList.remove("hidden");
        } else {
          sb.classList.add("-translate-x-full");
          ov.classList.add("hidden");
        }
      }
      
      function toggleNotificationDropdown() {
        const dropdown = document.getElementById("notificationDropdown");
        dropdown.classList.toggle("hidden");
      }

      // Close dropdown when clicking outside
      document.addEventListener("click", function(event) {
        const container = document.getElementById("notificationDropdownContainer");
        if (container && !container.contains(event.target)) {
          document.getElementById("notificationDropdown").classList.add("hidden");
        }
        const ov=document.getElementById("sidebarOverlay");
        if(ov && !ov.classList.contains("hidden") && event.target===ov){ toggleSidebar(false); }
      });

      function markNotificationReadAndGo(id) {
        const formData = new URLSearchParams();
        formData.append("id", id);
        formData.append("csrf_token", "' . h(csrf_token()) . '");
        
        fetch("ajax.php?action=mark_notification_read", {
          method: "POST",
          body: formData
        }).then(() => {
          window.location.href = "notifications.php";
        });
      }

      function markAllNotificationsRead() {
        const formData = new URLSearchParams();
        formData.append("csrf_token", "' . h(csrf_token()) . '");
        
        fetch("ajax.php?action=mark_all_notifications_read", {
          method: "POST",
          body: formData
        }).then(() => {
          window.location.reload();
        });
      }

      // Theme toggle
      function toggleTheme(){
        const html=document.documentElement;
        const cur=html.getAttribute("data-theme")||"dark";
        const next=(cur==="dark")?"light":"dark";
        html.setAttribute("data-theme",next);
        localStorage.setItem("gp_theme",next);
        updateThemeIcons(next);
      }
      function updateThemeIcons(theme){
        const d=document.getElementById("themeIconDark");
        const l=document.getElementById("themeIconLight");
        if(!d||!l) return;
        if(theme==="dark"){ d.style.display="inline"; l.style.display="none"; }
        else { d.style.display="none"; l.style.display="inline"; }
      }
      (function(){
        const saved=localStorage.getItem("gp_theme")||"dark";
        document.documentElement.setAttribute("data-theme",saved);
        updateThemeIcons(saved);
      })();
    </script>';
}

function page_end(): void
{
    echo '</main>';
    echo '</div>'; // main column
    echo '</div>'; // flex wrapper
    echo '</body></html>';
}
