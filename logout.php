<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

logout_current_user();

// Start a fresh session to carry the flash message.
start_secure_session();
set_flash('success', 'Logged out successfully');
redirect('login.php');
