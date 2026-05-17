<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if (!is_logged_in()) {
    redirect('login.php');
}

$u = current_user();
if (!$u) {
    logout_current_user();
    start_secure_session();
    redirect('login.php');
}

switch ($u['role']) {
    case 'admin':
        redirect('admin_dashboard.php');
    case 'manager':
        redirect('mgr_dashboard.php');
    default:
        redirect('emp_dashboard.php');
}
