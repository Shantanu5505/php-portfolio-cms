<?php
require_once __DIR__ . '/includes/auth.php';
if (is_admin_logged_in()) {
    $admin = current_admin();
    try {
        log_activity(getDB(), $admin['id'], 'Logout', 'Auth', 'Admin logged out (' . $admin['username'] . ')');
    } catch (Throwable $e) {
        // Ignore logging failures during logout
    }
}
logout_admin();
header('Location: ' . app_url('admin/login.php'));
exit;
